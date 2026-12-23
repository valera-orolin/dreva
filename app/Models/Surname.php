<?php

namespace App\Models;

use Database\Factories\SurnameFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name_be', 'name_ru', 'name_pl', 'alternative_names'])]
class Surname extends Model
{
    /** @use HasFactory<SurnameFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $hidden = ['normalized_be', 'normalized_ru', 'normalized_pl'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['alternative_names' => 'array'];
    }

    public static function spelling(?string $value): ?string
    {
        $value = preg_replace('/^[\s\x{00a0}\x{202f}]+|[\s\x{00a0}\x{202f}]+$/u', '', $value ?? '');

        return $value === '' ? null : $value;
    }

    /** @return BelongsToMany<Parish, $this> */
    public function parishes(): BelongsToMany
    {
        return $this->belongsToMany(Parish::class);
    }

    /** @param Builder<Surname> $query */
    public function scopeSearch(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }
        $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
        $query->where(function (Builder $query) use ($pattern): void {
            $query->whereLike('name_be', $pattern)->orWhereLike('name_ru', $pattern)->orWhereLike('name_pl', $pattern)
                ->orWhereRaw("EXISTS (SELECT 1 FROM jsonb_array_elements(alternative_names) AS alternative WHERE alternative->>'name' ILIKE ?)", [$pattern]);
        });
    }

    /** @param Builder<Surname> $query */
    public function scopeAlphabetical(Builder $query): void
    {
        $query->orderByRaw('COALESCE(name_be, name_ru, name_pl) COLLATE "be-x-icu"')->orderBy('surnames.id');
    }
}
