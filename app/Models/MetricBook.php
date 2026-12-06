<?php

namespace App\Models;

use Database\Factories\MetricBookFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['parish_id', 'year'])]
class MetricBook extends Model
{
    /** @use HasFactory<MetricBookFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['year' => 'integer'];
    }

    /** @return BelongsTo<Parish, $this> */
    public function parish(): BelongsTo
    {
        return $this->belongsTo(Parish::class);
    }

    /** @return HasMany<ArchiveRecord, $this> */
    public function records(): HasMany
    {
        return $this->hasMany(ArchiveRecord::class);
    }
}
