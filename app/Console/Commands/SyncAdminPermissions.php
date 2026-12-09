<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Support\AdminFeatures;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Samakan tabel izin dengan katalog fitur (config/admin-features.php) dan
 * pastikan peran bawaan ada. Aman dijalankan berulang; jalankan setiap deploy.
 */
class SyncAdminPermissions extends Command
{
    protected $signature = 'admin:sync-permissions';

    protected $description = 'Sinkronkan izin admin dari katalog fitur dan siapkan peran bawaan';

    public function handle(): int
    {
        $guard = config('auth.defaults.guard', 'web');
        $names = AdminFeatures::permissionNames();

        foreach ($names as $name) {
            Permission::findOrCreate($name, $guard);
        }

        // Izin untuk fitur yang sudah dihapus dari katalog ikut dibuang.
        $stale = Permission::where('guard_name', $guard)->whereNotIn('name', $names)->get();
        $stale->each->delete();

        foreach (config('admin-features.default_roles', []) as $name => $definition) {
            $role = Role::where('name', $name)->where('guard_name', $guard)->first();
            $isNew = $role === null;
            $locked = (bool) ($definition['locked'] ?? false);

            $role ??= Role::create(['name' => $name, 'guard_name' => $guard]);
            $role->forceFill([
                'description' => $role->description ?? ($definition['description'] ?? null),
                'is_locked' => $locked,
            ])->save();

            // Peran terkunci selalu memegang semua izin; peran lain hanya diisi
            // saat pertama dibuat, setelah itu milik admin.
            if ($isNew || $locked) {
                $role->syncPermissions(AdminFeatures::permissionsFor($definition['features']));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->info(sprintf('%d izin disinkronkan, %d izin usang dihapus.', count($names), $stale->count()));

        return self::SUCCESS;
    }
}
