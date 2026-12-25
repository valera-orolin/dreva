<?php

namespace App\Actions;

use App\Models\Surname;
use App\Repositories\DatabaseTransaction;
use App\Repositories\SurnameRepository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class SaveSurname
{
    public function __construct(
        private SurnameRepository $surnames,
        private DatabaseTransaction $transaction,
    ) {}

    /** @param array<string, mixed> $data */
    public function handle(array $data, ?int $surnameId = null, ?int $parishId = null): Surname
    {
        try {
            return $this->transaction->run(function () use ($data, $surnameId, $parishId): Surname {
                $surname = $surnameId === null ? new Surname : $this->surnames->find($surnameId, lock: true);
                if ($parishId !== null && $surnameId !== null) {
                    abort_unless($this->surnames->belongsToParish($surname, $parishId), 404);
                }
                foreach (['be', 'ru', 'pl'] as $language) {
                    $data['name_'.$language] = Surname::spelling($data['name_'.$language] ?? null);
                }
                $surname->fill(Arr::only($data, ['name_be', 'name_ru', 'name_pl', 'alternative_names']));
                $this->surnames->save($surname);
                if ($parishId !== null) {
                    $this->surnames->attach($surname, $parishId);
                } elseif (array_key_exists('parish_ids', $data)) {
                    $this->surnames->sync($surname, $data['parish_ids']);
                }

                return $surname;
            });
        } catch (QueryException $exception) {
            foreach (['be', 'ru', 'pl'] as $language) {
                if ($exception->getCode() === '23505' && str_contains($exception->getMessage(), 'surnames_normalized_'.$language.'_unique')) {
                    throw ValidationException::withMessages(['name_'.$language => 'Такое асноўнае напісанне ўжо ёсць у слоўніку. Выберыце існае прозвішча.']);
                }
            }
            throw $exception;
        }
    }
}
