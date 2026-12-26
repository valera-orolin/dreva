<?php

namespace App\Repositories;

use App\Models\ArchiveRecord;
use App\Models\RevisionMaterial;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;

class RevisionMaterialRepository
{
    public function find(int $id, bool $lock = false): RevisionMaterial
    {
        return RevisionMaterial::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    public function exists(int $id): bool
    {
        return RevisionMaterial::query()->whereKey($id)->exists();
    }

    public function existsForSettlementAndYear(int $settlementId, ?int $year, ?int $exceptId): bool
    {
        return RevisionMaterial::query()->where('settlement_id', $settlementId)->where('year', $year)
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))->exists();
    }

    public function withSettlement(int $id): RevisionMaterial
    {
        return RevisionMaterial::query()->with('settlement.parish')->findOrFail($id);
    }

    public function findWithSettlementAndRecordCount(int $id): RevisionMaterial
    {
        return RevisionMaterial::query()->with('settlement.parish')->withCount('records')->findOrFail($id);
    }

    /** @return Collection<int, RevisionMaterial> */
    public function options(): Collection
    {
        return RevisionMaterial::query()->with('settlement.parish')
            ->orderByRaw('year IS NULL')->orderBy('year')->orderBy('id')->get();
    }

    /** @return LengthAwarePaginator<int, RevisionMaterial> */
    public function paginateSettlementMaterials(int $settlementId, string $search): LengthAwarePaginator
    {
        $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        return RevisionMaterial::query()->where('settlement_id', $settlementId)
            ->when($search !== '', fn ($query) => $query->whereRaw('CAST(year AS TEXT) LIKE ?', [$pattern]))
            ->withCount('records')->orderByRaw('year IS NULL')->orderBy('year')->orderBy('id')
            ->paginate(20)->withQueryString();
    }

    /** @return LengthAwarePaginator<int, ArchiveRecord> */
    public function paginateMaterialHouseholds(int $materialId, string $search): LengthAwarePaginator
    {
        return ArchiveRecord::query()->where('revision_material_id', $materialId)
            ->when($search !== '', fn ($query) => $query->searchText($search))
            ->orderBy('id')->paginate(20)->withQueryString();
    }

    /** @return LengthAwarePaginator<int, ArchiveRecord> */
    public function paginateSettlementHouseholds(int $settlementId, string $search): LengthAwarePaginator
    {
        return ArchiveRecord::query()
            ->whereHas('material', fn ($query) => $query->where('settlement_id', $settlementId))
            ->searchText($search)->with('material')->orderBy('revision_material_id')->orderBy('id')
            ->paginate(20, ['*'], 'households_page')->withQueryString();
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): RevisionMaterial
    {
        $material = new RevisionMaterial($data);
        $this->save($material);

        return $material;
    }

    public function save(RevisionMaterial $material): void
    {
        try {
            $material->save();
        } catch (QueryException $exception) {
            if (! in_array(PostgresConstraint::uniqueKey($exception), ['settlement_id, year', 'settlement_id'], true)) {
                throw $exception;
            }

            throw new DuplicateArchiveYear($exception);
        }
    }

    public function hasRecordsIncludingDeleted(RevisionMaterial $material): bool
    {
        return $material->records()->withTrashed()->exists();
    }

    public function delete(int $id): void
    {
        try {
            RevisionMaterial::query()->whereKey($id)->delete();
        } catch (QueryException $exception) {
            if (! PostgresConstraint::isReferenceViolation($exception)) {
                throw $exception;
            }

            throw new ArchiveSourceInUse($exception);
        }
    }
}
