<?php

use App\Models\Role;
use App\Models\Site;
use App\Models\User;

beforeEach(function () {
    $this->artisan('admin:sync-permissions');
    Site::create(['value' => 'BAU', 'label' => 'PT. WBK Site BAU']);
});

/** Admin global (tanpa site) dengan peran tertentu; tanpa argumen = Super Admin. */
function roleAdmin(string ...$roles): User
{
    $user = User::factory()->create(['is_admin' => true, 'site' => null]);
    if ($roles !== []) {
        $user->syncRoles($roles);
    }

    return $user;
}

function rolePayload(User $user, array $overrides = []): array
{
    return [
        'name' => $user->name,
        'nik' => $user->nik,
        'participation_level' => 'staff',
        'is_admin' => true,
        'role_ids' => $user->roles->pluck('id')->all(),
        ...$overrides,
    ];
}

function roleId(string $name): int
{
    return Role::findByName($name)->id;
}

test('peran bawaan membatasi halaman admin sesuai domainnya', function () {
    $hr = roleAdmin('HR');
    $this->actingAs($hr)->get('/admin/hr-assessment')->assertOk();
    $this->actingAs($hr)->get('/admin/bugar-selamat')->assertForbidden();
    $this->actingAs($hr)->get('/admin/users')->assertForbidden();
    $this->actingAs($hr)->get('/admin/induction-attendance/export/safety')->assertForbidden();

    $safety = roleAdmin('Safety');
    $this->actingAs($safety)->get('/admin/targets')->assertOk();
    $this->actingAs($safety)->get('/admin/hr-assessment')->assertForbidden();

    $sistem = roleAdmin('Sistem');
    $this->actingAs($sistem)->get('/admin/users')->assertOk();
    $this->actingAs($sistem)->get('/admin/roles')->assertForbidden();
    $this->actingAs($sistem)->get('/home')->assertRedirect('/admin/users');
});

test('admin System memberi peran kepada pengguna', function () {
    $target = User::factory()->create(['participation_level' => 'staff']);

    $this->actingAs(roleAdmin())
        ->put("/admin/users/{$target->id}", rolePayload($target, ['role_ids' => [roleId('HR'), roleId('Safety')]]))
        ->assertSessionHasNoErrors();

    expect($target->fresh()->getRoleNames()->sort()->values()->all())->toBe(['HR', 'Safety']);

    $this->actingAs(roleAdmin())
        ->put("/admin/users/{$target->id}", rolePayload($target, ['role_ids' => [99999]]))
        ->assertSessionHasErrors('role_ids.0');
});

test('mencabut status admin juga mencabut semua peran', function () {
    $target = roleAdmin('Safety');

    $this->actingAs(roleAdmin())
        ->put("/admin/users/{$target->id}", rolePayload($target, ['is_admin' => false]))
        ->assertSessionHasNoErrors();

    expect($target->fresh()->roles)->toBeEmpty();
});

test('admin tidak bisa mencabut akses kelola pengguna dari dirinya sendiri', function () {
    $me = roleAdmin();
    roleAdmin(); // admin System lain tetap ada

    foreach ([
        ['role_ids' => [roleId('Safety')]],
        ['is_admin' => false, 'role_ids' => []],
        ['site' => 'BAU'],
    ] as $change) {
        $this->actingAs($me)
            ->put("/admin/users/{$me->id}", rolePayload($me, $change))
            ->assertSessionHasErrors('role_ids');
    }

    expect($me->fresh()->isSuperAdmin())->toBeTrue()->and($me->fresh()->site)->toBeNull();
});

test('admin System bisa mencabut admin System lain selama masih ada yang tersisa', function () {
    $me = roleAdmin();
    $other = roleAdmin('Sistem');

    $this->actingAs($me)
        ->put("/admin/users/{$other->id}", rolePayload($other, ['role_ids' => [roleId('HR')]]))
        ->assertSessionHasNoErrors();

    expect($other->fresh()->getRoleNames()->all())->toBe(['HR']);
});

test('admin non-Super Admin tidak bisa memberi akses yang tidak ia miliki', function () {
    $sistem = roleAdmin('Sistem');
    $target = User::factory()->create(['participation_level' => 'staff']);

    foreach (['Super Admin', 'Safety'] as $role) {
        $this->actingAs($sistem)
            ->put("/admin/users/{$target->id}", rolePayload($target, ['role_ids' => [roleId($role)]]))
            ->assertSessionHasErrors('role_ids');
    }

    $this->actingAs($sistem)
        ->put("/admin/users/{$target->id}", rolePayload($target, ['role_ids' => [roleId('Sistem')]]))
        ->assertSessionHasNoErrors();
});

test('akun Super Admin tersembunyi dan terlindungi dari admin non-Super Admin', function () {
    $super = roleAdmin();
    $sistem = roleAdmin('Sistem');

    $this->actingAs($sistem)->get('/admin/users')->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('users.data', fn ($rows) => collect($rows)->doesntContain('id', $super->id))
            ->where('role_options', fn ($roles) => collect($roles)->doesntContain('name', 'Super Admin')));

    $this->actingAs($sistem)->put("/admin/users/{$super->id}", rolePayload($super, [
        'password' => 'PasswordBaru123',
        'password_confirmation' => 'PasswordBaru123',
    ]))->assertNotFound();
    $this->actingAs($sistem)->patch("/admin/users/{$super->id}/level", ['participation_level' => 'nonstaff'])->assertNotFound();
    $this->actingAs($sistem)->delete("/admin/users/{$super->id}")->assertNotFound();

    expect(User::find($super->id))->not->toBeNull();

    // Super Admin lain tetap bisa melihatnya.
    $this->actingAs(roleAdmin())->get('/admin/users')
        ->assertInertia(fn ($page) => $page->where('users.data', fn ($rows) => collect($rows)->contains('id', $super->id)));
});
