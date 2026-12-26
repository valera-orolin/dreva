<?php

namespace App\Repositories;

use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;

class MetricBookRepository
{
    public function find(int $id, bool $lock = false): MetricBook
    {
        return MetricBook::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    public function exists(int $id): bool
    {
        return MetricBook::query()->whereKey($id)->exists();
    }

    public function findByParishAndYear(int $parishId, int $year, ?int $exceptId = null): ?MetricBook
    {
        return MetricBook::query()->where('parish_id', $parishId)->where('year', $year)
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))->first();
    }

    public function withParish(int $id): MetricBook
    {
        return MetricBook::query()->with('parish')->findOrFail($id);
    }

    public function findWithParishAndRecordCounts(int $id): MetricBook
    {
        return MetricBook::query()->with('parish')
            ->withCount(['records', 'records as total_records_count' => fn ($query) => $query->withTrashed()])
            ->findOrFail($id);
    }

    /** @return Collection<int, MetricBook> */
    public function options(): Collection
    {
        return MetricBook::query()->with('parish')->orderBy('year')->orderBy('id')->get();
    }

    /** @return LengthAwarePaginator<int, MetricBook> */
    public function paginateParishBooks(int $parishId, string $search): LengthAwarePaginator
    {
        return MetricBook::query()->where('parish_id', $parishId)
            ->when($search !== '', fn ($query) => $query->whereRaw('CAST(year AS TEXT) LIKE ?', ['%'.$search.'%']))
            ->withCount('records')->orderBy('year')->orderBy('id')->paginate(12)->withQueryString();
    }

    /** @return LengthAwarePaginator<int, ArchiveRecord> */
    public function paginateBookRecords(int $bookId, ?string $kind, string $search): LengthAwarePaginator
    {
        return ArchiveRecord::query()->where('metric_book_id', $bookId)
            ->when($kind !== null, fn ($query) => $query->where('record_kind', $kind))
            ->when($search !== '', fn ($query) => $query->searchText($search))
            ->orderBy('id')->paginate(20)->withQueryString();
    }

    /** @return LengthAwarePaginator<int, ArchiveRecord> */
    public function paginateParishActs(int $parishId, string $search): LengthAwarePaginator
    {
        return ArchiveRecord::query()
            ->whereHas('book', fn ($query) => $query->where('parish_id', $parishId))
            ->searchText($search)->with('book')->orderBy('metric_book_id')->orderBy('id')
            ->paginate(20, ['*'], 'acts_page')->withQueryString();
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): MetricBook
    {
        $book = new MetricBook($data);
        $this->save($book);

        return $book;
    }

    public function save(MetricBook $book): void
    {
        try {
            $book->save();
        } catch (QueryException $exception) {
            if (PostgresConstraint::uniqueKey($exception) !== 'parish_id, year') {
                throw $exception;
            }

            throw new DuplicateArchiveYear($exception);
        }
    }

    public function hasRecordsIncludingDeleted(MetricBook $book): bool
    {
        return $book->records()->withTrashed()->exists();
    }

    public function delete(int $id): void
    {
        try {
            MetricBook::query()->whereKey($id)->delete();
        } catch (QueryException $exception) {
            if (! PostgresConstraint::isReferenceViolation($exception)) {
                throw $exception;
            }

            throw new ArchiveSourceInUse($exception);
        }
    }
}
