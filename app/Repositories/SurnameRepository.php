<?php

namespace App\Repositories;

use App\Models\Parish;
use App\Models\Surname;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;

class SurnameRepository
{
    public function find(int $id, bool $lock = false): Surname
    {
        return Surname::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    public function findInParish(Parish $parish, int $id): Surname
    {
        return $parish->surnames()->findOrFail($id);
    }

    public function exists(int $id): bool
    {
        return Surname::query()->whereKey($id)->exists();
    }

    public function spellingExists(string $language, string $value, ?int $exceptId): bool
    {
        return Surname::query()->where('normalized_'.$language, mb_strtolower($value))
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))->exists();
    }

    public function findWithParishes(int $id, ?Parish $parish = null): Surname
    {
        return $parish === null
            ? Surname::query()->with('parishes')->findOrFail($id)
            : $parish->surnames()->with('parishes')->findOrFail($id);
    }

    /** @return LengthAwarePaginator<int, Surname> */
    public function paginateDictionarySurnames(string $search): LengthAwarePaginator
    {
        return Surname::query()->search($search)->alphabetical()->paginate(12)->withQueryString();
    }

    /** @return LengthAwarePaginator<int, Surname&object{pivot: Pivot}> */
    public function paginateParishSurnames(Parish $parish, string $search): LengthAwarePaginator
    {
        return $parish->surnames()->search($search)->alphabetical()->paginate(12)->withQueryString();
    }

    /** @return LengthAwarePaginator<int, Surname> */
    public function paginateDictionarySurnamesOutsideParish(int $parishId, string $search): LengthAwarePaginator
    {
        return Surname::query()->whereDoesntHave('parishes', fn ($query) => $query->whereKey($parishId))
            ->search($search)->alphabetical()->paginate(12, ['*'], 'dictionary_page')->withQueryString();
    }

    /** @return iterable<Surname> */
    public function iterateParishSurnames(Parish $parish): iterable
    {
        return $parish->surnames()->alphabetical()->cursor();
    }

    public function belongsToParish(Surname $surname, int $parishId): bool
    {
        return $surname->parishes()->whereKey($parishId)->exists();
    }

    public function save(Surname $surname): void
    {
        try {
            $surname->save();
        } catch (QueryException $exception) {
            $language = match (PostgresConstraint::uniqueKey($exception)) {
                'normalized_be' => 'be',
                'normalized_ru' => 'ru',
                'normalized_pl' => 'pl',
                default => null,
            };

            if ($language === null) {
                throw $exception;
            }

            throw new DuplicateSurnameSpelling($language, $exception);
        }
    }

    public function attachToParish(Surname $surname, int $parishId): void
    {
        $surname->parishes()->syncWithoutDetaching([$parishId]);
    }

    /** @param list<int|string> $parishIds */
    public function syncParishes(Surname $surname, array $parishIds): void
    {
        $surname->parishes()->sync($parishIds);
    }

    public function detachFromParish(Surname $surname, int $parishId): void
    {
        $surname->parishes()->detach($parishId);
    }

    public function delete(Surname $surname): void
    {
        $surname->delete();
    }
}
