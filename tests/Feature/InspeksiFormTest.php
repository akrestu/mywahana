<?php

use App\Models\AreaPic;
use App\Models\InspeksiKantor;
use App\Models\InspeksiMess;
use App\Models\InspeksiTambang;
use App\Models\InspeksiWorkshop;
use App\Models\Site;
use App\Models\User;
use App\Notifications\InspeksiApprovalPic;
use App\Notifications\InspeksiKantorDibuat;
use App\Notifications\InspeksiMessDibuat;
use App\Notifications\InspeksiTambangDibuat;
use App\Notifications\InspeksiWorkshopDibuat;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

const TTD = 'data:image/png;base64,iVBORw0KGgo=';

beforeEach(function () {
    Site::create(['value' => 'BAU', 'label' => 'PT. WBK Site BAU']);
    Site::create(['value' => 'MAS', 'label' => 'PT. WBK Site MAS']);
});

dataset('jenis inspeksi', [
    'kantor' => ['kantor', InspeksiKantor::class, InspeksiKantorDibuat::class, ['departemen' => 'HSE']],
    'tambang' => ['tambang', InspeksiTambang::class, InspeksiTambangDibuat::class, ['departemen' => 'HSE', 'lokasi' => 'Pit 2']],
    'workshop' => ['workshop', InspeksiWorkshop::class, InspeksiWorkshopDibuat::class, ['departemen' => 'Plant']],
    'mess' => ['mess', InspeksiMess::class, InspeksiMessDibuat::class, ['lokasi' => 'Mess A']],
]);

function inspeksiStaff(string $site = 'BAU'): User
{
    return User::factory()->create(['participation_level' => 'staff', 'site' => $site]);
}

/** Staff yang ditunjuk sebagai PIC area untuk jenis inspeksi di site tertentu. */
function inspeksiPic(string $slug, string $site = 'BAU'): User
{
    $pic = inspeksiStaff($site);
    AreaPic::create(['user_id' => $pic->id, 'site' => $site, 'area' => $slug]);

    return $pic;
}

/** PIC menyetujui form agar alur lanjut ke re-inspeksi / selesai. */
function approveAsPic($test, string $slug, $record): void
{
    $test->actingAs($record->pic)
        ->post("/sap/inspeksi-{$slug}/{$record->id}/approval", ['ttd_pic' => TTD])
        ->assertRedirect(route("sap.inspeksi-{$slug}.index"));
}

function inspeksiPayload(string $model, array $extra, array $overrides = []): array
{
    $keys = $model::$scoreKeys;

    return array_merge([
        'tanggal' => today()->toDateString(),
        'project_site' => 'PT. WBK Site BAU',
        $keys[0] => 4,
        $keys[1] => 2,
    ], $extra, $overrides);
}

test('form inspeksi dapat dibuka staff beserta daftar PIC area', function (string $slug) {
    inspeksiStaff();
    $pic = inspeksiPic($slug);
    inspeksiPic($slug, 'MAS');
    // PIC area lain tidak ikut muncul.
    AreaPic::create(['user_id' => inspeksiStaff()->id, 'site' => 'BAU', 'area' => $slug === 'kantor' ? 'mess' : 'kantor']);

    $this->actingAs(inspeksiStaff())
        ->get("/sap/inspeksi-{$slug}/create")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component("sap/inspeksi-{$slug}/create")
            ->has('staffUsers', 3)
            ->has('picUsers', 1)
            ->where('picUsers.0.id', $pic->id)
            ->where('picUsers.0.sites', ['BAU'])
            ->has('sites', 1)
            ->has('user'));
})->with('jenis inspeksi');

test('inspeksi tersimpan dengan skor, foto, peserta, dan notifikasi', function (string $slug, string $model, string $notification, array $extra) {
    Storage::fake('public');
    Notification::fake();
    $inspektor = inspeksiStaff();
    $reInspektor = inspeksiStaff();
    $peserta = inspeksiStaff();
    $pic = inspeksiPic($slug);

    $response = $this->actingAs($inspektor)->post("/sap/inspeksi-{$slug}", inspeksiPayload($model, $extra, [
        'pic_id' => $pic->id,
        're_inspektor_id' => $reInspektor->id,
        'peserta_ids' => [$peserta->id],
        'foto' => ['temuan_1' => UploadedFile::fake()->image('temuan.jpg')],
        'ttd_inspektor' => TTD,
    ]));

    $record = $model::sole();
    $response->assertRedirect(route("sap.inspeksi-{$slug}.show", [$record, 'terkirim' => 1]));

    $max = count($model::$scoreKeys) * 4;
    expect($record)
        ->user_id->toBe($inspektor->id)
        ->pic_id->toBe($pic->id)
        ->status->toBe('menunggu_approval_pic')
        ->total_poin->toEqual(6)
        ->max_poin->toEqual($max)
        ->persentase->toEqual(round(6 / $max * 100, 1))
        ->risk_level->toBe('VH')
        ->and($record->peserta->pluck('id')->all())->toBe([$peserta->id])
        ->and($record->foto_items)->toHaveKey('temuan_1');

    expect($record->foto_items['temuan_1'])->toStartWith("inspeksi/{$slug}/{$record->id}/");
    Storage::disk('public')->assertExists($record->foto_items['temuan_1']);

    Notification::assertSentTo($pic, InspeksiApprovalPic::class);
    Notification::assertSentTo($peserta, $notification);
    // Re-inspektor baru diberi tahu setelah PIC menyetujui.
    Notification::assertNotSentTo($reInspektor, $notification);
})->with('jenis inspeksi');

test('inspeksi tanpa re-inspektor selesai setelah disetujui PIC', function (string $slug, string $model, string $notification, array $extra) {
    Notification::fake();
    $inspektor = inspeksiStaff();
    $pic = inspeksiPic($slug);

    $this->actingAs($inspektor)
        ->post("/sap/inspeksi-{$slug}", inspeksiPayload($model, $extra, ['pic_id' => $pic->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $record = $model::sole();
    expect($record->status)->toBe('menunggu_approval_pic');

    approveAsPic($this, $slug, $record);

    expect($record->fresh())
        ->status->toBe('selesai')
        ->ttd_pic->toBe(TTD)
        ->pic_approved_at->not->toBeNull();
    Notification::assertSentTo($inspektor, InspeksiApprovalPic::class);
})->with('jenis inspeksi');

test('inspeksi tidak bisa dikirim tanpa PIC area di site tersebut', function (string $slug, string $model, string $notification, array $extra) {
    $inspektor = inspeksiStaff();

    $this->actingAs($inspektor)
        ->post("/sap/inspeksi-{$slug}", inspeksiPayload($model, $extra))
        ->assertSessionHasErrors('pic_id');

    // PIC site lain, PIC area lain, atau diri sendiri juga ditolak.
    $picLain = inspeksiPic($slug, 'MAS');
    $areaLain = inspeksiStaff();
    AreaPic::create(['user_id' => $areaLain->id, 'site' => 'BAU', 'area' => $slug === 'kantor' ? 'mess' : 'kantor']);
    AreaPic::create(['user_id' => $inspektor->id, 'site' => 'BAU', 'area' => $slug]);

    foreach ([$picLain, $areaLain, $inspektor] as $bukanPic) {
        $this->actingAs($inspektor)
            ->post("/sap/inspeksi-{$slug}", inspeksiPayload($model, $extra, ['pic_id' => $bukanPic->id]))
            ->assertSessionHasErrors('pic_id');
    }

    expect($model::count())->toBe(0);
})->with('jenis inspeksi');

test('PIC dapat meminta revisi dan pembuat mengirim ulang', function (string $slug, string $model, string $notification, array $extra) {
    Storage::fake('public');
    Notification::fake();
    $inspektor = inspeksiStaff();
    $pic = inspeksiPic($slug);
    $this->actingAs($inspektor)->post("/sap/inspeksi-{$slug}", inspeksiPayload($model, $extra, [
        'pic_id' => $pic->id,
        'foto' => ['temuan_1' => UploadedFile::fake()->image('temuan.jpg')],
    ]));
    $record = $model::sole();
    $fotoLama = $record->foto_items['temuan_1'];

    // Pembuat belum bisa mengedit sebelum diminta revisi.
    $this->actingAs($inspektor)->get("/sap/inspeksi-{$slug}/{$record->id}/edit")->assertForbidden();
    $this->actingAs(inspeksiStaff())->post("/sap/inspeksi-{$slug}/{$record->id}/revisi", ['alasan' => 'x'])->assertForbidden();

    $this->actingAs($pic)
        ->post("/sap/inspeksi-{$slug}/{$record->id}/revisi", [])
        ->assertSessionHasErrors('alasan');
    $this->actingAs($pic)
        ->post("/sap/inspeksi-{$slug}/{$record->id}/revisi", ['alasan' => 'Lengkapi foto temuan'])
        ->assertRedirect(route("sap.inspeksi-{$slug}.index"));

    expect($record->fresh())
        ->status->toBe('revisi')
        ->revisi_catatan->toBe('Lengkapi foto temuan');
    Notification::assertSentTo($inspektor, InspeksiApprovalPic::class);

    $this->actingAs(inspeksiStaff())->get("/sap/inspeksi-{$slug}/{$record->id}/edit")->assertForbidden();
    $this->actingAs($inspektor)
        ->get("/sap/inspeksi-{$slug}/{$record->id}/edit")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component("sap/inspeksi-{$slug}/create")
            ->where('record.id', $record->id)
            ->where('record.revisi_catatan', 'Lengkapi foto temuan'));

    $keys = $model::$scoreKeys;
    $this->actingAs($inspektor)
        ->put("/sap/inspeksi-{$slug}/{$record->id}", inspeksiPayload($model, $extra, [
            'pic_id' => $pic->id,
            $keys[1] => 4,
            'foto_hapus' => ['temuan_1'],
            'foto' => ['temuan_2' => UploadedFile::fake()->image('baru.jpg')],
        ]))
        ->assertRedirect(route("sap.inspeksi-{$slug}.show", $record));

    $record->refresh();
    expect($record)
        ->status->toBe('menunggu_approval_pic')
        ->total_poin->toEqual(8)
        ->and($record->foto_items)->not->toHaveKey('temuan_1')->toHaveKey('temuan_2');
    Storage::disk('public')->assertMissing($fotoLama);

    // Tidak bisa direvisi lagi setelah dikirim ulang.
    $this->actingAs($inspektor)->get("/sap/inspeksi-{$slug}/{$record->id}/edit")->assertForbidden();
    approveAsPic($this, $slug, $record);
    expect($record->fresh()->status)->toBe('selesai');
})->with('jenis inspeksi');

test('PIC dapat menolak form secara langsung', function (string $slug, string $model, string $notification, array $extra) {
    Notification::fake();
    $inspektor = inspeksiStaff();
    $pic = inspeksiPic($slug);
    $reInspektor = inspeksiStaff();
    $this->actingAs($inspektor)->post("/sap/inspeksi-{$slug}", inspeksiPayload($model, $extra, [
        'pic_id' => $pic->id, 're_inspektor_id' => $reInspektor->id,
    ]));
    $record = $model::sole();

    // Selain PIC tidak bisa membuka atau memproses approval.
    $this->actingAs($reInspektor)->get("/sap/inspeksi-{$slug}/{$record->id}/approval")->assertForbidden();
    $this->actingAs($reInspektor)->post("/sap/inspeksi-{$slug}/{$record->id}/approval", ['ttd_pic' => TTD])->assertForbidden();
    // Re-inspeksi belum bisa sebelum PIC menyetujui.
    $this->actingAs($reInspektor)->post("/sap/inspeksi-{$slug}/{$record->id}/re-inspeksi", ['ttd_re_inspektor' => TTD])->assertForbidden();

    $this->actingAs($pic)
        ->get("/sap/inspeksi-{$slug}/{$record->id}/approval")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('sap/inspeksi/approval')
            ->where('kind', $slug));

    $this->actingAs($pic)
        ->get("/sap/inspeksi-{$slug}")
        ->assertInertia(fn (AssertableInertia $page) => $page->has('pendingApproval.data', 1));

    $this->actingAs($pic)
        ->post("/sap/inspeksi-{$slug}/{$record->id}/tolak-pic", ['alasan' => 'Bukan area ini'])
        ->assertRedirect(route("sap.inspeksi-{$slug}.index"));

    expect($record->fresh())
        ->status->toBe('ditolak')
        ->tolak_alasan->toBe('Bukan area ini');
    Notification::assertSentTo($inspektor, InspeksiApprovalPic::class);
    Notification::assertNotSentTo($reInspektor, $notification);

    $this->actingAs($pic)->post("/sap/inspeksi-{$slug}/{$record->id}/approval", ['ttd_pic' => TTD])->assertForbidden();
})->with('jenis inspeksi');

test('inspeksi menolak site dan petugas di luar site pelapor', function (string $slug, string $model, string $notification, array $extra) {
    $inspektor = inspeksiStaff();
    $pic = inspeksiPic($slug);

    $this->actingAs($inspektor)
        ->post("/sap/inspeksi-{$slug}", inspeksiPayload($model, $extra, ['pic_id' => $pic->id, 'project_site' => 'PT. WBK Site MAS']))
        ->assertForbidden();

    $this->actingAs($inspektor)
        ->post("/sap/inspeksi-{$slug}", inspeksiPayload($model, $extra, ['pic_id' => $pic->id, 're_inspektor_id' => inspeksiStaff('MAS')->id]))
        ->assertForbidden();

    expect($model::count())->toBe(0);
})->with('jenis inspeksi');

test('detail dan PDF inspeksi hanya untuk pihak terkait', function (string $slug, string $model, string $notification, array $extra) {
    Notification::fake();
    $inspektor = inspeksiStaff();
    $peserta = inspeksiStaff();
    $pic = inspeksiPic($slug);
    $this->actingAs($inspektor)->post("/sap/inspeksi-{$slug}", inspeksiPayload($model, $extra, ['pic_id' => $pic->id, 'peserta_ids' => [$peserta->id]]));
    $record = $model::sole();

    $this->actingAs($pic)
        ->get("/sap/inspeksi-{$slug}/{$record->id}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('is_pic', true));

    $this->actingAs(inspeksiStaff())->get("/sap/inspeksi-{$slug}/{$record->id}")->assertForbidden();
    $this->actingAs(inspeksiStaff())->get("/sap/inspeksi-{$slug}/{$record->id}/pdf")->assertForbidden();

    $this->actingAs($peserta)
        ->get("/sap/inspeksi-{$slug}/{$record->id}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component("sap/inspeksi-{$slug}/show")
            ->where('record.id', $record->id)
            ->where('is_ri', false)
            ->where('is_pic', false)
            ->where('terkirim', false));

    $this->actingAs($inspektor)
        ->get("/sap/inspeksi-{$slug}/{$record->id}?terkirim=1")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('terkirim', true));

    $this->actingAs($inspektor)
        ->get("/sap/inspeksi-{$slug}/{$record->id}/pdf")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
})->with('jenis inspeksi');

test('re-inspektor dapat mengonfirmasi inspeksi', function (string $slug, string $model, string $notification, array $extra) {
    Notification::fake();
    $reInspektor = inspeksiStaff();
    $pic = inspeksiPic($slug);
    $this->actingAs(inspeksiStaff())->post("/sap/inspeksi-{$slug}", inspeksiPayload($model, $extra, ['pic_id' => $pic->id, 're_inspektor_id' => $reInspektor->id]));
    $record = $model::sole();
    approveAsPic($this, $slug, $record);
    expect($record->fresh()->status)->toBe('menunggu_re_inspeksi');
    Notification::assertSentTo($reInspektor, $notification);

    $this->actingAs(inspeksiStaff())->get("/sap/inspeksi-{$slug}/{$record->id}/re-inspeksi")->assertForbidden();

    $this->actingAs($reInspektor)
        ->get("/sap/inspeksi-{$slug}/{$record->id}/re-inspeksi")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component("sap/inspeksi-{$slug}/re-inspeksi"));

    $this->actingAs($reInspektor)
        ->get("/sap/inspeksi-{$slug}")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component("sap/inspeksi-{$slug}/index")
            ->has('pendingReInspeksi.data', 1));

    $this->actingAs($reInspektor)
        ->post("/sap/inspeksi-{$slug}/{$record->id}/re-inspeksi", ['ttd_re_inspektor' => TTD])
        ->assertRedirect(route("sap.inspeksi-{$slug}.index"));

    expect($record->fresh())
        ->status->toBe('selesai')
        ->re_inspeksi_at->not->toBeNull();

    $this->actingAs($reInspektor)
        ->post("/sap/inspeksi-{$slug}/{$record->id}/re-inspeksi", ['ttd_re_inspektor' => TTD])
        ->assertForbidden();

    $this->actingAs($reInspektor)
        ->get("/sap/inspeksi-{$slug}/{$record->id}/re-inspeksi")
        ->assertRedirect(route("sap.inspeksi-{$slug}.show", $record));
})->with('jenis inspeksi');

test('re-inspektor dapat menolak inspeksi dengan alasan', function (string $slug, string $model, string $notification, array $extra) {
    Notification::fake();
    $reInspektor = inspeksiStaff();
    $pic = inspeksiPic($slug);
    $this->actingAs(inspeksiStaff())->post("/sap/inspeksi-{$slug}", inspeksiPayload($model, $extra, ['pic_id' => $pic->id, 're_inspektor_id' => $reInspektor->id]));
    $record = $model::sole();
    approveAsPic($this, $slug, $record);

    $this->actingAs($reInspektor)
        ->post("/sap/inspeksi-{$slug}/{$record->id}/tolak", [])
        ->assertSessionHasErrors('alasan');

    $this->actingAs($reInspektor)
        ->post("/sap/inspeksi-{$slug}/{$record->id}/tolak", ['alasan' => 'Data tidak sesuai'])
        ->assertRedirect(route("sap.inspeksi-{$slug}.index"));

    expect($record->fresh())
        ->status->toBe('ditolak')
        ->tolak_alasan->toBe('Data tidak sesuai');
})->with('jenis inspeksi');
