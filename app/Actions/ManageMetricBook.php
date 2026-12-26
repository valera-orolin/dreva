<?php

namespace App\Actions;

use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\Parish;
use App\Repositories\ArchiveSourceInUse;
use App\Repositories\DatabaseTransaction;
use App\Repositories\DuplicateArchiveYear;
use App\Repositories\MetricBookRepository;
use App\Repositories\ParishRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Throwable;

class ManageMetricBook
{
    public function __construct(
        private MetricBookRepository $metricBookRepository,
        private ParishRepository $parishRepository,
        private DatabaseTransaction $transaction,
    ) {}

    public function loadBookDetails(int $bookId): MetricBook
    {
        return $this->metricBookRepository->findWithParishAndRecordCounts($bookId);
    }

    /** @return LengthAwarePaginator<int, ArchiveRecord> */
    public function searchBookRecords(int $bookId, ?string $kind, string $search): LengthAwarePaginator
    {
        return $this->metricBookRepository->paginateBookRecords($bookId, $kind, $search);
    }

    /** @return Collection<int, MetricBook> */
    public function listMetricBookOptions(): Collection
    {
        return $this->metricBookRepository->options();
    }

    /** @return Collection<int, Parish> */
    public function listParishOptions(): Collection
    {
        return $this->parishRepository->options();
    }

    /** @param array{parish_id: int|string, year: int|string} $data */
    public function create(array $data): MetricBook
    {
        try {
            return $this->transaction->run(fn () => $this->metricBookRepository->create($data));
        } catch (Throwable $exception) {
            $this->handleFailure($exception, $data);
        }
    }

    /** @param array{parish_id: int|string, year: int|string} $data */
    public function update(int $bookId, array $data, bool $confirmed): void
    {
        try {
            $this->transaction->run(function () use ($bookId, $data, $confirmed): void {
                $book = $this->metricBookRepository->find($bookId, lock: true);
                $book->fill($data);
                if ($book->isDirty(['parish_id', 'year']) && $this->metricBookRepository->hasRecordsIncludingDeleted($book) && ! $confirmed) {
                    throw ValidationException::withMessages(['confirm_impact' => 'Пацвердзіце: змена парафіі або года ўплывае на ўсе запісы кнігі.']);
                }
                $this->metricBookRepository->save($book);
            });
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->handleFailure($exception, $data);
        }
    }

    public function delete(int $bookId): int
    {
        $book = $this->metricBookRepository->find($bookId);
        if ($this->metricBookRepository->hasRecordsIncludingDeleted($book)) {
            throw ValidationException::withMessages(['general' => 'У кнізе ёсць запісы. Яе нельга выдаліць.']);
        }
        try {
            $this->metricBookRepository->delete($bookId);
        } catch (ArchiveSourceInUse) {
            throw ValidationException::withMessages(['general' => 'У кнізе ўжо ёсць запісы. Выдаленне адхілена.']);
        }

        return $book->parish_id;
    }

    /** @param array{parish_id: int|string, year: int|string} $data */
    private function handleFailure(Throwable $exception, array $data): never
    {
        if ($exception instanceof DuplicateArchiveYear) {
            $existingBook = $this->metricBookRepository->findByParishAndYear((int) $data['parish_id'], (int) $data['year']);
            throw ValidationException::withMessages([
                'year' => 'Кніга гэтай парафіі за гэты год ужо існуе.',
                'existing_book' => $existingBook ? route('archive.books.show', $existingBook) : route('archive.parishes.index'),
            ]);
        }
        report($exception);
        throw ValidationException::withMessages(['general' => 'Не ўдалося захаваць кнігу. Увод захаваны ў форме; паспрабуйце зноў.']);
    }
}
