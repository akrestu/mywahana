<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Support\AdminAccessGuard;
use App\Support\AdminFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Peran admin: admin System menyusun kumpulan izin fitur dari katalog
 * (config/admin-features.php) dan memberikannya ke admin lewat halaman Pengguna.
 */
class RoleController extends Controller
{
    public function index()
    {
        $roles = Role::withCount('users')
            ->with('permissions:id,name')
            ->orderByDesc('is_locked')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description,
                'is_locked' => $role->is_locked,
                'users_count' => $role->users_count,
                'permissions' => $role->is_locked
                    ? AdminFeatures::permissionNames()
                    : $role->permissions->pluck('name')->values(),
            ]);

        $domains = config('admin-features.domains', []);
        $catalog = collect(AdminFeatures::all())
            ->map(fn (array $feature, string $key) => [
                'key' => $key,
                'label' => $feature['label'],
                'domain' => $feature['domain'],
                'actions' => $feature['actions'],
            ])
            ->groupBy('domain')
            ->map(fn ($features, $domain) => [
                'key' => $domain,
                'label' => $domains[$domain] ?? Str::ucfirst($domain),
                'features' => $features->values(),
            ])
            ->values();

        return Inertia::render('admin/roles', [
            'roles' => $roles,
            'catalog' => $catalog,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        AdminAccessGuard::ensureCanGrant($request->user(), $data['permissions'], false, 'permissions');

        $role = Role::create([
            'name' => $data['name'],
            'guard_name' => 'web',
            'description' => $data['description'] ?? null,
        ]);
        $role->syncPermissions($data['permissions']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Peran berhasil dibuat.']);

        return redirect()->route('admin.roles.index');
    }

    public function update(Request $request, Role $role)
    {
        abort_if($role->is_locked, 403, 'Peran bawaan ini tidak dapat diubah.');

        $data = $this->validated($request, $role);

        AdminAccessGuard::ensureCanGrant($request->user(), $data['permissions'], false, 'permissions');
        AdminAccessGuard::ensureSystemAccessRemains(
            $request->user(),
            fn (User $u) => $u->roles->contains(fn (Role $r) => $r->is($role)
                ? AdminAccessGuard::roleGrants($r, $data['permissions'])
                : AdminAccessGuard::roleGrants($r)),
            'permissions',
        );

        $role->update(['name' => $data['name'], 'description' => $data['description'] ?? null]);
        $role->syncPermissions($data['permissions']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Peran berhasil diperbarui.']);

        return redirect()->route('admin.roles.index');
    }

    public function destroy(Role $role)
    {
        abort_if($role->is_locked, 403, 'Peran bawaan ini tidak dapat dihapus.');

        if ($role->users()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Peran masih dipakai admin. Pindahkan admin tersebut ke peran lain terlebih dahulu.']);

            return back();
        }

        $role->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Peran berhasil dihapus.']);

        return redirect()->route('admin.roles.index');
    }

    /**
     * Validasi nama, deskripsi, dan izin. Izin "manage" otomatis menyertakan
     * "view" fitur yang sama.
     *
     * @return array{name: string, description: string|null, permissions: array<int, string>}
     */
    private function validated(Request $request, ?Role $role = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(AdminFeatures::permissionNames())],
        ]);

        $permissions = collect($data['permissions'])
            ->flatMap(fn (string $p) => Str::endsWith($p, '.manage') ? [$p, Str::replaceLast('.manage', '.view', $p)] : [$p])
            ->unique()
            ->values()
            ->all();

        return [...$data, 'permissions' => $permissions];
    }
}
