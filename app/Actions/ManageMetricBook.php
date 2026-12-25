<?php

namespace App\Actions;

use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\Parish;
use App\Repositories\DatabaseTransaction;
use App\Repositories\MetricBookRepository;
use App\Repositories\ParishRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Throwable;

class ManageMetricBook
{
    public function __construct(
        private MetricBookRepository $books,
        private ParishRepository $parishes,
        private DatabaseTransaction $transaction,
    ) {}

    public function show(int $bookId): MetricBook
    {
        return $this->books->details($bookId);
    }

    /** @return LengthAwarePaginator<int, ArchiveRecord> */
    public function records(int $bookId, ?string $kind, string $search): LengthAwarePaginator
    {
        return $this->books->records($bookId, $kind, $search);
    }

    /** @return Collection<int, MetricBook> */
    public function books(): Collection
    {
        return $this->books->options();
    }

    /** @return Collection<int, Parish> */
    public function parishes(): Collection
    {
        return $this->parishes->options();
    }

    /** @param array{parish_id: int|string, year: int|string} $data */
    public function create(array $data): MetricBook
    {
        try {
            return $this->transaction->run(fn () => $this->books->create($data));
        } catch (Throwable $exception) {
            $this->handleFailure($exception, $data);
        }
    }

    /** @param array{parish_id: int|string, year: int|string} $data */
    public function update(int $bookId, array $data, bool $confirmed): void
    {
        try {
            $this->transaction->run(function () use ($bookId, $data, $confirmed): void {
                $book = $this->books->find($bookId, lock: true);
                $book->fill($data);
                if ($book->isDirty(['parish_id', 'year']) && $this->books->hasRecords($book) && ! $confirmed) {
                    throw ValidationException::withMessages(['confirm_impact' => 'Пацвердзіце: змена парафіі або года ўплывае на ўсе запісы кнігі.']);
                }
                $this->books->save($book);
            });
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->handleFailure($exception, $data);
        }
    }

    public function delete(int $bookId): int
    {
        $book = $this->books->find($bookId);
        if ($this->books->hasRecords($book)) {
            throw ValidationException::withMessages(['general' => 'У кнізе ёсць запісы. Яе нельга выдаліць.']);
        }
        try {
            $this->books->delete($bookId);
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503') {
                throw $exception;
            }
            throw ValidationException::withMessages(['general' => 'У кнізе ўжо ёсць запісы. Выдаленне адхілена.']);
        }

        return $book->parish_id;
    }

    /** @param array{parish_id: int|string, year: int|string} $data */
    private function handleFailure(Throwable $exception, array $data): never
    {
        if ($exception instanceof QueryException && $exception->getCode() === '23505') {
            $existing = $this->books->forYear((int) $data['parish_id'], (int) $data['year']);
            throw ValidationException::withMessages([
                'year' => 'Кніга гэтай парафіі за гэты год ужо існуе.',
                'existing_book' => $existing ? route('archive.books.show', $existing) : route('archive.parishes.index'),
            ]);
        }
        report($exception);
        throw ValidationException::withMessages(['general' => 'Не ўдалося захаваць кнігу. Увод захаваны ў форме; паспрабуйце зноў.']);
    }
}
