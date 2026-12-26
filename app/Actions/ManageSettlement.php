<?php

namespace App\Actions;

use App\Models\Parish;
use App\Models\Settlement;
use App\Repositories\DatabaseTransaction;
use App\Repositories\ParishRepository;
use App\Repositories\SettlementRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

class ManageSettlement
{
    public function __construct(
        private SettlementRepository $settlementRepository,
        private ParishRepository $parishRepository,
        private DatabaseTransaction $transaction,
    ) {}

    /** @return LengthAwarePaginator<int, Settlement> */
    public function searchSettlementsInParish(int $parishId, string $search): LengthAwarePaginator
    {
        return $this->settlementRepository->paginateParishSettlements($parishId, $search);
    }

    public function loadSettlementDetails(int $settlementId): Settlement
    {
        return $this->settlementRepository->findWithParishAndMaterialCount($settlementId);
    }

    /** @return Collection<int, Parish> */
    public function listParishOptions(): Collection
    {
        return $this->parishRepository->options();
    }

    /** @return iterable<string> */
    public function listSettlementNamesInParish(int $parishId): iterable
    {
        return $this->settlementRepository->iterateParishSettlementNames($parishId);
    }

    /** @param array<string, mixed> $data */
    public function create(int $parishId, array $data): Settlement
    {
        abort_unless((int) $data['parish_id'] === $parishId, 404);

        return $this->settlementRepository->create($data);
    }

    /** @param array<string, mixed> $data */
    public function update(int $settlementId, array $data, bool $confirmed): void
    {
        $this->transaction->run(function () use ($settlementId, $data, $confirmed): void {
            $settlement = $this->settlementRepository->find($settlementId, lock: true);
            $settlement->fill($data);
            if ($settlement->isDirty('parish_id') && $this->settlementRepository->hasMaterials($settlement) && ! $confirmed) {
                throw ValidationException::withMessages(['confirm_impact' => 'Пацвердзіце: змена парафіі змяняе даследчую прыналежнасць ўсіх рэвізскіх казак гэтага населенага пункта.']);
            }
            $this->settlementRepository->save($settlement);
        });
    }

    public function delete(int $settlementId): int
    {
        $settlement = $this->settlementRepository->find($settlementId);
        if ($this->settlementRepository->hasMaterials($settlement)) {
            throw ValidationException::withMessages(['general' => 'Населены пункт выкарыстоўваецца рэвізскімі казкамі. Яго можна рэдагаваць, але нельга выдаліць.']);
        }
        try {
            $this->settlementRepository->delete($settlementId);
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503') {
                throw $exception;
            }
            throw ValidationException::withMessages(['general' => 'Населены пункт ужо выкарыстоўваецца. Выдаленне адхілена.']);
        }

        return $settlement->parish_id;
    }
}
