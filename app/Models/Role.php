<?php

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Peran admin: kumpulan izin fitur yang disusun admin System.
 *
 * @property string|null $description
 * @property bool $is_locked Peran bawaan yang tidak boleh dihapus/dikurangi.
 */
class Role extends SpatieRole
{
    protected function casts(): array
    {
        return [
            'is_locked' => 'boolean',
        ];
    }
}
