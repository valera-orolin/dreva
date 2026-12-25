<?php

namespace App\Actions;

use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\Parish;
use App\Repositories\MetricBookRepository;
use App\Repositories\ParishRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ReadParish
{
    public function __construct(private ParishRepository $parishes, private MetricBookRepository $books) {}

    public function show(int $parishId): Parish
    {
        return $this->parishes->find($parishId);
    }

    /** @return LengthAwarePaginator<int, Parish> */
    public function search(string $search): LengthAwarePaginator
    {
        return $this->parishes->search($search);
    }

    /** @return Collection<int, Parish> */
    public function options(): Collection
    {
        return $this->parishes->options();
    }

    /** @return array{books: LengthAwarePaginator<int, MetricBook>, acts: LengthAwarePaginator<int, ArchiveRecord>|null} */
    public function books(int $parishId, string $search, string $actSearch): array
    {
        return [
            'books' => $this->books->inParish($parishId, $search),
            'acts' => $actSearch === '' ? null : $this->books->searchParishRecords($parishId, $actSearch),
        ];
    }
}
