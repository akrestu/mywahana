<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Akses baca ke katalog fitur admin (config/admin-features.php).
 */
class AdminFeatures
{
    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return config('admin-features.features', []);
    }

    /**
     * Semua nama izin dari katalog, mis. "safety.laporan-bahaya.view".
     *
     * @return array<int, string>
     */
    public static function permissionNames(): array
    {
        $names = [];

        foreach (self::all() as $key => $feature) {
            foreach ($feature['actions'] as $action) {
                $names[] = "{$key}.{$action}";
            }
        }

        return $names;
    }

    /**
     * Izin untuk pola fitur: '*' (semua), 'safety.*' (satu domain) atau
     * daftar kunci fitur. Setiap fitur mendapat semua aksinya.
     *
     * @param  string|array<int, string>  $pattern
     * @return array<int, string>
     */
    public static function permissionsFor(string|array $pattern): array
    {
        $patterns = (array) $pattern;

        return array_values(array_filter(
            self::permissionNames(),
            fn (string $permission) => collect($patterns)->contains(
                fn (string $p) => Str::is($p, Str::beforeLast($permission, '.')) || Str::is($p, $permission)
            )
        ));
    }

    public static function superAdminRole(): string
    {
        return config('admin-features.super_admin_role');
    }

    /**
     * Menu admin untuk daftar izin tertentu: fitur yang boleh dilihat,
     * dikelompokkan per domain sesuai urutan katalog. Ringkasan tampil
     * tanpa label grup di paling atas.
     *
     * @param  array<int, string>  $permissions
     * @return array<int, array{label: string|null, items: array<int, array<string, mixed>>}>
     */
    public static function menuFor(array $permissions): array
    {
        $domains = config('admin-features.domains', []);
        $groups = [];

        foreach (self::all() as $key => $feature) {
            if (($feature['menu'] ?? true) === false || ! in_array("{$key}.view", $permissions, true)) {
                continue;
            }

            $group = $key === 'safety.overview' ? '_top' : $feature['domain'];
            $groups[$group][] = [
                'key' => $key,
                'title' => $feature['label'],
                'short' => $feature['short'] ?? $feature['label'],
                'href' => $feature['href'],
                'icon' => $feature['icon'],
                'match' => $feature['match'] ?? null,
            ];

            foreach ($feature['links'] ?? [] as $link) {
                $groups[$group][] = [
                    'key' => $key, 'title' => $link['label'], 'short' => $link['label'],
                    'href' => $link['href'], 'icon' => $link['icon'], 'match' => null,
                ];
            }
        }

        $menu = [];
        if (isset($groups['_top'])) {
            $menu[] = ['label' => null, 'items' => $groups['_top']];
        }
        foreach ($domains as $domain => $label) {
            if (isset($groups[$domain])) {
                $menu[] = ['label' => $label, 'items' => $groups[$domain]];
            }
        }
        // Domain baru yang belum terdaftar di 'domains' tetap tampil.
        foreach ($groups as $domain => $items) {
            if ($domain !== '_top' && ! isset($domains[$domain])) {
                $menu[] = ['label' => ucfirst($domain), 'items' => $items];
            }
        }

        return $menu;
    }
}
