<?php

namespace App\Models;

use Database\Factories\RevisionMaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['settlement_id', 'year'])]
class RevisionMaterial extends Model
{
    /** @use HasFactory<RevisionMaterialFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['year' => 'integer'];
    }

    /** @return BelongsTo<Settlement, $this> */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(Settlement::class);
    }

    /** @return HasMany<ArchiveRecord, $this> */
    public function records(): HasMany
    {
        return $this->hasMany(ArchiveRecord::class);
    }
}
