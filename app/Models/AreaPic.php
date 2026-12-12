<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PIC area per site, penyetuju form inspeksi untuk area tersebut.
 */
class AreaPic extends Model
{
    /** Area inspeksi, sama dengan slug controller inspeksi. */
    public const AREAS = [
        'kantor' => 'Office',
        'tambang' => 'Tambang / Pit',
        'workshop' => 'Workshop',
        'mess' => 'Mess',
    ];

    protected $fillable = ['user_id', 'site', 'area'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** User yang menjadi PIC untuk area dan site tertentu. */
    public static function picsFor(string $site, string $area): Builder
    {
        return User::whereIn('id', static::where('site', $site)->where('area', $area)->select('user_id'));
    }
}
