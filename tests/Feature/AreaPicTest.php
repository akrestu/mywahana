<?php

use App\Models\AreaPic;
use App\Models\Site;
use App\Models\User;

beforeEach(function () {
    $this->artisan('admin:sync-permissions');
    Site::create(['value' => 'BAU', 'label' => 'PT. WBK Site BAU']);
    Site::create(['value' => 'MAS', 'label' => 'PT. WBK Site MAS']);
});

function picAdmin(?string $site = null): User
{
    $admin = User::factory()->create(['is_admin' => true, 'site' => $site]);
    $admin->syncRoles(['Sistem']);

    return $admin;
}

function picUserPayload(User $user, array $overrides = []): array
{
    return [
        'name' => $user->name,
        'nik' => $user->nik,
        'site' => $user->site,
        'participation_level' => $user->participation_level,
        ...$overrides,
    ];
}

test('admin menjadikan pengguna PIC area di site-nya', function () {
    $user = User::factory()->create(['site' => 'BAU', 'participation_level' => 'staff']);

    $this->actingAs(picAdmin())
        ->put("/admin/users/{$user->id}", picUserPayload($user, [
            'pic_areas' => ['BAU:kantor', 'BAU:tambang', 'MAS:mess'],
        ]))
        ->assertSessionHasNoErrors();

    // MAS diabaikan karena user tidak ditugaskan di site itu.
    expect($user->areaPics()->orderBy('area')->get(['site', 'area'])->toArray())->toBe([
        ['site' => 'BAU', 'area' => 'kantor'],
        ['site' => 'BAU', 'area' => 'tambang'],
    ]);

    $this->actingAs(picAdmin())
        ->get('/admin/users')
        ->assertInertia(fn ($page) => $page
            ->where('pic_area_options.tambang', 'Tambang / Pit')
            ->where('users.data', fn ($users) => collect($users)->firstWhere('id', $user->id)['pic_areas'] === ['BAU:kantor', 'BAU:tambang']));

    // Hapus centang → PIC dicabut.
    $this->actingAs(picAdmin())
        ->put("/admin/users/{$user->id}", picUserPayload($user, ['pic_areas' => ['BAU:tambang']]))
        ->assertSessionHasNoErrors();
    expect($user->areaPics()->pluck('area')->all())->toBe(['tambang']);
});

test('PIC area dicabut saat level pengguna menjadi non staff', function () {
    $user = User::factory()->create(['site' => 'BAU', 'participation_level' => 'staff']);
    AreaPic::create(['user_id' => $user->id, 'site' => 'BAU', 'area' => 'mess']);

    $this->actingAs(picAdmin())
        ->put("/admin/users/{$user->id}", picUserPayload($user, [
            'participation_level' => 'nonstaff',
            'pic_areas' => ['BAU:mess'],
        ]))
        ->assertSessionHasNoErrors();

    expect($user->areaPics()->count())->toBe(0);
});

test('admin site hanya mengubah PIC area di site-nya sendiri', function () {
    $user = User::factory()->create(['site' => 'BAU', 'participation_level' => 'staff']);
    $user->sites()->attach(Site::where('value', 'MAS')->value('id'));
    AreaPic::create(['user_id' => $user->id, 'site' => 'MAS', 'area' => 'kantor']);
    picAdmin(); // admin global tetap ada

    $this->actingAs(picAdmin('BAU'))
        ->put("/admin/users/{$user->id}", picUserPayload($user, ['pic_areas' => ['BAU:workshop']]))
        ->assertSessionHasNoErrors();

    expect($user->areaPics()->orderBy('site')->get(['site', 'area'])->toArray())->toBe([
        ['site' => 'BAU', 'area' => 'workshop'],
        ['site' => 'MAS', 'area' => 'kantor'],
    ]);
});

test('pic_areas dengan area tidak dikenal ditolak', function () {
    $user = User::factory()->create(['site' => 'BAU', 'participation_level' => 'staff']);

    $this->actingAs(picAdmin())
        ->put("/admin/users/{$user->id}", picUserPayload($user, ['pic_areas' => ['BAU:gudang']]))
        ->assertSessionHasErrors('pic_areas.0');
});
