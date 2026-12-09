<?php

use App\Models\LaporanBahaya;
use App\Models\Role;
use App\Models\User;
use App\Support\AdminFeatures;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

beforeEach(fn () => $this->artisan('admin:sync-permissions'));

function adminWithPermissions(array $permissions): User
{
    $role = Role::create(['name' => 'Uji '.uniqid(), 'guard_name' => 'web']);
    $role->syncPermissions($permissions);

    $user = User::factory()->create(['is_admin' => true, 'site' => null]);
    $user->syncRoles([$role]);

    return $user;
}

function laporanBahaya(): LaporanBahaya
{
    return LaporanBahaya::forceCreate([
        'user_id' => User::factory()->create()->id, 'tanggal' => now()->toDateString(),
        'site' => 'BAU', 'lokasi' => 'Pit 1', 'deskripsi_bahaya' => 'Jalan licin', 'tindakan_perbaikan' => 'Rambu',
        'probabilitas' => 1, 'frekuensi' => 1, 'severity' => 1, 'tingkat_risiko' => 'C', 'status_tindakan' => 'pending',
    ]);
}

test('setiap route admin dijaga izin fitur yang ada di katalog', function () {
    $known = AdminFeatures::permissionNames();
    $unguarded = [];
    $unknown = [];

    foreach (Route::getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'admin') || $route->getName() === 'admin.index') {
            continue;
        }
        // Absensi induksi memeriksa izin di controller sesuai {type}.
        if ($route->getName() === 'admin.induction-attendance.export') {
            continue;
        }

        $permissions = collect($route->gatherMiddleware())
            ->filter(fn ($m) => is_string($m) && str_starts_with($m, 'permission:'))
            ->flatMap(fn ($m) => explode('|', substr($m, strlen('permission:'))));

        if ($permissions->isEmpty()) {
            $unguarded[] = $route->uri();
        }
        $unknown = [...$unknown, ...$permissions->diff($known)->all()];
    }

    expect($unguarded)->toBe([])->and($unknown)->toBe([]);
});

test('izin view boleh membuka halaman tetapi tidak boleh menghapus', function () {
    $admin = adminWithPermissions(['safety.laporan-bahaya.view']);
    $laporan = laporanBahaya();

    $this->actingAs($admin)->get('/admin/laporan-bahaya')->assertOk();
    $this->actingAs($admin)->delete("/admin/laporan-bahaya/{$laporan->id}")->assertForbidden();
    $this->actingAs($admin)->patch("/admin/laporan-bahaya/{$laporan->id}/status", ['status_tindakan' => 'Selesai'])->assertForbidden();
    $this->actingAs($admin)->get('/admin/bugar-selamat')->assertForbidden();

    expect(LaporanBahaya::whereKey($laporan->id)->exists())->toBeTrue();
});

test('izin manage boleh menghapus', function () {
    $admin = adminWithPermissions(['safety.laporan-bahaya.view', 'safety.laporan-bahaya.manage']);
    $laporan = laporanBahaya();

    $this->actingAs($admin)->delete("/admin/laporan-bahaya/{$laporan->id}")->assertRedirect();

    expect(LaporanBahaya::whereKey($laporan->id)->exists())->toBeFalse();
});

test('admin tanpa peran tidak bisa membuka halaman admin apa pun', function () {
    $admin = adminWithPermissions([]);

    $this->actingAs($admin)->get('/home')->assertRedirect('/settings/profile');
    $this->actingAs($admin)->get('/admin/laporan-bahaya')->assertForbidden();
    $this->actingAs($admin)->get('/admin/users')->assertForbidden();
});

test('ringkasan mengarahkan ke fitur pertama yang dimiliki', function () {
    $this->actingAs(adminWithPermissions(['safety.targets.view']))->get('/home')->assertRedirect('/admin/targets');
});

test('detail laporan karyawan lain hanya untuk pemegang izin laporan bahaya', function () {
    $laporan = laporanBahaya();

    $this->actingAs(adminWithPermissions(['hr.assessment.view']))
        ->get("/laporan-bahaya/{$laporan->id}")->assertForbidden();
    $this->actingAs(adminWithPermissions(['safety.laporan-bahaya.view']))
        ->get("/laporan-bahaya/{$laporan->id}")->assertOk();
});

test('super admin memegang semua izin termasuk fitur baru', function () {
    $super = User::factory()->create(['is_admin' => true]);

    expect($super->isSuperAdmin())->toBeTrue()
        ->and($super->can('finance.payroll.view'))->toBeTrue()
        ->and($super->adminPermissions())->toBe(AdminFeatures::permissionNames());
});

test('izin admin dikirim ke frontend', function () {
    $this->actingAs(adminWithPermissions(['hr.assessment.view']))
        ->get('/admin/hr-assessment')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.permissions', ['hr.assessment.view']));
});

test('menu admin hanya berisi fitur yang boleh dilihat, dikelompokkan per domain', function () {
    $this->actingAs(adminWithPermissions(['hr.assessment.view', 'safety.targets.view', 'safety.targets.manage']))
        ->get('/admin/hr-assessment')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('admin_menu.0.label', 'K3 / Safety')
            ->where('admin_menu.0.items.0.key', 'safety.targets')
            ->where('admin_menu.1.label', 'HR')
            ->where('admin_menu.1.items.0.href', '/admin/hr-assessment')
            ->count('admin_menu', 2));
});

test('menu super admin memuat ringkasan di atas, tautan tambahan, dan peran admin', function () {
    $menu = AdminFeatures::menuFor(AdminFeatures::permissionNames());

    expect($menu[0])->toMatchArray(['label' => null])
        ->and($menu[0]['items'][0]['href'])->toBe('/home')
        ->and(collect($menu)->pluck('items')->flatten(1)->pluck('href'))
        ->toContain('/admin/assessment/feedback', '/admin/roles');
});

test('karyawan tidak menerima menu admin', function () {
    $this->actingAs(User::factory()->create())
        ->get('/settings/profile')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('admin_menu', []));
});
