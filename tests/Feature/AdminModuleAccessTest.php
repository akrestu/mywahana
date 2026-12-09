<?php

use App\Models\Site;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

function moduleAdmin(?array $modules): User
{
    return User::factory()->create(['is_admin' => true, 'admin_modules' => $modules, 'site' => null]);
}

test('admin lama tanpa admin_modules memegang semua modul', function () {
    $admin = moduleAdmin(null);

    expect($admin->adminModules())->toBe(['safety', 'hr', 'system']);
    $this->actingAs($admin)->get('/admin/bugar-selamat')->assertOk();
    $this->actingAs($admin)->get('/admin/hr-assessment')->assertOk();
    $this->actingAs($admin)->get('/admin/users')->assertOk();
});

test('admin HR tidak bisa membuka halaman safety dan sistem', function () {
    $admin = moduleAdmin(['hr']);

    $this->actingAs($admin)->get('/admin/hr-assessment')->assertOk();
    $this->actingAs($admin)->get('/admin/hr-assessment/questions')->assertOk();
    $this->actingAs($admin)->get('/admin/bugar-selamat')->assertForbidden();
    $this->actingAs($admin)->get('/admin/laporan-bahaya')->assertForbidden();
    $this->actingAs($admin)->get('/admin/assessment')->assertForbidden();
    $this->actingAs($admin)->get('/admin/users')->assertForbidden();
    $this->actingAs($admin)->get('/admin/targets')->assertForbidden();
    $this->actingAs($admin)->get('/admin/induction-attendance/export/safety')->assertForbidden();
});

test('admin safety tidak bisa membuka halaman HR', function () {
    $admin = moduleAdmin(['safety']);

    $this->actingAs($admin)->get('/admin/bugar-selamat')->assertOk();
    $this->actingAs($admin)->get('/admin/targets')->assertOk();
    $this->actingAs($admin)->get('/admin/hr-assessment')->assertForbidden();
    $this->actingAs($admin)->get('/admin/hr-assessment/questions')->assertForbidden();
    $this->actingAs($admin)->get('/admin/sites')->assertForbidden();
});

test('ringkasan admin HR diarahkan ke halaman modul HR', function () {
    $this->actingAs(moduleAdmin(['hr']))->get('/home')->assertRedirect('/admin/hr-assessment');
    $this->actingAs(moduleAdmin(['system']))->get('/home')->assertRedirect('/admin/users');
});

test('modul admin dikirim ke frontend', function () {
    $this->actingAs(moduleAdmin(['hr']))
        ->get('/admin/hr-assessment')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.admin_modules', ['hr']));
});

test('non-admin tetap diarahkan ke beranda', function () {
    $this->actingAs(User::factory()->create())->get('/admin/hr-assessment')->assertRedirect('/home');
});

test('admin sistem dapat mengatur modul admin pengguna', function () {
    $super = moduleAdmin(null);
    $target = User::factory()->create(['participation_level' => 'staff']);

    $this->actingAs($super)->put("/admin/users/{$target->id}", [
        'name' => $target->name,
        'nik' => $target->nik,
        'is_admin' => true,
        'admin_modules' => ['hr'],
        'participation_level' => 'staff',
    ])->assertRedirect();

    expect($target->fresh()->adminModules())->toBe(['hr']);

    $this->actingAs($super)->put("/admin/users/{$target->id}", [
        'name' => $target->name,
        'nik' => $target->nik,
        'is_admin' => true,
        'admin_modules' => ['finance'],
        'participation_level' => 'staff',
    ])->assertSessionHasErrors('admin_modules.0');
});

function adminPayload(User $user, array $overrides = []): array
{
    return [
        'name' => $user->name,
        'nik' => $user->nik,
        'participation_level' => 'staff',
        'is_admin' => true,
        'admin_modules' => ['safety', 'hr', 'system'],
        ...$overrides,
    ];
}

test('admin System tidak bisa mencabut akses System dari dirinya sendiri', function () {
    Site::create(['value' => 'BAU', 'label' => 'PT. WBK Site BAU']);
    $me = moduleAdmin(null);
    moduleAdmin(null); // admin System lain tetap ada

    foreach ([
        ['admin_modules' => ['safety', 'hr']],
        ['is_admin' => false, 'admin_modules' => []],
        ['site' => 'BAU'],
    ] as $change) {
        $this->actingAs($me)
            ->put("/admin/users/{$me->id}", adminPayload($me, $change))
            ->assertSessionHasErrors('admin_modules');
    }

    expect($me->fresh()->hasAdminModule('system'))->toBeTrue()
        ->and($me->fresh()->site)->toBeNull();
});

test('admin System boleh mengubah modul lain pada dirinya sendiri', function () {
    $me = moduleAdmin(null);

    $this->actingAs($me)
        ->put("/admin/users/{$me->id}", adminPayload($me, ['admin_modules' => ['system']]))
        ->assertSessionHasNoErrors();

    expect($me->fresh()->adminModules())->toBe(['system']);
});

test('admin System bisa mencabut admin System lain selama masih ada yang tersisa', function () {
    $me = moduleAdmin(null);
    $other = moduleAdmin(['system']);

    $this->actingAs($me)
        ->put("/admin/users/{$other->id}", adminPayload($other, ['is_admin' => false, 'admin_modules' => []]))
        ->assertSessionHasNoErrors();

    expect($other->fresh()->is_admin)->toBeFalse();
});
