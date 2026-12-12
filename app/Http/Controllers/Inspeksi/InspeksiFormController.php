<?php

namespace App\Http\Controllers\Inspeksi;

use App\Http\Controllers\Controller;
use App\Models\AreaPic;
use App\Models\Site;
use App\Models\User;
use App\Notifications\InspeksiApprovalPic;
use App\Rules\Signature;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Alur form inspeksi yang sama untuk kantor, tambang, workshop, dan mess:
 * isi checklist → approval PIC area (setujui, minta revisi, atau tolak)
 * → re-inspeksi bila ada re-inspektor → selesai, plus export PDF.
 * Subclass hanya menentukan model, field tambahan, dan notifikasinya.
 */
abstract class InspeksiFormController extends Controller
{
    /** @return class-string<Model> Model dengan static $scoreKeys. */
    abstract protected function model(): string;

    /** Slug jenis inspeksi, mis. 'kantor'. Dipakai untuk route, halaman, PDF, dan folder foto. */
    abstract protected function slug(): string;

    /** Notifikasi untuk re-inspektor dan peserta saat inspeksi dibuat. */
    abstract protected function notification(Model $record, string $role): Notification;

    /** Aturan validasi untuk field khusus jenis inspeksi (mis. departemen, lokasi). */
    abstract protected function extraRules(): array;

    /** Field profil pelapor yang ditampilkan di form. */
    protected function userFields(): array
    {
        return ['name', 'nik', 'jabatan', 'departemen', 'site'];
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $model = $this->model();

        $myRecords = $model::where('user_id', $user->id)
            ->orWhereHas('peserta', fn ($q) => $q->where('user_id', $user->id))
            ->with('reInspektor:id,name,jabatan', 'pic:id,name,jabatan')
            ->orderByDesc('tanggal')->orderByDesc('created_at')
            ->paginate(15, pageName: 'my_page');

        $pendingApproval = $model::where('pic_id', $user->id)
            ->where('status', 'menunggu_approval_pic')
            ->with('user:id,name,nik,jabatan,site')
            ->orderByDesc('tanggal')->orderByDesc('created_at')
            ->paginate(15, pageName: 'pic_page');

        $pendingReInspeksi = $model::where('re_inspektor_id', $user->id)
            ->where('status', 'menunggu_re_inspeksi')
            ->with('user:id,name,nik,jabatan,site')
            ->orderByDesc('tanggal')->orderByDesc('created_at')
            ->paginate(15, pageName: 'ri_page');

        // Form yang sudah diputuskan oleh user sebagai re-inspektor atau PIC.
        $selesaiAsRI = $model::where(fn ($q) => $q
            ->where(fn ($ri) => $ri->where('re_inspektor_id', $user->id)->whereIn('status', ['selesai', 'ditolak']))
            ->orWhere(fn ($pic) => $pic->where('pic_id', $user->id)->where('status', '!=', 'menunggu_approval_pic')))
            ->with('user:id,name,nik,jabatan,site')
            ->orderByDesc('tanggal')->orderByDesc('created_at')
            ->paginate(15, pageName: 'ri_done_page');

        return Inertia::render($this->page('index'), [
            'myRecords' => $myRecords,
            'pendingApproval' => $pendingApproval,
            'pendingReInspeksi' => $pendingReInspeksi,
            'selesaiAsRI' => $selesaiAsRI,
        ]);
    }

    public function create(Request $request)
    {
        return Inertia::render($this->page('create'), $this->formProps($request));
    }

    /**
     * Form revisi: hanya pembuat, dan hanya saat PIC meminta revisi.
     */
    public function edit(Request $request, int $record)
    {
        $record = $this->findRevisable($request, $record);
        $record->load('peserta:id', 'pic:id,name,jabatan');

        return Inertia::render($this->page('create'), [
            ...$this->formProps($request),
            'record' => [
                ...$record->toArray(),
                'peserta_ids' => $record->peserta->pluck('id')->all(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $model = $this->model();
        [$validated, $pesertaIds] = $this->validateForm($request);

        $record = $model::create(array_merge($validated, $this->score($validated), [
            'user_id' => $request->user()->id,
            'status' => 'menunggu_approval_pic',
        ]));

        $this->storeFotos($request, $record);

        if ($pesertaIds) {
            $record->peserta()->sync($pesertaIds);
        }

        $record->load('user', 'pic');

        $record->pic->notify(new InspeksiApprovalPic($record, $this->slug(), 'menunggu'));
        User::whereIn('id', $pesertaIds)->get()->each->notify($this->notification($record, 'peserta'));

        return redirect()->route($this->routeName('show'), [$record, 'terkirim' => 1]);
    }

    /**
     * Kirim ulang form hasil revisi ke PIC.
     */
    public function update(Request $request, int $record)
    {
        $record = $this->findRevisable($request, $record);
        [$validated, $pesertaIds] = $this->validateForm($request);

        $record->update(array_merge($validated, $this->score($validated), [
            'status' => 'menunggu_approval_pic',
            'ttd_pic' => null,
            'pic_approved_at' => null,
        ]));

        // Foto yang dihapus pada revisi ikut dibuang dari storage.
        $hapus = array_intersect_key($record->foto_items ?? [], array_flip($request->input('foto_hapus', [])));
        if ($hapus) {
            Storage::disk('public')->delete(array_values($hapus));
            $record->update(['foto_items' => array_diff_key($record->foto_items, $hapus)]);
        }
        $this->storeFotos($request, $record);

        $record->peserta()->sync($pesertaIds);
        $this->markNotificationsRead($request, $record, 'edit');

        $record->load('user', 'pic');
        $record->pic->notify(new InspeksiApprovalPic($record, $this->slug(), 'menunggu'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Revisi terkirim ke PIC area.']);

        return redirect()->route($this->routeName('show'), $record);
    }

    public function show(Request $request, int $record)
    {
        $record = $this->findViewable($request, $record);
        $record->load('user:id,name,nik,jabatan,site', 'reInspektor:id,name,nik,jabatan,site', 'pic:id,name,nik,jabatan,site', 'peserta:id,name,nik,jabatan,site');
        $user = $request->user();

        return Inertia::render($this->page('show'), [
            'record' => $record,
            'is_ri' => $user->id === $record->re_inspektor_id,
            'is_pic' => $user->id === $record->pic_id,
            'is_owner' => $user->id === $record->user_id,
            'terkirim' => $request->boolean('terkirim') && $user->id === $record->user_id,
        ]);
    }

    public function approval(Request $request, int $record)
    {
        $record = $this->model()::findOrFail($record);
        abort_unless($request->user()->id === $record->pic_id, 403);

        if ($record->status !== 'menunggu_approval_pic') {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Form ini sudah diproses.']);

            return redirect()->route($this->routeName('show'), $record);
        }

        $record->load('user:id,name,nik,jabatan,site', 'reInspektor:id,name,jabatan', 'pic:id,name,jabatan');

        return Inertia::render('sap/inspeksi/approval', [
            'kind' => $this->slug(),
            'record' => $record,
        ]);
    }

    /**
     * PIC menyetujui: lanjut ke re-inspeksi bila ada re-inspektor, selain itu selesai.
     */
    public function storeApproval(Request $request, int $record)
    {
        $record = $this->findPendingForPic($request, $record);
        $validated = $request->validate(['ttd_pic' => ['required', new Signature]]);

        $record->update([
            'ttd_pic' => $validated['ttd_pic'],
            'pic_approved_at' => now(),
            'status' => $record->re_inspektor_id ? 'menunggu_re_inspeksi' : 'selesai',
        ]);

        $this->markNotificationsRead($request, $record, 'approval');
        $record->load('user', 'pic', 'reInspektor');
        $record->user->notify(new InspeksiApprovalPic($record, $this->slug(), 'disetujui'));
        $record->reInspektor?->notify($this->notification($record, 're_inspektor'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Form inspeksi disetujui.']);

        return redirect()->route($this->routeName('index'));
    }

    /**
     * PIC meminta pembuat memperbaiki form.
     */
    public function revisi(Request $request, int $record)
    {
        $record = $this->findPendingForPic($request, $record);
        $validated = $request->validate(['alasan' => ['required', 'string', 'max:1000']]);

        $record->update([
            'status' => 'revisi',
            'revisi_catatan' => $validated['alasan'],
            'revisi_at' => now(),
        ]);

        $this->markNotificationsRead($request, $record, 'approval');
        $record->load('user', 'pic');
        $record->user->notify(new InspeksiApprovalPic($record, $this->slug(), 'revisi'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Form dikembalikan untuk revisi.']);

        return redirect()->route($this->routeName('index'));
    }

    /**
     * PIC menolak form secara langsung.
     */
    public function tolakPic(Request $request, int $record)
    {
        $record = $this->findPendingForPic($request, $record);
        $validated = $request->validate(['alasan' => ['required', 'string', 'max:1000']]);

        $record->update(['status' => 'ditolak', 'tolak_alasan' => $validated['alasan']]);

        $this->markNotificationsRead($request, $record, 'approval');
        $record->load('user', 'pic');
        $record->user->notify(new InspeksiApprovalPic($record, $this->slug(), 'ditolak'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Form telah ditolak.']);

        return redirect()->route($this->routeName('index'));
    }

    public function reInspeksi(Request $request, int $record)
    {
        $record = $this->model()::findOrFail($record);
        abort_unless($request->user()->id === $record->re_inspektor_id, 403);

        if ($record->status !== 'menunggu_re_inspeksi') {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Form ini sudah diproses.']);

            return redirect()->route($this->routeName('show'), $record);
        }

        $record->load('user:id,name,nik,jabatan,site', 'reInspektor:id,name,jabatan');

        return Inertia::render($this->page('re-inspeksi'), ['record' => $record]);
    }

    public function storeReInspeksi(Request $request, int $record)
    {
        $record = $this->findPendingForReInspektor($request, $record);
        $validated = $request->validate(['ttd_re_inspektor' => ['required', new Signature]]);

        $record->update([
            'ttd_re_inspektor' => $validated['ttd_re_inspektor'],
            'status' => 'selesai',
            're_inspeksi_at' => now(),
        ]);

        $this->markNotificationsRead($request, $record, 're-inspeksi');
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Re-inspeksi berhasil dikonfirmasi.']);

        return redirect()->route($this->routeName('index'));
    }

    public function tolak(Request $request, int $record)
    {
        $record = $this->findPendingForReInspektor($request, $record);
        $validated = $request->validate(['alasan' => ['required', 'string', 'max:1000']]);

        $record->update(['status' => 'ditolak', 'tolak_alasan' => $validated['alasan']]);

        $this->markNotificationsRead($request, $record, 're-inspeksi');
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Form telah ditolak.']);

        return redirect()->route($this->routeName('index'));
    }

    public function exportPdf(Request $request, int $record)
    {
        $record = $this->findViewable($request, $record);
        $record->load('user:id,name,nik,jabatan,site', 'reInspektor:id,name,nik,jabatan,site', 'pic:id,name,nik,jabatan,site', 'peserta:id,name,jabatan');

        return Pdf::loadView('pdf.inspeksi-'.$this->slug(), ['record' => $record])
            ->setPaper('a4', 'portrait')
            ->stream('inspeksi-'.$this->slug().'-'.$record->id.'.pdf');
    }

    /**
     * Data form create/edit: staff untuk re-inspektor/peserta dan PIC area per site.
     */
    private function formProps(Request $request): array
    {
        $user = $request->user()->load('sites:id,value');
        $siteValues = $user->assignedSiteValues();

        $staffUsers = User::whereIn('participation_level', ['staff', 'srstaff'])
            ->where('id', '!=', $user->id)
            ->with('sites:id,value')
            ->where(fn ($query) => $query->whereIn('site', $siteValues)
                ->orWhereHas('sites', fn ($sites) => $sites->whereIn('value', $siteValues)))
            ->orderBy('name')
            ->get(['id', 'name', 'nik', 'jabatan', 'site'])
            ->map(fn (User $staff) => [
                'id' => $staff->id, 'name' => $staff->name, 'nik' => $staff->nik,
                'jabatan' => $staff->jabatan, 'site' => $staff->site,
                'sites' => $staff->assignedSiteValues(),
            ]);

        // PIC per site untuk area ini; pembuat form tidak bisa menyetujui form sendiri.
        $picUsers = AreaPic::with('user:id,name,jabatan,participation_level')
            ->where('area', $this->slug())
            ->whereIn('site', $siteValues)
            ->where('user_id', '!=', $user->id)
            ->get()
            ->filter(fn (AreaPic $p) => in_array($p->user?->participation_level, ['staff', 'srstaff'], true))
            ->groupBy('user_id')
            ->map(fn ($rows) => [
                'id' => $rows->first()->user->id,
                'name' => $rows->first()->user->name,
                'jabatan' => $rows->first()->user->jabatan,
                'sites' => $rows->pluck('site')->values()->all(),
            ])
            ->sortBy('name')->values();

        return [
            'user' => $user->only($this->userFields()),
            'staffUsers' => $staffUsers,
            'picUsers' => $picUsers,
            // Site tempat pembuat sendiri adalah PIC area ini (tidak boleh menyetujui form sendiri).
            'ownPicSites' => AreaPic::where('area', $this->slug())->where('user_id', $user->id)->pluck('site')->all(),
            'sites' => Site::whereIn('value', $siteValues)->orderBy('label')->get(['value', 'label']),
        ];
    }

    /**
     * Validasi form create/revisi. PIC wajib dipilih dan harus PIC area ini di site form.
     *
     * @return array{0: array, 1: array<int>}
     */
    private function validateForm(Request $request): array
    {
        $model = $this->model();
        $scoreRule = ['nullable', 'integer', 'between:1,4'];

        $validated = $request->validate([
            'pic_id' => ['required', 'exists:users,id'],
            're_inspektor_id' => ['nullable', 'exists:users,id'],
            'peserta_ids' => ['nullable', 'array'],
            'peserta_ids.*' => ['exists:users,id'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'project_site' => ['required', 'string', 'max:255'],
            ...$this->extraRules(),
            ...array_fill_keys($model::$scoreKeys, $scoreRule),
            'tindakan_perbaikan' => ['nullable', 'array'],
            'tindakan_perbaikan.*.tindakan' => ['nullable', 'string', 'max:500'],
            'tindakan_perbaikan.*.pic' => ['nullable', 'string', 'max:255'],
            'tindakan_perbaikan.*.due_date' => ['nullable', 'string', 'max:50'],
            'tindakan_perbaikan.*.remark' => ['nullable', 'string', 'max:500'],
            'foto' => ['nullable', 'array'],
            'foto.*' => ['nullable', 'image', 'max:5120'],
            'foto_hapus' => ['nullable', 'array'],
            'foto_hapus.*' => ['string'],
            'ttd_inspektor' => ['nullable', new Signature],
        ], [
            'pic_id.required' => 'Pilih PIC area yang akan menyetujui form ini.',
        ]);

        // Site dan semua petugas yang ditunjuk harus berada di site pelapor.
        $actor = $request->user()->load('sites:id,value');
        $site = Site::whereIn('value', $actor->assignedSiteValues())
            ->where('label', $validated['project_site'])->first();
        abort_unless($site, 403);

        $assigneeIds = array_filter(array_merge(
            [$validated['re_inspektor_id'] ?? null], $validated['peserta_ids'] ?? []
        ));
        $eligibleAssignees = User::whereIn('id', $assigneeIds)
            ->whereIn('participation_level', ['staff', 'srstaff'])
            ->assignedToSite($site->value)->count();
        abort_unless($eligibleAssignees === count(array_unique($assigneeIds)), 403);

        $isPic = AreaPic::picsFor($site->value, $this->slug())
            ->whereKey($validated['pic_id'])
            ->whereKeyNot($actor->id)
            ->whereIn('participation_level', ['staff', 'srstaff'])
            ->exists();
        if (! $isPic) {
            throw ValidationException::withMessages([
                'pic_id' => AreaPic::picsFor($site->value, $this->slug())->whereKeyNot($actor->id)->exists()
                    ? 'PIC yang dipilih bukan PIC area ini di site tersebut.'
                    : 'Belum ada PIC area untuk site ini. Hubungi admin untuk menunjuk PIC area.',
            ]);
        }

        $pesertaIds = $validated['peserta_ids'] ?? [];
        unset($validated['peserta_ids'], $validated['foto'], $validated['foto_hapus']);

        return [$validated, $pesertaIds];
    }

    private function storeFotos(Request $request, Model $record): void
    {
        if (! $request->hasFile('foto')) {
            return;
        }

        $fotoItems = $record->foto_items ?? [];
        foreach ($request->file('foto') as $key => $file) {
            if (isset($fotoItems[$key])) {
                Storage::disk('public')->delete($fotoItems[$key]);
            }
            $fotoItems[$key] = $file->store("inspeksi/{$this->slug()}/{$record->id}", 'public');
        }
        $record->update(['foto_items' => $fotoItems]);
    }

    /**
     * Total poin, persentase, dan level risiko dari checklist yang terisi.
     */
    private function score(array $validated): array
    {
        $keys = $this->model()::$scoreKeys;
        $scores = collect($keys)->map(fn ($k) => $validated[$k] ?? null)->filter(fn ($v) => $v !== null);

        $totalPoin = $scores->sum();
        $maxPoin = count($keys) * 4;
        $persentase = $scores->count() > 0 ? round(($totalPoin / $maxPoin) * 100, 1) : 0;

        return [
            'total_poin' => $totalPoin,
            'max_poin' => $maxPoin,
            'persentase' => $persentase,
            'risk_level' => match (true) {
                $persentase >= 85 => 'L',
                $persentase >= 70 => 'M',
                $persentase >= 50 => 'H',
                default => 'VH',
            },
        ];
    }

    /**
     * Inspeksi hanya boleh dilihat admin, pembuat, re-inspektor, atau peserta.
     */
    private function findViewable(Request $request, int $id): Model
    {
        $record = $this->model()::findOrFail($id);
        $user = $request->user();

        abort_unless(
            $user->can('safety.inspeksi.view')
                || $user->id === $record->user_id
                || $user->id === $record->re_inspektor_id
                || $user->id === $record->pic_id
                || $record->peserta()->where('user_id', $user->id)->exists(),
            403
        );

        return $record;
    }

    private function findPendingForReInspektor(Request $request, int $id): Model
    {
        $record = $this->model()::findOrFail($id);

        abort_unless($request->user()->id === $record->re_inspektor_id, 403);
        abort_if($record->status !== 'menunggu_re_inspeksi', 403, 'Form ini sudah diproses.');

        return $record;
    }

    private function findPendingForPic(Request $request, int $id): Model
    {
        $record = $this->model()::findOrFail($id);

        abort_unless($request->user()->id === $record->pic_id, 403);
        abort_if($record->status !== 'menunggu_approval_pic', 403, 'Form ini sudah diproses.');

        return $record;
    }

    private function findRevisable(Request $request, int $id): Model
    {
        $record = $this->model()::findOrFail($id);

        abort_unless($request->user()->id === $record->user_id, 403);
        abort_if($record->status !== 'revisi', 403, 'Form ini tidak dalam status revisi.');

        return $record;
    }

    private function markNotificationsRead(Request $request, Model $record, string $action): void
    {
        $request->user()->unreadNotifications()
            ->whereJsonContains('data->url', "/sap/inspeksi-{$this->slug()}/{$record->id}/{$action}")
            ->update(['read_at' => now()]);
    }

    private function page(string $view): string
    {
        return "sap/inspeksi-{$this->slug()}/{$view}";
    }

    private function routeName(string $action): string
    {
        return "sap.inspeksi-{$this->slug()}.{$action}";
    }
}
