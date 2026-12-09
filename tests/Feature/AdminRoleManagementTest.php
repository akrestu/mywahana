<?php

use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(fn () => $this->artisan('admin:sync-permissions'));

function superAdmin(): User
{
    return User::factory()->create(['is_admin' => true, 'site' => null]);
}

test('halaman peran menampilkan peran dan katalog fitur', function () {
    $this->actingAs(superAdmin())
        ->get('/admin/roles')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/roles')
            ->has('roles', 4)
            ->where('roles.0.name', 'Super Admin')
            ->where('roles.0.is_locked', true)
            ->where('catalog.0.key', 'safety')
            ->where('catalog.1.key', 'hr'));
});

test('membuat peran baru; izin kelola otomatis menyertakan lihat', function () {
    $this->actingAs(superAdmin())->post('/admin/roles', [
        'name' => 'Admin Training',
        'description' => 'Assessment Safety & HR',
        'permissions' => ['safety.assessment.manage', 'hr.assessment.view'],
    ])->assertRedirect('/admin/roles');

    expect(Role::findByName('Admin Training')->permissions->pluck('name')->sort()->values()->all())
        ->toBe(['hr.assessment.view', 'safety.assessment.manage', 'safety.assessment.view']);
});

test('nama peran unik dan izin harus ada di katalog', function () {
    $this->actingAs(superAdmin())
        ->post('/admin/roles', ['name' => 'Safety', 'permissions' => ['finance.payroll.view']])
        ->assertSessionHasErrors(['name', 'permissions.0']);
});

test('peran terkunci tidak bisa diubah atau dihapus', function () {
    $super = Role::findByName('Super Admin');

    $this->actingAs(superAdmin())->put("/admin/roles/{$super->id}", ['name' => 'X', 'permissions' => []])->assertForbidden();
    $this->actingAs(superAdmin())->delete("/admin/roles/{$super->id}")->assertForbidden();
});

test('peran yang masih dipakai tidak bisa dihapus', function () {
    $hr = User::factory()->create(['is_admin' => true]);
    $hr->syncRoles(['HR']);

    $this->actingAs(superAdmin())->delete('/admin/roles/'.Role::findByName('HR')->id);

    expect(Role::where('name', 'HR')->exists())->toBeTrue();

    $unused = Role::findByName('Sistem');
    $this->actingAs(superAdmin())->delete("/admin/roles/{$unused->id}")->assertRedirect('/admin/roles');
    expect(Role::whereKey($unused->id)->exists())->toBeFalse();
});

test('admin tidak bisa melepas izin kelola pengguna dari peran yang ia andalkan', function () {
    $role = Role::create(['name' => 'Pengelola', 'guard_name' => 'web']);
    $role->syncPermissions(['system.users.view', 'system.users.manage', 'system.roles.view', 'system.roles.manage']);
    $me = User::factory()->create(['is_admin' => true, 'site' => null]);
    $me->syncRoles([$role]);

    $this->actingAs($me)
        ->put("/admin/roles/{$role->id}", ['name' => 'Pengelola', 'permissions' => ['system.roles.view', 'system.roles.manage']])
        ->assertSessionHasErrors('permissions');

    expect($role->fresh()->hasPermissionTo('system.users.manage'))->toBeTrue();
});

test('admin non-Super Admin tidak bisa membuat peran dengan izin yang tidak ia miliki', function () {
    $role = Role::create(['name' => 'Pengelola', 'guard_name' => 'web']);
    $role->syncPermissions(['system.roles.view', 'system.roles.manage']);
    $me = User::factory()->create(['is_admin' => true, 'site' => null]);
    $me->syncRoles([$role]);

    $this->actingAs($me)
        ->post('/admin/roles', ['name' => 'Bocor', 'permissions' => ['safety.laporan-bahaya.manage']])
        ->assertSessionHasErrors('permissions');

    $this->actingAs($me)
        ->post('/admin/roles', ['name' => 'Aman', 'permissions' => ['system.roles.view']])
        ->assertSessionHasNoErrors();
});

test('tanpa izin peran tidak bisa membuka atau mengubah peran', function () {
    $sistem = User::factory()->create(['is_admin' => true, 'site' => null]);
    $sistem->syncRoles(['Sistem']);

    $this->actingAs($sistem)->get('/admin/roles')->assertForbidden();
    $this->actingAs($sistem)->post('/admin/roles', ['name' => 'X', 'permissions' => []])->assertForbidden();
});
