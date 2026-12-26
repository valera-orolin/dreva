<?php

namespace App\Actions;

use App\Models\Surname;
use App\Repositories\DatabaseTransaction;
use App\Repositories\DuplicateSurnameSpelling;
use App\Repositories\SurnameRepository;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class SaveSurname
{
    public function __construct(
        private SurnameRepository $surnameRepository,
        private DatabaseTransaction $transaction,
    ) {}

    /** @param array<string, mixed> $data */
    public function handle(array $data, ?int $surnameId = null, ?int $parishId = null): Surname
    {
        try {
            return $this->transaction->run(function () use ($data, $surnameId, $parishId): Surname {
                $surname = $surnameId === null ? new Surname : $this->surnameRepository->find($surnameId, lock: true);
                if ($parishId !== null && $surnameId !== null) {
                    abort_unless($this->surnameRepository->belongsToParish($surname, $parishId), 404);
                }
                foreach (['be', 'ru', 'pl'] as $language) {
                    $data['name_'.$language] = Surname::spelling($data['name_'.$language] ?? null);
                }
                $surname->fill(Arr::only($data, ['name_be', 'name_ru', 'name_pl', 'alternative_names']));
                $this->surnameRepository->save($surname);
                if ($parishId !== null) {
                    $this->surnameRepository->attachToParish($surname, $parishId);
                } elseif (array_key_exists('parish_ids', $data)) {
                    $this->surnameRepository->syncParishes($surname, $data['parish_ids']);
                }

                return $surname;
            });
        } catch (DuplicateSurnameSpelling $exception) {
            throw ValidationException::withMessages(['name_'.$exception->language => 'Такое асноўнае напісанне ўжо ёсць у слоўніку. Выберыце існае прозвішча.']);
        }
    }
}
