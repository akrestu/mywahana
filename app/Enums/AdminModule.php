<?php

namespace App\Enums;

/**
 * Domain admin. Admin hanya melihat dan mengakses halaman admin milik modul
 * yang ia pegang. Tambah case baru di sini saat modul baru (mis. HR) dibangun.
 */
enum AdminModule: string
{
    case Safety = 'safety';
    case Hr = 'hr';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Safety => 'K3 / Safety',
            self::Hr => 'HR',
            self::System => 'Sistem (pengguna, site, target)',
        };
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $m) => ['value' => $m->value, 'label' => $m->label()], self::cases());
    }
}
