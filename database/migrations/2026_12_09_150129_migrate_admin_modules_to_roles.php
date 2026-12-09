<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Pindahkan users.admin_modules (sistem modul lama) ke peran admin.
 *   NULL          -> Super Admin (akses semua, seperti sebelumnya)
 *   ['safety']    -> Safety, ['hr'] -> HR, ['system'] -> Sistem
 *   kombinasi     -> gabungan peran di atas
 * Kolom admin_modules belum dihapus: masih dipakai sampai pemeriksaan akses
 * beralih ke izin.
 */
return new class extends Migration
{
    private const MODULE_ROLE = ['safety' => 'Safety', 'hr' => 'HR', 'system' => 'Sistem'];

    public function up(): void
    {
        Artisan::call('admin:sync-permissions');

        User::where('is_admin', true)->each(function (User $user) {
            $raw = $user->getRawOriginal('admin_modules');
            $modules = is_string($raw) ? json_decode($raw, true) : $raw;
            $modules = is_array($modules) ? $modules : ($raw === null ? null : []);

            $roles = $modules === null
                ? [config('admin-features.super_admin_role')]
                : array_values(array_filter(array_map(fn ($m) => self::MODULE_ROLE[$m] ?? null, $modules)));

            $user->syncRoles($roles);
        });
    }

    public function down(): void
    {
        User::query()->each(fn (User $user) => $user->syncRoles([]));
    }
};
