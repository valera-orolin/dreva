<?php

namespace App\Repositories;

use App\Models\Parish;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ParishRepository
{
    public function find(int $id): Parish
    {
        return Parish::query()->findOrFail($id);
    }

    public function exists(int $id): bool
    {
        return Parish::query()->whereKey($id)->exists();
    }

    /** @return LengthAwarePaginator<int, Parish> */
    public function paginateParishes(string $search): LengthAwarePaginator
    {
        return Parish::query()->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
            $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $query->whereLike('name_be', $pattern)->orWhereLike('note', $pattern)
                ->orWhereRaw("EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(confessions, '[]'::jsonb)) AS entry WHERE entry->>'confession' ILIKE ?)", [$pattern])
                ->orWhereRaw("EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(alternative_names, '[]'::jsonb)) AS alternative WHERE alternative->>'name' ILIKE ?)", [$pattern]);
        }))->orderBy('name_be')->orderBy('id')->paginate(12)->withQueryString();
    }

    /** @return Collection<int, Parish> */
    public function options(): Collection
    {
        return Parish::query()->orderBy('name_be')->orderBy('id')->get();
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): Parish
    {
        return Parish::query()->create($data);
    }

    /** @param array<string, mixed> $data */
    public function update(Parish $parish, array $data): void
    {
        $parish->update($data);
    }

    public function isInUse(Parish $parish): bool
    {
        return $parish->books()->exists() || $parish->settlements()->exists();
    }

    public function delete(int $id): void
    {
        Parish::query()->whereKey($id)->delete();
    }
}
