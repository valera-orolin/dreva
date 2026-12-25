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
    public function __construct(private SurnameRepository $surnames, private ParishRepository $parishes) {}

    /** @return LengthAwarePaginator<int, Surname> */
    public function search(string $search): LengthAwarePaginator
    {
        return $this->surnames->search($search);
    }

    /** @return array{surnames: LengthAwarePaginator<int, Surname&object{pivot: Pivot}>, dictionary: LengthAwarePaginator<int, Surname>|null} */
    public function inParish(Parish $parish, string $search, string $dictionarySearch): array
    {
        return [
            'surnames' => $this->surnames->inParish($parish, $search),
            'dictionary' => $dictionarySearch === '' ? null : $this->surnames->outsideParish($parish->id, $dictionarySearch),
        ];
    }

    public function show(int $surnameId): Surname
    {
        return $this->surnames->details($surnameId);
    }

    /** @return array{parish: Parish, surname: Surname} */
    public function showInParish(int $parishId, int $surnameId): array
    {
        $parish = $this->parishes->find($parishId);

        return ['parish' => $parish, 'surname' => $this->surnames->details($surnameId, $parish)];
    }

    /** @return Collection<int, Parish> */
    public function parishes(): Collection
    {
        return $this->parishes->options();
    }

    /**
     * @param  list<string>  $languages
     * @return iterable<string>
     */
    public function export(Parish $parish, array $languages): iterable
    {
        foreach ($this->surnames->export($parish) as $surname) {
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
