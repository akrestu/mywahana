<?php

use App\Models\Role;
use App\Support\AdminFeatures;
use Spatie\Permission\Models\Permission;

test('katalog menghasilkan izin view/manage per fitur', function () {
    $names = AdminFeatures::permissionNames();

    expect($names)->toContain('safety.laporan-bahaya.view', 'safety.laporan-bahaya.manage', 'hr.assessment.view', 'system.roles.manage')
        ->and($names)->toContain('safety.overview.view')
        ->and($names)->not->toContain('safety.overview.manage')
        ->and($names)->toHaveCount(count(array_unique($names)));
});

test('pola fitur memilih izin yang tepat', function () {
    expect(AdminFeatures::permissionsFor('hr.*'))
        ->toBe(['hr.assessment.view', 'hr.assessment.manage', 'hr.question-bank.view', 'hr.question-bank.manage'])
        ->and(AdminFeatures::permissionsFor(['system.sites']))->toBe(['system.sites.view', 'system.sites.manage'])
        ->and(AdminFeatures::permissionsFor('*'))->toBe(AdminFeatures::permissionNames());
});

test('sync membuat izin dan peran bawaan', function () {
    $this->artisan('admin:sync-permissions')->assertSuccessful();

    expect(Permission::pluck('name')->sort()->values()->all())
        ->toBe(collect(AdminFeatures::permissionNames())->sort()->values()->all());

    $super = Role::findByName('Super Admin');
    expect($super->is_locked)->toBeTrue()
        ->and($super->permissions)->toHaveCount(count(AdminFeatures::permissionNames()))
        ->and(Role::findByName('HR')->permissions->pluck('name')->all())->toBe(AdminFeatures::permissionsFor('hr.*'))
        ->and(Role::findByName('Safety')->is_locked)->toBeFalse();
});

test('sync berulang tidak menimpa isi peran yang sudah diatur admin', function () {
    $this->artisan('admin:sync-permissions');
    Role::findByName('Safety')->syncPermissions(['safety.bugar-selamat.view']);

    $this->artisan('admin:sync-permissions')->assertSuccessful();

    expect(Role::findByName('Safety')->permissions->pluck('name')->all())->toBe(['safety.bugar-selamat.view']);
});

test('fitur baru otomatis masuk Super Admin dan izin usang dihapus', function () {
    $this->artisan('admin:sync-permissions');
    Permission::findOrCreate('legacy.feature.view', 'web');

    config()->set('admin-features.features', [
        ...AdminFeatures::all(),
        'finance.payroll' => [
            'domain' => 'finance', 'label' => 'Payroll', 'href' => '/admin/payroll', 'icon' => 'Wallet', 'actions' => ['view'],
        ],
    ]);
    $this->artisan('admin:sync-permissions')->assertSuccessful();

    expect(Permission::where('name', 'legacy.feature.view')->exists())->toBeFalse()
        ->and(Role::findByName('Super Admin')->hasPermissionTo('finance.payroll.view'))->toBeTrue()
        ->and(Role::findByName('Safety')->hasPermissionTo('finance.payroll.view'))->toBeFalse();
});
