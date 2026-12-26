<?php

namespace App\Actions;

use App\Repositories\DatabaseTransaction;
use App\Repositories\SurnameRepository;

class ManageSurnameMembership
{
    public function __construct(
        private SurnameRepository $surnameRepository,
        private DatabaseTransaction $transaction,
    ) {}

    public function attachSurnameToParish(int $parishId, int $surnameId): void
    {
        $this->transaction->run(function () use ($parishId, $surnameId): void {
            $this->surnameRepository->attachToParish($this->surnameRepository->find($surnameId, lock: true), $parishId);
        });
    }

    public function detachSurnameFromParish(int $parishId, int $surnameId): void
    {
        $this->transaction->run(function () use ($parishId, $surnameId): void {
            $surname = $this->surnameRepository->find($surnameId, lock: true);
            abort_unless($this->surnameRepository->belongsToParish($surname, $parishId), 404);
            $this->surnameRepository->detachFromParish($surname, $parishId);
        });
    }

    public function deleteDictionarySurname(int $surnameId): void
    {
        $this->transaction->run(function () use ($surnameId): void {
            $this->surnameRepository->delete($this->surnameRepository->find($surnameId, lock: true));
        });
    }
}
