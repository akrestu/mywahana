<?php

namespace App\Http\Controllers\Admin;

use App\Exports\UsersExport;
use App\Exports\UsersImportTemplate;
use App\Http\Controllers\Controller;
use App\Imports\UsersImport;
use App\Models\AreaPic;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\AdminAccessGuard;
use App\Support\AdminFeatures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Manajemen pengguna oleh admin. Admin yang terikat site hanya boleh
 * mengelola user di site-nya sendiri.
 */
class UserController extends Controller
{
    public function updateUserLevel(Request $request, User $user)
    {
        $this->ensureManagesUser($request, $user);

        $request->validate([
            'participation_level' => ['required', 'in:nonstaff,staff,srstaff'],
        ]);

        $user->update(['participation_level' => $request->participation_level]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Level partisipasi karyawan berhasil diperbarui.']);

        return back();
    }

    public function users(Request $request)
    {
        $query = $this->visibleUsers($request)->latest();
        $adminSite = $request->user()->site;
        $site = $this->adminSite($request);

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('nik', 'like', "%{$request->search}%");
            });
        }
        if ($site) {
            $query->assignedToSite($site);
        }
        // Tab counts follow site and search, but not the level/admin tab itself.
        $countBase = (clone $query)->reorder();
        $levelCounts = [
            'all' => (clone $countBase)->count(),
            'nonstaff' => (clone $countBase)->where(fn ($q) => $q->where('participation_level', 'nonstaff')->orWhereNull('participation_level'))->count(),
            'staff' => (clone $countBase)->where('participation_level', 'staff')->count(),
            'srstaff' => (clone $countBase)->where('participation_level', 'srstaff')->count(),
            'admin' => (clone $countBase)->where('is_admin', true)->count(),
        ];

        if ($request->filled('is_admin')) {
            $query->where('is_admin', $request->is_admin === '1');
        }
        if ($request->filled('participation_level')) {
            $query->where('participation_level', $request->participation_level);
        }

        $users = $query->with(['sites:id,value', 'roles:id,name', 'areaPics:id,user_id,site,area'])->paginate(20)->withQueryString();
        // Last activity comes from the database session store (one query per page).
        $lastActive = DB::table('sessions')
            ->whereIn('user_id', $users->pluck('id'))
            ->groupBy('user_id')
            ->pluck(DB::raw('MAX(last_activity)'), 'user_id');
        $users->through(fn (User $u) => [
            ...$u->only('id', 'name', 'nik', 'email', 'jabatan', 'departemen', 'site', 'is_admin', 'participation_level', 'two_factor_confirmed_at'),
            'roles' => $u->roles->pluck('name')->values(),
            'role_ids' => $u->roles->pluck('id')->values(),
            'site_ids' => $u->sites->pluck('value')->all(),
            'pic_areas' => $u->areaPics->map(fn (AreaPic $p) => "{$p->site}:{$p->area}")->values()->all(),
            'last_active_at' => isset($lastActive[$u->id])
                ? Carbon::createFromTimestamp($lastActive[$u->id])->toIso8601String()
                : null,
        ]);

        return Inertia::render('admin/users', [
            'users' => $users,
            'filters' => $request->only('search', 'site', 'is_admin', 'participation_level'),
            'sites' => $adminSite
                ? Site::where('value', $adminSite)->get(['value', 'label'])
                : Site::orderBy('label')->get(['value', 'label']),
            'admin_site' => $adminSite,
            'role_options' => Role::query()
                ->when(! $request->user()->isSuperAdmin(), fn ($q) => $q->where('name', '!=', config('admin-features.super_admin_role')))
                ->orderByDesc('is_locked')->orderBy('name')->get(['id', 'name', 'description', 'is_locked']),
            'level_counts' => $levelCounts,
            'pic_area_options' => AreaPic::AREAS,
        ]);
    }

    public function storeUser(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nik' => ['required', 'string', 'max:50', 'unique:users,nik'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'jabatan' => ['nullable', 'string', 'max:255'],
            'departemen' => ['nullable', 'in:Production,Maintenance,Supply Chain,Engineering,HSE,HRGA,Management'],
            'site' => ['nullable', 'string', Rule::exists('sites', 'value')],
            'site_ids' => ['nullable', 'array'],
            'site_ids.*' => ['string', Rule::exists('sites', 'value')],
            'is_admin' => ['boolean'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['integer', Rule::exists('roles', 'id')],
            'participation_level' => ['required', 'in:nonstaff,staff,srstaff'],
            'pic_areas' => ['nullable', 'array'],
            'pic_areas.*' => ['string', 'regex:/^[^:]+:(kantor|tambang|workshop|mess)$/'],
        ]);

        $adminSite = $request->user()->site;
        $isAdmin = $adminSite ? false : $request->boolean('is_admin');
        $roles = $isAdmin ? $this->roleInput($request) : collect();
        $this->ensureCanAssign($request, $roles);

        $user = User::create([
            'name' => $request->name,
            'nik' => $request->nik,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'jabatan' => $request->jabatan,
            'departemen' => $request->departemen,
            // Admin site hanya boleh membuat user non-admin di site-nya sendiri.
            'site' => $adminSite ?: $request->site,
            'is_admin' => $isAdmin,
            'participation_level' => $request->participation_level,
        ]);

        $this->syncUserSites($user, $adminSite ? [] : $request->input('site_ids', []));
        $user->syncRoles($roles);
        $this->syncPicAreas($request, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengguna berhasil ditambahkan.']);

        return redirect()->route('admin.users');
    }

    public function updateUser(Request $request, User $user)
    {
        $this->ensureManagesUser($request, $user);

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nik' => ['required', 'string', 'max:50', 'unique:users,nik,'.$user->id],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'jabatan' => ['nullable', 'string', 'max:255'],
            'departemen' => ['nullable', 'in:Production,Maintenance,Supply Chain,Engineering,HSE,HRGA,Management'],
            'site' => ['nullable', 'string', Rule::exists('sites', 'value')],
            'site_ids' => ['nullable', 'array'],
            'site_ids.*' => ['string', Rule::exists('sites', 'value')],
            'is_admin' => ['boolean'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['integer', Rule::exists('roles', 'id')],
            'participation_level' => ['required', 'in:nonstaff,staff,srstaff'],
            'pic_areas' => ['nullable', 'array'],
            'pic_areas.*' => ['string', 'regex:/^[^:]+:(kantor|tambang|workshop|mess)$/'],
        ]);

        $data = [
            'name' => $request->name,
            'nik' => $request->nik,
            'email' => $request->email,
            'jabatan' => $request->jabatan,
            'departemen' => $request->departemen,
            'site' => $request->site,
            'is_admin' => $request->boolean('is_admin'),
            'participation_level' => $request->participation_level,
        ];

        $adminSite = $request->user()->site;
        if ($adminSite) {
            // Admin site tidak boleh memindahkan user keluar site-nya, mengosongkan
            // site (menjadi admin global), atau mengubah status admin.
            $data['site'] = $adminSite;
            $data['is_admin'] = $user->is_admin;
        }

        // Admin site tidak mengubah peran; selain itu peran mengikuti form.
        $roles = $adminSite ? $user->roles : ($data['is_admin'] ? $this->roleInput($request) : collect());
        if (! $adminSite) {
            $this->ensureCanAssign($request, $roles, $user);
        }

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        AdminAccessGuard::ensureSystemAccessRemains(
            $request->user(),
            fn (User $u) => $u->is($user)
                ? $data['is_admin'] && blank($data['site']) && $roles->contains(fn (Role $r) => AdminAccessGuard::roleGrants($r))
                : $u->roles->contains(fn (Role $r) => AdminAccessGuard::roleGrants($r)),
            'role_ids',
        );

        $siteIds = $adminSite
            ? $user->sites()->pluck('sites.value')->all()
            : $request->input('site_ids', []);

        $user->update($data);
        $this->syncUserSites($user, $siteIds);
        $this->syncPicAreas($request, $user->fresh());

        if (! $adminSite) {
            $user->syncRoles($roles);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data pengguna berhasil diperbarui.']);

        // Edits come from the side panel on the user list; stay on the filtered page.
        return back();
    }

    public function destroyUser(Request $request, User $user)
    {
        $this->ensureManagesUser($request, $user);
        abort_if($user->id === auth()->id(), 403, 'Tidak dapat menghapus akun sendiri.');
        AdminAccessGuard::ensureSystemAccessRemains(
            $request->user(),
            fn (User $u) => ! $u->is($user) && $u->roles->contains(fn (Role $r) => AdminAccessGuard::roleGrants($r)),
            'role_ids',
        );

        $user->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengguna berhasil dihapus.']);

        return back();
    }

    /**
     * PIC area hanya untuk staff/sr.staff (halaman approval ada di grup SAP)
     * dan hanya di site yang ditugaskan ke user. Admin site hanya mengubah
     * PIC area di site-nya sendiri.
     */
    private function syncPicAreas(Request $request, User $user): void
    {
        $adminSite = $request->user()->site;
        $userSites = $user->assignedSiteValues();
        $eligible = in_array($user->participation_level, ['staff', 'srstaff'], true);

        $wanted = collect($eligible ? $request->input('pic_areas', []) : [])
            ->map(fn (string $v) => explode(':', $v, 2))
            ->filter(fn (array $pair) => in_array($pair[0], $userSites, true)
                && array_key_exists($pair[1], AreaPic::AREAS)
                && (! $adminSite || $pair[0] === $adminSite))
            ->unique(fn (array $pair) => implode(':', $pair));

        $user->areaPics()
            ->when($adminSite, fn ($q) => $q->where('site', $adminSite))
            ->get()
            ->reject(fn (AreaPic $p) => $wanted->contains([$p->site, $p->area]))
            ->each->delete();

        $wanted->each(fn (array $pair) => $user->areaPics()->firstOrCreate(['site' => $pair[0], 'area' => $pair[1]]));
    }

    private function syncUserSites(User $user, array $siteIds): void
    {
        $validatedSiteIds = Site::whereIn('value', $siteIds)->pluck('id')->all();

        if ($user->site) {
            $primarySiteId = Site::where('value', $user->site)->value('id');
            if ($primarySiteId) {
                $validatedSiteIds[] = $primarySiteId;
            }
        }

        $user->sites()->sync(array_unique($validatedSiteIds));
    }

    public function exportUsers(Request $request)
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);

        $query = $this->visibleUsers($request)->latest();

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('nik', 'like', "%{$request->search}%");
            });
        }
        if ($site = $this->adminSite($request)) {
            $query->assignedToSite($site);
        }
        if ($request->filled('is_admin')) {
            $query->where('is_admin', $request->is_admin === '1');
        }
        if ($request->filled('participation_level')) {
            $query->where('participation_level', $request->participation_level);
        }

        $filename = 'users-'.now()->format('Y-m-d').'.xlsx';

        return Excel::download(new UsersExport($query), $filename);
    }

    public function importTemplate()
    {
        return Excel::download(new UsersImportTemplate, 'template-import-users.xlsx');
    }

    public function importUsers(Request $request)
    {
        // Import bisa mengubah status admin, site, dan password user mana pun,
        // jadi hanya admin global yang boleh memakainya.
        abort_if((bool) $request->user()->site, 403, 'Import pengguna hanya untuk admin pusat.');

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:2048'],
        ]);

        $import = new UsersImport;
        Excel::import($import, $request->file('file'));

        $msg = "Import selesai. {$import->imported} pengguna diproses";
        if ($import->skipped > 0) {
            $msg .= ", {$import->skipped} dilewati (tidak ada perubahan)";
        }
        $msg .= '.';
        Inertia::flash('toast', ['type' => 'success', 'message' => $msg]);

        return back();
    }

    /**
     * Admin site hanya boleh mengelola user di site-nya dan tidak boleh
     * menyentuh admin global.
     */
    private function ensureManagesUser(Request $request, User $user): void
    {
        // Akun Super Admin tidak terlihat dan tidak bisa diubah/dihapus oleh admin lain.
        abort_if(! $request->user()->isSuperAdmin() && $user->holdsSuperAdminRole(), 404);

        $adminSite = $request->user()->site;

        if (! $adminSite) {
            return;
        }

        abort_if($user->is_admin && ! $user->site, 403);
        abort_unless(User::whereKey($user->id)->assignedToSite($adminSite)->exists(), 403);
    }

    private function visibleUsers(Request $request): Builder
    {
        return User::query()->when(! $request->user()->isSuperAdmin(), fn ($q) => $q->withoutSuperAdmins());
    }

    private function adminSite(Request $request): ?string
    {
        $adminSite = $request->user()->site;

        return $adminSite ?: ($request->filled('site') ? $request->site : null);
    }

    /**
     * Peran yang dipilih di form pengguna.
     *
     * @return Collection<int, Role>
     */
    private function roleInput(Request $request): Collection
    {
        return Role::whereIn('id', (array) $request->input('role_ids', []))->with('permissions')->get();
    }

    /**
     * Admin bukan Super Admin hanya boleh memberi peran yang seluruh izinnya ia
     * pegang sendiri. Peran yang sudah dipegang user tidak dihitung ulang.
     *
     * @param  Collection<int, Role>  $roles
     */
    private function ensureCanAssign(Request $request, Collection $roles, ?User $user = null): void
    {
        $existing = $user?->roles->pluck('id')->all() ?? [];
        $added = $roles->reject(fn (Role $r) => in_array($r->id, $existing, true));

        AdminAccessGuard::ensureCanGrant(
            $request->user(),
            $added->flatMap(fn (Role $r) => $r->permissions->pluck('name'))->unique()->values()->all(),
            $added->contains(fn (Role $r) => $r->name === AdminFeatures::superAdminRole()),
            'role_ids',
        );
    }
}
