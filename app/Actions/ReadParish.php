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
    public function __construct(private ParishRepository $parishRepository, private MetricBookRepository $metricBookRepository) {}

    public function loadParish(int $parishId): Parish
    {
        return $this->parishRepository->find($parishId);
    }

    /** @return LengthAwarePaginator<int, Parish> */
    public function searchParishes(string $search): LengthAwarePaginator
    {
        return $this->parishRepository->paginateParishes($search);
    }

    /** @return Collection<int, Parish> */
    public function listParishOptions(): Collection
    {
        return $this->parishRepository->options();
    }

    /** @return array{books: LengthAwarePaginator<int, MetricBook>, acts: LengthAwarePaginator<int, ArchiveRecord>|null} */
    public function searchBooksWithOptionalActResults(int $parishId, string $search, string $actSearch): array
    {
        return [
            'books' => $this->metricBookRepository->paginateParishBooks($parishId, $search),
            'acts' => $actSearch === '' ? null : $this->metricBookRepository->paginateParishActs($parishId, $actSearch),
        ];
    }
}
