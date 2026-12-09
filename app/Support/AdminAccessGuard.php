<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Aturan keamanan pengelolaan admin, dipakai saat mengubah pengguna dan peran:
 *  - admin tidak boleh mencabut akses kelola pengguna dari dirinya sendiri;
 *  - harus selalu ada minimal satu admin global (tanpa site) yang bisa
 *    mengelola pengguna;
 *  - admin tidak boleh memberikan izin yang tidak ia miliki (eskalasi).
 */
class AdminAccessGuard
{
    /** Izin yang menandai "admin System": bisa mengatur pengguna & peran admin. */
    public const KEY = 'system.users.manage';

    /**
     * Apakah peran memberi izin kelola pengguna.
     *
     * @param  array<int, string>|null  $permissions  Isi izin pengganti (saat peran sedang diedit).
     */
    public static function roleGrants(Role $role, ?array $permissions = null): bool
    {
        if ($role->name === AdminFeatures::superAdminRole()) {
            return true;
        }

        return in_array(self::KEY, $permissions ?? $role->permissions->pluck('name')->all(), true);
    }

    /**
     * Pastikan setelah perubahan, $actor masih admin System global dan masih
     * ada minimal satu admin System global.
     *
     * @param  callable(User): bool  $keeps  Status admin System global tiap admin setelah perubahan.
     */
    public static function ensureSystemAccessRemains(User $actor, callable $keeps, string $errorKey): void
    {
        $remaining = self::globalAdmins()->filter($keeps);

        if ($actor->is_admin && blank($actor->site) && ! $remaining->contains(fn (User $u) => $u->is($actor))) {
            throw ValidationException::withMessages([
                $errorKey => 'Perubahan ini mencabut akses kelola pengguna dari akun Anda sendiri.',
            ]);
        }

        if ($remaining->isEmpty()) {
            throw ValidationException::withMessages([
                $errorKey => 'Minimal harus ada satu admin tanpa site yang dapat mengelola pengguna.',
            ]);
        }
    }

    /**
     * Tolak bila $actor memberi izin/peran di luar yang ia pegang sendiri.
     * Super Admin bebas.
     *
     * @param  array<int, string>  $permissions
     */
    public static function ensureCanGrant(User $actor, array $permissions, bool $grantsSuperAdmin, string $errorKey): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $missing = array_diff($permissions, $actor->adminPermissions());

        if ($grantsSuperAdmin || $missing !== []) {
            throw ValidationException::withMessages([
                $errorKey => 'Anda tidak dapat memberikan akses yang tidak Anda miliki sendiri.',
            ]);
        }
    }

    /** @return Collection<int, User> */
    private static function globalAdmins(): Collection
    {
        return User::where('is_admin', true)
            ->with('roles.permissions')
            ->get()
            ->filter(fn (User $u) => blank($u->site))
            ->values();
    }
}
