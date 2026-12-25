<?php

namespace App\Actions;

use App\Models\ArchiveRecord;
use App\Models\RevisionMaterial;
use App\Models\Settlement;
use App\Repositories\DatabaseTransaction;
use App\Repositories\RevisionMaterialRepository;
use App\Repositories\SettlementRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Throwable;

class ManageRevisionMaterial
{
    public function __construct(
        private RevisionMaterialRepository $materials,
        private SettlementRepository $settlements,
        private DatabaseTransaction $transaction,
    ) {}

    public function settlement(int $settlementId): Settlement
    {
        return $this->settlements->withParish($settlementId);
    }

    /** @return array{materials: LengthAwarePaginator<int, RevisionMaterial>, households: LengthAwarePaginator<int, ArchiveRecord>|null} */
    public function inSettlement(int $settlementId, string $search, string $householdSearch): array
    {
        return [
            'materials' => $this->materials->inSettlement($settlementId, $search),
            'households' => $householdSearch === '' ? null : $this->materials->searchSettlementRecords($settlementId, $householdSearch),
        ];
    }

    public function show(int $materialId): RevisionMaterial
    {
        return $this->materials->details($materialId);
    }

    /** @return LengthAwarePaginator<int, ArchiveRecord> */
    public function households(int $materialId, string $search): LengthAwarePaginator
    {
        return $this->materials->records($materialId, $search);
    }

    /** @return Collection<int, RevisionMaterial> */
    public function options(): Collection
    {
        return $this->materials->options();
    }

    /** @param array{year?: int|string|null} $data */
    public function create(int $settlementId, ?int $requestedSettlementId, array $data): RevisionMaterial
    {
        abort_unless($requestedSettlementId === null || $requestedSettlementId === $settlementId, 404);

        try {
            return $this->transaction->run(fn () => $this->materials->create([...$data, 'settlement_id' => $settlementId]));
        } catch (Throwable $exception) {
            $this->handleFailure($exception, isset($data['year']));
        }
    }

    /** @param array{year?: int|string|null} $data */
    public function update(int $materialId, ?int $requestedSettlementId, array $data): void
    {
        try {
            $this->transaction->run(function () use ($materialId, $requestedSettlementId, $data): void {
                $material = $this->materials->find($materialId, lock: true);
                if ($requestedSettlementId !== null && $requestedSettlementId !== $material->settlement_id) {
                    throw ValidationException::withMessages(['settlement_id' => 'Рэвізская казка застаецца ў выбраным населеным пункце. Перанясіце двор у іншую казку, калі патрэбна іншае групаванне.']);
                }
                $material->fill($data);
                $this->materials->save($material);
            });
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->handleFailure($exception, isset($data['year']));
        }
    }

    public function delete(int $materialId): int
    {
        $material = $this->materials->find($materialId);
        if ($this->materials->hasRecords($material)) {
            throw ValidationException::withMessages(['general' => 'У рэвізскай казцы ёсць двары. Яе нельга выдаліць.']);
        }
        try {
            $this->materials->delete($materialId);
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503') {
                throw $exception;
            }
            throw ValidationException::withMessages(['general' => 'У казцы ўжо ёсць двары. Выдаленне адхілена.']);
        }

        return $material->settlement_id;
    }

    private function handleFailure(Throwable $exception, bool $hasYear): never
    {
        if ($exception instanceof QueryException && $exception->getCode() === '23505') {
            throw ValidationException::withMessages(['year' => $hasYear
                ? 'Рэвізская казка гэтага населенага пункта за гэты год ужо існуе.'
                : 'Рэвізская казка гэтага населенага пункта без пазначанага года ўжо існуе.']);
        }
        report($exception);
        throw ValidationException::withMessages(['general' => 'Не ўдалося захаваць рэвізскую казку. Увод застаўся ў форме; паспрабуйце зноў.']);
    }
}
