<?php

namespace App\Repositories;

use App\Models\Settlement;
use Illuminate\Pagination\LengthAwarePaginator;

class SettlementRepository
{
    public function find(int $id, bool $lock = false): Settlement
    {
        return Settlement::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    public function exists(int $id): bool
    {
        return Settlement::query()->whereKey($id)->exists();
    }

    public function withParish(int $id): Settlement
    {
        return Settlement::query()->with('parish')->findOrFail($id);
    }

    public function findWithParishAndMaterialCount(int $id): Settlement
    {
        return Settlement::query()->with('parish')->withCount('materials')->findOrFail($id);
    }

    /** @return LengthAwarePaginator<int, Settlement> */
    public function paginateParishSettlements(int $parishId, string $search): LengthAwarePaginator
    {
        return Settlement::query()->where('parish_id', $parishId)
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                $query->whereLike('name_be', $pattern)->orWhereLike('settlement_type', $pattern)->orWhereLike('note', $pattern)
                    ->orWhereRaw("EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(alternative_names, '[]'::jsonb)) AS alternative WHERE alternative->>'name' ILIKE ?)", [$pattern]);
            }))
            ->withCount('materials')->orderByRaw('LOWER(name_be) COLLATE "be-x-icu"')->orderBy('id')->paginate(20)->withQueryString();
    }

    /** @return iterable<string> */
    public function iterateParishSettlementNames(int $parishId): iterable
    {
        $settlements = Settlement::query()->where('parish_id', $parishId)->select('name_be')
            ->orderByRaw('LOWER(name_be) COLLATE "be-x-icu"')->orderBy('id')->cursor();
        foreach ($settlements as $settlement) {
            yield $settlement->name_be;
        }
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): Settlement
    {
        return Settlement::query()->create($data);
    }

    public function save(Settlement $settlement): void
    {
        $settlement->save();
    }

    public function hasMaterials(Settlement $settlement): bool
    {
        return $settlement->materials()->exists();
    }

    public function delete(int $id): void
    {
        Settlement::query()->whereKey($id)->delete();
    }
}
