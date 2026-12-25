<?php

namespace App\Actions;

use App\Repositories\DatabaseTransaction;
use App\Repositories\SurnameRepository;

class ManageSurnameMembership
{
    public function __construct(
        private SurnameRepository $surnames,
        private DatabaseTransaction $transaction,
    ) {}

    public function attach(int $parishId, int $surnameId): void
    {
        $this->transaction->run(function () use ($parishId, $surnameId): void {
            $this->surnames->attach($this->surnames->find($surnameId, lock: true), $parishId);
        });
    }

    public function detach(int $parishId, int $surnameId): void
    {
        $this->transaction->run(function () use ($parishId, $surnameId): void {
            $surname = $this->surnames->find($surnameId, lock: true);
            abort_unless($this->surnames->belongsToParish($surname, $parishId), 404);
            $this->surnames->detach($surname, $parishId);
        });
    }

    public function delete(int $surnameId): void
    {
        $this->transaction->run(function () use ($surnameId): void {
            $this->surnames->delete($this->surnames->find($surnameId, lock: true));
        });
    }
}
