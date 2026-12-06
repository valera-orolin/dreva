<?php

namespace App\Models;

use Database\Factories\ParishFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property list<array{confession: string, from_year?: int|null}>|null $confessions */
#[Fillable(['name_be', 'alternative_names', 'confessions', 'note'])]
class Parish extends Model
{
    /** @use HasFactory<ParishFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $withCount = ['books', 'settlements'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['alternative_names' => 'array', 'confessions' => 'array'];
    }

    /** @return HasMany<MetricBook, $this> */
    public function books(): HasMany
    {
        return $this->hasMany(MetricBook::class);
    }

    /** @return HasMany<Settlement, $this> */
    public function settlements(): HasMany
    {
        return $this->hasMany(Settlement::class);
    }
}
