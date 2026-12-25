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
        private SettlementRepository $settlements,
        private ParishRepository $parishes,
        private DatabaseTransaction $transaction,
    ) {}

    /** @return LengthAwarePaginator<int, Settlement> */
    public function inParish(int $parishId, string $search): LengthAwarePaginator
    {
        return $this->settlements->inParish($parishId, $search);
    }

    public function show(int $settlementId): Settlement
    {
        return $this->settlements->details($settlementId);
    }

    /** @return Collection<int, Parish> */
    public function parishes(): Collection
    {
        return $this->parishes->options();
    }

    /** @return iterable<string> */
    public function names(int $parishId): iterable
    {
        return $this->settlements->namesInParish($parishId);
    }

    /** @param array<string, mixed> $data */
    public function create(int $parishId, array $data): Settlement
    {
        abort_unless((int) $data['parish_id'] === $parishId, 404);

        return $this->settlements->create($data);
    }

    /** @param array<string, mixed> $data */
    public function update(int $settlementId, array $data, bool $confirmed): void
    {
        $this->transaction->run(function () use ($settlementId, $data, $confirmed): void {
            $settlement = $this->settlements->find($settlementId, lock: true);
            $settlement->fill($data);
            if ($settlement->isDirty('parish_id') && $this->settlements->hasMaterials($settlement) && ! $confirmed) {
                throw ValidationException::withMessages(['confirm_impact' => 'Пацвердзіце: змена парафіі змяняе даследчую прыналежнасць ўсіх рэвізскіх казак гэтага населенага пункта.']);
            }
            $this->settlements->save($settlement);
        });
    }

    public function delete(int $settlementId): int
    {
        $settlement = $this->settlements->find($settlementId);
        if ($this->settlements->hasMaterials($settlement)) {
            throw ValidationException::withMessages(['general' => 'Населены пункт выкарыстоўваецца рэвізскімі казкамі. Яго можна рэдагаваць, але нельга выдаліць.']);
        }
        try {
            $this->settlements->delete($settlementId);
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503') {
                throw $exception;
            }
            throw ValidationException::withMessages(['general' => 'Населены пункт ужо выкарыстоўваецца. Выдаленне адхілена.']);
        }

        return $settlement->parish_id;
    }
}
