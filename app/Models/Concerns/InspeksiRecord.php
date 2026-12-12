<?php

namespace App\Models\Concerns;

use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Perilaku bersama keempat model inspeksi (kantor, tambang, workshop, mess).
 */
trait InspeksiRecord
{
    use DeletesStoredFiles;

    /**
     * Inspeksi menyimpan label site di kolom project_site.
     */
    public function scopeAtSite(Builder $query, string $site): Builder
    {
        return $query->whereIn('project_site', Site::where('value', $site)->select('label'));
    }

    /** PIC area yang dipilih pembuat form untuk approval. */
    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    public function storedFilePaths(): array
    {
        return array_values($this->foto_items ?? []);
    }
}
