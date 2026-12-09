<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

/**
 * Buat (atau perbarui) akun Super Admin.
 *   php artisan db:seed --class=SuperAdminSeeder
 * Kredensial bisa diatur lewat .env: SUPERADMIN_NIK, SUPERADMIN_EMAIL, SUPERADMIN_PASSWORD.
 * Password hanya diisi saat akun baru dibuat; akun yang sudah ada tidak diubah passwordnya.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        Artisan::call('admin:sync-permissions');

        $nik = env('SUPERADMIN_NIK', 'SUPERADMIN');
        $password = env('SUPERADMIN_PASSWORD', 'GantiPassword123');

        $user = User::firstOrNew(['nik' => $nik]);
        $created = ! $user->exists;

        $user->fill([
            'name' => $user->name ?: 'Super Admin',
            'email' => $user->email ?: env('SUPERADMIN_EMAIL', 'superadmin@pt-wbk.id'),
            'is_admin' => true,
            'site' => null,
        ]);

        if ($created) {
            $user->password = Hash::make($password);
        }

        $user->save();
        $user->syncRoles([config('admin-features.super_admin_role')]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command?->info(($created ? 'Dibuat' : 'Diperbarui')." Super Admin: NIK {$nik} (id {$user->id})");
    }
}
