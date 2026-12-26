<?php

namespace App\Actions;

use App\Models\Parish;
use App\Models\Surname;
use App\Repositories\ParishRepository;
use App\Repositories\SurnameRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Pagination\LengthAwarePaginator;

class ReadSurnames
{
    public function __construct(private SurnameRepository $surnameRepository, private ParishRepository $parishRepository) {}

    /** @return LengthAwarePaginator<int, Surname> */
    public function searchDictionary(string $search): LengthAwarePaginator
    {
        return $this->surnameRepository->paginateDictionarySurnames($search);
    }

    /** @return array{surnames: LengthAwarePaginator<int, Surname&object{pivot: Pivot}>, dictionary: LengthAwarePaginator<int, Surname>|null} */
    public function searchParishSurnamesWithOptionalDictionaryResults(Parish $parish, string $search, string $dictionarySearch): array
    {
        return [
            'surnames' => $this->surnameRepository->paginateParishSurnames($parish, $search),
            'dictionary' => $dictionarySearch === '' ? null : $this->surnameRepository->paginateDictionarySurnamesOutsideParish($parish->id, $dictionarySearch),
        ];
    }

    public function loadSurnameDetails(int $surnameId): Surname
    {
        return $this->surnameRepository->findWithParishes($surnameId);
    }

    /** @return array{parish: Parish, surname: Surname} */
    public function loadParishSurnameDetails(int $parishId, int $surnameId): array
    {
        $parish = $this->parishRepository->find($parishId);

        return ['parish' => $parish, 'surname' => $this->surnameRepository->findWithParishes($surnameId, $parish)];
    }

    /** @return Collection<int, Parish> */
    public function listParishOptions(): Collection
    {
        return $this->parishRepository->options();
    }

    /**
     * @param  list<string>  $languages
     * @return iterable<string>
     */
    public function exportParishSpellings(Parish $parish, array $languages): iterable
    {
        foreach ($this->surnameRepository->iterateParishSurnames($parish) as $surname) {
            $spellings = [];
            foreach ($languages as $language) {
                $spelling = $surname->{'name_'.$language};
                if ($spelling !== null) {
                    $spellings[] = $spelling;
                }
            }
            if ($spellings !== []) {
                yield implode(' ', $spellings);
            }
        }
    }
}
