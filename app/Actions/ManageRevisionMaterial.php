<?php

namespace App\Actions;

use App\Models\ArchiveRecord;
use App\Models\RevisionMaterial;
use App\Models\Settlement;
use App\Repositories\ArchiveSourceInUse;
use App\Repositories\DatabaseTransaction;
use App\Repositories\DuplicateArchiveYear;
use App\Repositories\RevisionMaterialRepository;
use App\Repositories\SettlementRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Throwable;

class ManageRevisionMaterial
{
    public function __construct(
        private RevisionMaterialRepository $revisionMaterialRepository,
        private SettlementRepository $settlementRepository,
        private DatabaseTransaction $transaction,
    ) {}

    public function loadSettlementWithParish(int $settlementId): Settlement
    {
        return $this->settlementRepository->withParish($settlementId);
    }

    /** @return array{materials: LengthAwarePaginator<int, RevisionMaterial>, households: LengthAwarePaginator<int, ArchiveRecord>|null} */
    public function searchMaterialsWithOptionalHouseholdResults(int $settlementId, string $search, string $householdSearch): array
    {
        return [
            'materials' => $this->revisionMaterialRepository->paginateSettlementMaterials($settlementId, $search),
            'households' => $householdSearch === '' ? null : $this->revisionMaterialRepository->paginateSettlementHouseholds($settlementId, $householdSearch),
        ];
    }

    public function loadMaterialDetails(int $materialId): RevisionMaterial
    {
        return $this->revisionMaterialRepository->findWithSettlementAndRecordCount($materialId);
    }

    /** @return LengthAwarePaginator<int, ArchiveRecord> */
    public function searchMaterialHouseholds(int $materialId, string $search): LengthAwarePaginator
    {
        return $this->revisionMaterialRepository->paginateMaterialHouseholds($materialId, $search);
    }

    /** @return Collection<int, RevisionMaterial> */
    public function listRevisionMaterialOptions(): Collection
    {
        return $this->revisionMaterialRepository->options();
    }

    /** @param array{year?: int|string|null} $data */
    public function create(int $settlementId, ?int $requestedSettlementId, array $data): RevisionMaterial
    {
        abort_unless($requestedSettlementId === null || $requestedSettlementId === $settlementId, 404);

        try {
            return $this->transaction->run(fn () => $this->revisionMaterialRepository->create([...$data, 'settlement_id' => $settlementId]));
        } catch (Throwable $exception) {
            $this->handleFailure($exception, isset($data['year']));
        }
    }

    /** @param array{year?: int|string|null} $data */
    public function update(int $materialId, ?int $requestedSettlementId, array $data): void
    {
        try {
            $this->transaction->run(function () use ($materialId, $requestedSettlementId, $data): void {
                $material = $this->revisionMaterialRepository->find($materialId, lock: true);
                if ($requestedSettlementId !== null && $requestedSettlementId !== $material->settlement_id) {
                    throw ValidationException::withMessages(['settlement_id' => 'Рэвізская казка застаецца ў выбраным населеным пункце. Перанясіце двор у іншую казку, калі патрэбна іншае групаванне.']);
                }
                $material->fill($data);
                $this->revisionMaterialRepository->save($material);
            });
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->handleFailure($exception, isset($data['year']));
        }
    }

    public function delete(int $materialId): int
    {
        $material = $this->revisionMaterialRepository->find($materialId);
        if ($this->revisionMaterialRepository->hasRecordsIncludingDeleted($material)) {
            throw ValidationException::withMessages(['general' => 'У рэвізскай казцы ёсць двары. Яе нельга выдаліць.']);
        }
        try {
            $this->revisionMaterialRepository->delete($materialId);
        } catch (ArchiveSourceInUse) {
            throw ValidationException::withMessages(['general' => 'У казцы ўжо ёсць двары. Выдаленне адхілена.']);
        }

        return $material->settlement_id;
    }

    private function handleFailure(Throwable $exception, bool $hasYear): never
    {
        if ($exception instanceof DuplicateArchiveYear) {
            throw ValidationException::withMessages(['year' => $hasYear
                ? 'Рэвізская казка гэтага населенага пункта за гэты год ужо існуе.'
                : 'Рэвізская казка гэтага населенага пункта без пазначанага года ўжо існуе.']);
        }
        report($exception);
        throw ValidationException::withMessages(['general' => 'Не ўдалося захаваць рэвізскую казку. Увод застаўся ў форме; паспрабуйце зноў.']);
    }
}
