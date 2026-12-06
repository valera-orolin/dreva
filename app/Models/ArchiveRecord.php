<?php

namespace App\Models;

use Database\Factories\ArchiveRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string|null $historical_number
 * @property array{transcription?: string, translation?: string} $texts
 * @property list<array{event: string, year: int|null, month: int|null, day: int|null}> $dates
 */
#[Fillable(['metric_book_id', 'revision_material_id', 'record_kind', 'household_number', 'historical_number', 'texts', 'dates', 'note', 'citation'])]
class ArchiveRecord extends Model
{
    /** @use HasFactory<ArchiveRecordFactory> */
    use HasFactory, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['texts' => 'array', 'dates' => 'array'];
    }

    /** @param Builder<ArchiveRecord> $query */
    #[Scope]
    protected function searchText(Builder $query, string $search): void
    {
        $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
        $query->where(function (Builder $query) use ($pattern): void {
            $query->whereLike('texts->transcription', $pattern)->orWhereLike('texts->translation', $pattern);
        });
    }

    /** @return BelongsTo<MetricBook, $this> */
    public function book(): BelongsTo
    {
        return $this->belongsTo(MetricBook::class, 'metric_book_id');
    }

    /** @return BelongsTo<RevisionMaterial, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(RevisionMaterial::class, 'revision_material_id');
    }
}
