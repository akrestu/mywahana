<?php

use App\Models\ObservasiKeselamatan;
use App\Models\Site;
use App\Models\User;
use App\Notifications\ObservasiKeselamatanApprovalAtasan;
use App\Services\InboxService;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

const OK_TTD = 'data:image/png;base64,iVBORw0KGgo=';

beforeEach(function () {
    Site::create(['value' => 'BAU', 'label' => 'PT. WBK Site BAU', 'locations' => ['Pit 1']]);
    Site::create(['value' => 'MAS', 'label' => 'PT. WBK Site MAS']);
});

function okUser(string $level, string $site = 'BAU'): User
{
    return User::factory()->create(['site' => $site, 'participation_level' => $level]);
}

function okPayload(User $pekerja, User $atasan, array $overrides = []): array
{
    return array_merge([
        'site' => 'BAU',
        'tanggal' => today()->toDateString(),
        'jenis_pekerjaan' => 'Pengisian bahan bakar',
        'lokasi_kerja' => 'Pit 1',
        'pekerja_id' => $pekerja->id,
        'atasan_id' => $atasan->id,
    ], $overrides);
}

test('form OK menampilkan pekerja di site pengamat beserta levelnya', function () {
    $observer = okUser('staff');
    okUser('nonstaff');
    okUser('srstaff');
    okUser('nonstaff', 'MAS');

    $this->actingAs($observer)
        ->get('/sap/observasi-keselamatan/create')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('workers', 2)
            ->where('workers.0.participation_level', fn ($l) => in_array($l, ['nonstaff', 'srstaff'], true))
            ->has('staffUsers.0.participation_level'));
});

test('pekerja dan atasan wajib dipilih', function () {
    $this->actingAs(okUser('staff'))
        ->post('/sap/observasi-keselamatan', okPayload(okUser('nonstaff'), okUser('staff'), [
            'pekerja_id' => null, 'atasan_id' => null,
        ]))
        ->assertSessionHasErrors(['pekerja_id', 'atasan_id']);

    expect(ObservasiKeselamatan::count())->toBe(0);
});

test('atasan harus satu level di atas pekerja', function (string $pekerjaLevel, string $atasanLevel, bool $valid) {
    Notification::fake();
    $response = $this->actingAs(okUser('staff'))
        ->post('/sap/observasi-keselamatan', okPayload(okUser($pekerjaLevel), okUser($atasanLevel)));

    if ($valid) {
        $response->assertSessionHasNoErrors();
        expect(ObservasiKeselamatan::sole()->atasan_status)->toBe('menunggu');
    } else {
        $response->assertSessionHasErrors('atasan_id');
        expect(ObservasiKeselamatan::count())->toBe(0);
    }
})->with([
    'nonstaff → staff' => ['nonstaff', 'staff', true],
    'nonstaff → sr staff' => ['nonstaff', 'srstaff', true],
    'nonstaff → nonstaff' => ['nonstaff', 'nonstaff', false],
    'staff → sr staff' => ['staff', 'srstaff', true],
    'staff → staff' => ['staff', 'staff', false],
    'sr staff → sr staff' => ['srstaff', 'srstaff', true],
    'sr staff → staff' => ['srstaff', 'staff', false],
]);

test('pekerja dan atasan harus di site yang sama, dan pengamat bukan atasan', function () {
    $observer = okUser('srstaff');

    $this->actingAs($observer)
        ->post('/sap/observasi-keselamatan', okPayload(okUser('nonstaff', 'MAS'), okUser('staff')))
        ->assertSessionHasErrors('pekerja_id');
    $this->actingAs($observer)
        ->post('/sap/observasi-keselamatan', okPayload(okUser('nonstaff'), okUser('staff', 'MAS')))
        ->assertSessionHasErrors('atasan_id');
    $this->actingAs($observer)
        ->post('/sap/observasi-keselamatan', okPayload(okUser('nonstaff'), $observer))
        ->assertSessionHasErrors('atasan_id');

    expect(ObservasiKeselamatan::count())->toBe(0);
});

test('atasan menyetujui observasi dan pengamat diberi tahu', function () {
    Notification::fake();
    $observer = okUser('staff');
    $atasan = okUser('staff');
    $this->actingAs($observer)->post('/sap/observasi-keselamatan', okPayload(okUser('nonstaff'), $atasan));
    $record = ObservasiKeselamatan::sole();

    Notification::assertSentTo($atasan, ObservasiKeselamatanApprovalAtasan::class);

    $this->actingAs(okUser('staff'))->get("/sap/observasi-keselamatan/{$record->id}/approval-atasan")->assertForbidden();
    $this->actingAs($atasan)
        ->get("/sap/observasi-keselamatan/{$record->id}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('is_atasan', true));
    $this->actingAs($atasan)
        ->get('/sap/observasi-keselamatan')
        ->assertInertia(fn (AssertableInertia $page) => $page->has('pendingAtasan.data', 1));
    $this->actingAs($atasan)
        ->get("/sap/observasi-keselamatan/{$record->id}/approval-atasan")
        ->assertInertia(fn (AssertableInertia $page) => $page->component('sap/observasi-keselamatan/approval-atasan'));

    $this->actingAs($atasan)
        ->post("/sap/observasi-keselamatan/{$record->id}/approval-atasan", ['atasan_signature' => OK_TTD])
        ->assertRedirect(route('sap.observasi-keselamatan.index'));

    expect($record->fresh())
        ->atasan_status->toBe('disetujui')
        ->atasan_disetujui_at->not->toBeNull()
        // Konfirmasi PJ tetap berjalan terpisah.
        ->status->toBe('menunggu_konfirmasi');
    Notification::assertSentTo($observer, ObservasiKeselamatanApprovalAtasan::class);

    $this->actingAs($atasan)
        ->post("/sap/observasi-keselamatan/{$record->id}/approval-atasan", ['atasan_signature' => OK_TTD])
        ->assertForbidden();
});

test('atasan menolak observasi dengan alasan', function () {
    Notification::fake();
    $atasan = okUser('srstaff');
    $this->actingAs(okUser('staff'))->post('/sap/observasi-keselamatan', okPayload(okUser('staff'), $atasan));
    $record = ObservasiKeselamatan::sole();

    $this->actingAs($atasan)
        ->post("/sap/observasi-keselamatan/{$record->id}/tolak-atasan", [])
        ->assertSessionHasErrors('alasan');
    $this->actingAs($atasan)
        ->post("/sap/observasi-keselamatan/{$record->id}/tolak-atasan", ['alasan' => 'Pekerja salah'])
        ->assertRedirect(route('sap.observasi-keselamatan.index'));

    expect($record->fresh())
        ->atasan_status->toBe('ditolak')
        ->atasan_tolak_alasan->toBe('Pekerja salah');
});

test('approval atasan muncul di inbox', function () {
    Notification::fake();
    $atasan = okUser('staff');
    $this->actingAs(okUser('staff'))->post('/sap/observasi-keselamatan', okPayload(okUser('nonstaff'), $atasan));

    expect(app(InboxService::class)->countForMe($atasan))->toBe(1)
        ->and(app(InboxService::class)->forMe($atasan)->first()['action_label'])->toBe('Approval');
});

test('atasan harus dari departemen yang sama dengan pekerja', function () {
    Notification::fake();
    $observer = okUser('staff');
    $pekerja = User::factory()->create(['site' => 'BAU', 'participation_level' => 'nonstaff', 'departemen' => 'Production']);
    $lain = User::factory()->create(['site' => 'BAU', 'participation_level' => 'staff', 'departemen' => 'Maintenance']);
    $sama = User::factory()->create(['site' => 'BAU', 'participation_level' => 'staff', 'departemen' => 'Production']);

    $this->actingAs($observer)
        ->post('/sap/observasi-keselamatan', okPayload($pekerja, $lain))
        ->assertSessionHasErrors('atasan_id');

    $this->actingAs($observer)
        ->post('/sap/observasi-keselamatan', okPayload($pekerja, $sama))
        ->assertSessionHasNoErrors();

    expect(ObservasiKeselamatan::sole()->atasan_id)->toBe($sama->id);
});
