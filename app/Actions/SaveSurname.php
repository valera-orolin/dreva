<?php

namespace App\Actions;

use App\Models\Parish;
use App\Models\Surname;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveSurname
{
    /** @param array<string, mixed> $data */
    public function handle(array $data, ?Surname $surname = null, ?Parish $parish = null): Surname
    {
        try {
            return DB::transaction(function () use ($data, $surname, $parish): Surname {
                $isNew = $surname === null;
                $surname = $surname ? Surname::query()->lockForUpdate()->findOrFail($surname->id) : new Surname;
                if ($parish && ! $isNew) {
                    abort_unless($surname->parishes()->whereKey($parish->id)->exists(), 404);
                }
                foreach (['be', 'ru', 'pl'] as $language) {
                    $data['name_'.$language] = Surname::spelling($data['name_'.$language] ?? null);
                }
                $surname->fill(Arr::only($data, ['name_be', 'name_ru', 'name_pl', 'alternative_names']));
                $surname->save();
                if ($parish) {
                    $surname->parishes()->syncWithoutDetaching([$parish->id]);
                } elseif (array_key_exists('parish_ids', $data)) {
                    $surname->parishes()->sync($data['parish_ids']);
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
