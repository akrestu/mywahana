<?php

namespace App\Http\Controllers;

use App\Models\ObservasiKeselamatan;
use App\Models\Site;
use App\Models\User;
use App\Notifications\ObservasiKeselamatanApprovalAtasan;
use App\Notifications\ObservasiKeselamatanKonfirmasi;
use App\Rules\Signature;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ObservasiKeselamatanController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $myRecords = ObservasiKeselamatan::where('user_id', $user->id)
            ->with('penanggungJawab:id,name,jabatan', 'pekerja:id,name', 'atasan:id,name')
            ->orderByDesc('tanggal')
            ->orderByDesc('created_at')
            ->paginate(15, pageName: 'my_page');

        $pendingKonfirmasi = ObservasiKeselamatan::where('penanggung_jawab_id', $user->id)
            ->where('user_id', '!=', $user->id)
            ->where('status', 'menunggu_konfirmasi')
            ->with('user:id,name,nik,jabatan,site')
            ->orderByDesc('tanggal')
            ->orderByDesc('created_at')
            ->paginate(15, pageName: 'pj_page');

        $pendingAtasan = ObservasiKeselamatan::where('atasan_id', $user->id)
            ->where('atasan_status', 'menunggu')
            ->with('user:id,name,nik,jabatan,site', 'pekerja:id,name')
            ->orderByDesc('tanggal')
            ->orderByDesc('created_at')
            ->paginate(15, pageName: 'atasan_page');

        // Sudah diputuskan oleh user sebagai PJ atau sebagai atasan pekerja.
        $confirmedAsPJ = ObservasiKeselamatan::where(fn ($q) => $q
            ->where(fn ($pj) => $pj->where('penanggung_jawab_id', $user->id)
                ->where('user_id', '!=', $user->id)
                ->whereIn('status', ['dikonfirmasi', 'ditolak']))
            ->orWhere(fn ($at) => $at->where('atasan_id', $user->id)
                ->whereIn('atasan_status', ['disetujui', 'ditolak'])))
            ->with('user:id,name,nik,jabatan,site', 'pekerja:id,name')
            ->orderByDesc('tanggal')
            ->orderByDesc('created_at')
            ->paginate(15, pageName: 'pj_confirmed_page');

        return Inertia::render('sap/observasi-keselamatan/index', [
            'myRecords' => $myRecords,
            'pendingKonfirmasi' => $pendingKonfirmasi,
            'pendingAtasan' => $pendingAtasan,
            'confirmedAsPJ' => $confirmedAsPJ,
        ]);
    }

    public function create(Request $request)
    {
        $user = $request->user()->load('sites:id,value');
        $siteValues = $user->assignedSiteValues();
        $staffUsers = User::whereIn('participation_level', ['staff', 'srstaff'])
            ->with('sites:id,value')
            ->where(function ($query) use ($siteValues) {
                $query->whereIn('site', $siteValues)
                    ->orWhereHas('sites', fn ($sites) => $sites->whereIn('value', $siteValues));
            })
            ->orderBy('name')
            ->get(['id', 'name', 'nik', 'jabatan', 'departemen', 'site', 'participation_level'])
            ->map(fn (User $staff) => [
                'id' => $staff->id, 'name' => $staff->name, 'nik' => $staff->nik,
                'jabatan' => $staff->jabatan, 'site' => $staff->site,
                'participation_level' => $staff->participation_level,
                'departemen' => $staff->departemen,
                'sites' => $staff->assignedSiteValues(),
            ]);

        // Pekerja yang bisa diobservasi: semua pengguna di site pengamat.
        $workers = User::with('sites:id,value')
            ->where('id', '!=', $user->id)
            ->where(fn ($query) => $query->whereIn('site', $siteValues)
                ->orWhereHas('sites', fn ($sites) => $sites->whereIn('value', $siteValues)))
            ->orderBy('name')
            ->get(['id', 'name', 'nik', 'jabatan', 'departemen', 'site', 'participation_level'])
            ->map(fn (User $w) => [
                'id' => $w->id, 'name' => $w->name, 'nik' => $w->nik,
                'jabatan' => $w->jabatan, 'site' => $w->site,
                'participation_level' => $w->participation_level ?? 'nonstaff',
                'departemen' => $w->departemen,
                'sites' => $w->assignedSiteValues(),
            ]);

        return Inertia::render('sap/observasi-keselamatan/create', [
            'user' => $user->only('id', 'name', 'nik', 'jabatan', 'site'),
            'staffUsers' => $staffUsers,
            'workers' => $workers,
            'sites' => Site::whereIn('value', $siteValues)->orderBy('label')->get(['value', 'label', 'locations']),
        ]);
    }

    public function store(Request $request)
    {
        $checklistRule = ['nullable', 'in:aman,beresiko'];

        $validated = $request->validate([
            'site' => ['required', 'string', Rule::exists('sites', 'value')],
            'penanggung_jawab_id' => ['nullable', 'exists:users,id'],
            'pekerja_id' => ['required', 'exists:users,id'],
            'atasan_id' => ['required', 'exists:users,id', 'different:pekerja_id'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'jenis_pekerjaan' => ['required', 'string', 'max:255'],
            'lokasi_kerja' => ['required', 'string', 'max:255'],
            'peralatan_digunakan' => ['nullable', 'string', 'max:255'],
            // Prosedur
            'cl_prosedur_mine_permit' => $checklistRule,
            'cl_prosedur_komisioning' => $checklistRule,
            'cl_prosedur_p2h' => $checklistRule,
            'cl_prosedur_instruksi_kerja' => $checklistRule,
            'cl_prosedur_loto' => $checklistRule,
            'cl_prosedur_sop_jsa' => $checklistRule,
            // APD
            'cl_apd_kepala' => $checklistRule,
            'cl_apd_mata_wajah' => $checklistRule,
            'cl_apd_pendengaran' => $checklistRule,
            'cl_apd_pernapasan' => $checklistRule,
            'cl_apd_pelindung_jatuh' => $checklistRule,
            'cl_apd_pelindung_tenggelam' => $checklistRule,
            'cl_apd_lengan_tangan' => $checklistRule,
            'cl_apd_paha_kaki' => $checklistRule,
            // Posisi
            'cl_posisi_mengangkat' => $checklistRule,
            'cl_posisi_mengubah_posisi' => $checklistRule,
            'cl_posisi_mengatur_pekerjaan' => $checklistRule,
            'cl_posisi_dekat_listrik' => $checklistRule,
            'cl_posisi_dekat_berbahaya' => $checklistRule,
            'cl_posisi_dekat_longsor' => $checklistRule,
            'cl_posisi_dekat_air' => $checklistRule,
            'cl_posisi_turun_naik' => $checklistRule,
            // Kendaraan
            'cl_kendaraan_sim_sio' => $checklistRule,
            'cl_kendaraan_sabuk' => $checklistRule,
            'cl_kendaraan_kecepatan' => $checklistRule,
            'cl_kendaraan_jarak' => $checklistRule,
            'cl_kendaraan_haluan' => $checklistRule,
            'cl_kendaraan_buggy_whip' => $checklistRule,
            'cl_kendaraan_radio' => $checklistRule,
            'cl_kendaraan_lampu' => $checklistRule,
            // Peralatan
            'cl_peralatan_pemilihan' => $checklistRule,
            'cl_peralatan_safety_guard' => $checklistRule,
            'cl_peralatan_pemakaian' => $checklistRule,
            'cl_peralatan_angkat' => $checklistRule,
            'cl_peralatan_elektrikal' => $checklistRule,
            'cl_peralatan_tangan' => $checklistRule,
            // Lingkungan
            'cl_lingkungan_kebersihan' => $checklistRule,
            'cl_lingkungan_tumpahan' => $checklistRule,
            'cl_lingkungan_pencahayaan' => $checklistRule,
            'cl_lingkungan_kebisingan' => $checklistRule,
            'cl_lingkungan_barikade' => $checklistRule,
            'cl_lingkungan_rambu' => $checklistRule,
            'cl_lingkungan_limbah' => $checklistRule,
            // Lain-lain
            'll_1_label' => ['nullable', 'string', 'max:100'],
            'll_1_nilai' => $checklistRule,
            'll_2_label' => ['nullable', 'string', 'max:100'],
            'll_2_nilai' => $checklistRule,
            'll_3_label' => ['nullable', 'string', 'max:100'],
            'll_3_nilai' => $checklistRule,
            'll_4_label' => ['nullable', 'string', 'max:100'],
            'll_4_nilai' => $checklistRule,
            // Narasi
            'tindakan_kondisi_aman' => ['nullable', 'string'],
            'tindakan_meningkatkan_selamat' => ['nullable', 'string'],
            'tindakan_kondisi_tidak_aman' => ['nullable', 'string'],
            'tindakan_segera' => ['nullable', 'string'],
            'tindakan_mencegah_terulang' => ['nullable', 'string'],
            'status_temuan' => ['nullable', 'array'],
            'status_temuan.*' => ['string', 'in:sudah_selesai,perlu_penanganan,sedang_diperbaiki,menunggu_material'],
            'catatan' => ['nullable', 'string'],
        ], [
            'pekerja_id.required' => 'Pilih pekerja yang diobservasi.',
            'atasan_id.required' => 'Pilih atasan pekerja untuk approval.',
            'atasan_id.different' => 'Atasan tidak boleh pekerja yang sama.',
        ]);

        $actor = $request->user()->load('sites:id,value');
        abort_unless(in_array($validated['site'], $actor->assignedSiteValues(), true), 403);

        if (empty($validated['penanggung_jawab_id'])) {
            $validated['penanggung_jawab_id'] = $request->user()->id;
        } elseif (! User::whereKey($validated['penanggung_jawab_id'])
            ->whereIn('participation_level', ['staff', 'srstaff'])
            ->assignedToSite($validated['site'])
            ->exists()) {
            return back()->withErrors([
                'penanggung_jawab_id' => 'Penanggung jawab harus ditugaskan pada site yang dipilih.',
            ]);
        }

        $pekerja = User::whereKey($validated['pekerja_id'])->assignedToSite($validated['site'])->first();
        if (! $pekerja) {
            throw ValidationException::withMessages(['pekerja_id' => 'Pekerja harus berada di site yang dipilih.']);
        }

        $atasanValid = User::whereKey($validated['atasan_id'])
            ->whereKeyNot($actor->id)
            ->whereIn('participation_level', ObservasiKeselamatan::atasanLevelsFor($pekerja->participation_level))
            // Atasan dari departemen yang sama, bila departemen pekerja terisi.
            ->when($pekerja->departemen, fn ($q, $dept) => $q->where('departemen', $dept))
            ->assignedToSite($validated['site'])
            ->exists();
        if (! $atasanValid) {
            throw ValidationException::withMessages([
                'atasan_id' => 'Atasan harus berada di site dan departemen yang sama dengan level di atas pekerja.',
            ]);
        }

        $ok = $request->user()->observasiKeselamatans()->create([
            ...$validated,
            'atasan_status' => 'menunggu',
        ]);

        $ok->load('user', 'pekerja', 'atasan');

        if ($ok->penanggungJawab) {
            $ok->penanggungJawab->notify(new ObservasiKeselamatanKonfirmasi($ok));
        }
        $ok->atasan->notify(new ObservasiKeselamatanApprovalAtasan($ok, 'menunggu'));

        return redirect()->route('sap.observasi-keselamatan.show', [$ok, 'terkirim' => 1]);
    }

    public function show(Request $request, ObservasiKeselamatan $observasiKeselamatan)
    {
        abort_unless(
            $request->user()->can('safety.observasi.view')
                || $request->user()->id === $observasiKeselamatan->user_id
                || $request->user()->id === $observasiKeselamatan->penanggung_jawab_id
                || $request->user()->id === $observasiKeselamatan->atasan_id,
            403
        );

        $observasiKeselamatan->load('user:id,name,nik,jabatan,site', 'penanggungJawab:id,name,nik,jabatan,site', 'pekerja:id,name,nik,jabatan,site', 'atasan:id,name,nik,jabatan,site');

        return Inertia::render('sap/observasi-keselamatan/show', [
            'record' => $observasiKeselamatan,
            'is_pj' => $request->user()->id === $observasiKeselamatan->penanggung_jawab_id,
            'is_atasan' => $request->user()->id === $observasiKeselamatan->atasan_id,
            'terkirim' => $request->boolean('terkirim') && $request->user()->id === $observasiKeselamatan->user_id,
        ]);
    }

    public function konfirmasi(Request $request, ObservasiKeselamatan $observasiKeselamatan)
    {
        abort_unless(
            $request->user()->id === $observasiKeselamatan->penanggung_jawab_id,
            403
        );

        if ($observasiKeselamatan->status !== 'menunggu_konfirmasi') {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Form ini sudah diproses.']);

            return redirect()->route('sap.observasi-keselamatan.show', $observasiKeselamatan);
        }

        $observasiKeselamatan->load('user:id,name,nik,jabatan,site', 'penanggungJawab:id,name,jabatan');

        return Inertia::render('sap/observasi-keselamatan/konfirmasi', [
            'record' => $observasiKeselamatan,
        ]);
    }

    public function storeKonfirmasi(Request $request, ObservasiKeselamatan $observasiKeselamatan)
    {
        abort_unless(
            $request->user()->id === $observasiKeselamatan->penanggung_jawab_id,
            403
        );

        abort_if($observasiKeselamatan->status !== 'menunggu_konfirmasi', 403, 'Form ini sudah diproses.');

        $validated = $request->validate([
            'pj_signature' => ['required', new Signature],
        ]);

        $observasiKeselamatan->update([
            'pj_signature' => $validated['pj_signature'],
            'status' => 'dikonfirmasi',
            'pj_dikonfirmasi_at' => now(),
        ]);

        // Mark notification as read
        $request->user()->unreadNotifications()
            ->whereJsonContains('data->url', "/sap/observasi-keselamatan/{$observasiKeselamatan->id}/konfirmasi")
            ->update(['read_at' => now()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Konfirmasi berhasil disimpan.']);

        return redirect()->route('sap.observasi-keselamatan.index');
    }

    public function tolakKonfirmasi(Request $request, ObservasiKeselamatan $observasiKeselamatan)
    {
        abort_unless(
            $request->user()->id === $observasiKeselamatan->penanggung_jawab_id,
            403
        );

        abort_if($observasiKeselamatan->status !== 'menunggu_konfirmasi', 403, 'Form ini sudah diproses.');

        $validated = $request->validate([
            'alasan' => ['required', 'string', 'max:1000'],
        ]);

        $observasiKeselamatan->update([
            'status' => 'ditolak',
            'pj_tolak_alasan' => $validated['alasan'],
            'pj_ditolak_at' => now(),
        ]);

        // Mark notification as read
        $request->user()->unreadNotifications()
            ->whereJsonContains('data->url', "/sap/observasi-keselamatan/{$observasiKeselamatan->id}/konfirmasi")
            ->update(['read_at' => now()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Penolakan berhasil disimpan.']);

        return redirect()->route('sap.observasi-keselamatan.index');
    }

    public function approvalAtasan(Request $request, ObservasiKeselamatan $observasiKeselamatan)
    {
        abort_unless($request->user()->id === $observasiKeselamatan->atasan_id, 403);

        if ($observasiKeselamatan->atasan_status !== 'menunggu') {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Form ini sudah diproses.']);

            return redirect()->route('sap.observasi-keselamatan.show', $observasiKeselamatan);
        }

        $observasiKeselamatan->load('user:id,name,nik,jabatan,site', 'penanggungJawab:id,name,jabatan', 'pekerja:id,name,nik,jabatan', 'atasan:id,name,jabatan');

        return Inertia::render('sap/observasi-keselamatan/approval-atasan', [
            'record' => $observasiKeselamatan,
        ]);
    }

    public function storeApprovalAtasan(Request $request, ObservasiKeselamatan $observasiKeselamatan)
    {
        $this->ensurePendingForAtasan($request, $observasiKeselamatan);

        $validated = $request->validate([
            'atasan_signature' => ['required', new Signature],
        ]);

        $observasiKeselamatan->update([
            'atasan_signature' => $validated['atasan_signature'],
            'atasan_status' => 'disetujui',
            'atasan_disetujui_at' => now(),
        ]);

        $this->markAtasanNotificationRead($request, $observasiKeselamatan);
        $observasiKeselamatan->load('user', 'pekerja', 'atasan');
        $observasiKeselamatan->user->notify(new ObservasiKeselamatanApprovalAtasan($observasiKeselamatan, 'disetujui'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Approval berhasil disimpan.']);

        return redirect()->route('sap.observasi-keselamatan.index');
    }

    public function tolakAtasan(Request $request, ObservasiKeselamatan $observasiKeselamatan)
    {
        $this->ensurePendingForAtasan($request, $observasiKeselamatan);

        $validated = $request->validate([
            'alasan' => ['required', 'string', 'max:1000'],
        ]);

        $observasiKeselamatan->update([
            'atasan_status' => 'ditolak',
            'atasan_tolak_alasan' => $validated['alasan'],
            'atasan_ditolak_at' => now(),
        ]);

        $this->markAtasanNotificationRead($request, $observasiKeselamatan);
        $observasiKeselamatan->load('user', 'pekerja', 'atasan');
        $observasiKeselamatan->user->notify(new ObservasiKeselamatanApprovalAtasan($observasiKeselamatan, 'ditolak'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Penolakan berhasil disimpan.']);

        return redirect()->route('sap.observasi-keselamatan.index');
    }

    private function ensurePendingForAtasan(Request $request, ObservasiKeselamatan $record): void
    {
        abort_unless($request->user()->id === $record->atasan_id, 403);
        abort_if($record->atasan_status !== 'menunggu', 403, 'Form ini sudah diproses.');
    }

    private function markAtasanNotificationRead(Request $request, ObservasiKeselamatan $record): void
    {
        $request->user()->unreadNotifications()
            ->whereJsonContains('data->url', "/sap/observasi-keselamatan/{$record->id}/approval-atasan")
            ->update(['read_at' => now()]);
    }

    public function exportPdf(Request $request, ObservasiKeselamatan $observasiKeselamatan)
    {
        abort_unless(
            $request->user()->can('safety.observasi.view')
                || $request->user()->id === $observasiKeselamatan->user_id
                || $request->user()->id === $observasiKeselamatan->penanggung_jawab_id
                || $request->user()->id === $observasiKeselamatan->atasan_id,
            403
        );

        $observasiKeselamatan->load('user:id,name,nik,jabatan,site', 'penanggungJawab:id,name,nik,jabatan,site', 'pekerja:id,name,nik,jabatan,site', 'atasan:id,name,nik,jabatan,site');

        $pdf = Pdf::loadView('pdf.observasi-keselamatan', [
            'record' => $observasiKeselamatan,
        ])->setPaper('a4', 'portrait');

        return $pdf->stream('observasi-keselamatan-'.$observasiKeselamatan->id.'.pdf');
    }
}
