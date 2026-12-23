<?php

namespace App\Http\Controllers;

use App\Actions\ImportMetricBookRecords;
use App\Http\Requests\ImportMetricBookRecordsRequest;
use App\Http\Requests\SaveMetricBookRequest;
use App\Models\MetricBook;
use App\Models\Parish;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class MetricBookController extends Controller
{
    public function previewImport(ImportMetricBookRecordsRequest $request, MetricBook $book, ImportMetricBookRecords $import): RedirectResponse
    {
        try {
            $records = $import->preview($request->file('file')->getContent());
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['file' => 'Не ўдалося праверыць файл. Паспрабуйце зноў.']);
        }

        Inertia::flash('importPreview', $records);

        return to_route('archive.books.show', $book);
    }

    public function importRecords(ImportMetricBookRecordsRequest $request, MetricBook $book, ImportMetricBookRecords $import): RedirectResponse
    {
        try {
            $count = $import->handle($book, $request->file('file')->getContent());
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['file' => 'Не ўдалося імпартаваць файл. Нічога не захавана; паспрабуйце зноў.']);
        }

        Inertia::flash('importedRecords', $count);

        return to_route('archive.books.show', $book);
    }

    public function show(Request $request, MetricBook $book): Response|RedirectResponse
    {
        $kind = $request->query('kind');
        abort_unless($kind === null || in_array($kind, ['BirthBaptism', 'Marriage', 'DeathBurial'], true), 404);
        $search = trim($request->validate(['q' => ['nullable', 'string', 'max:255']])['q'] ?? '');
        $records = $book->records()
            ->when($kind, fn ($query) => $query->where('record_kind', $kind))
            ->when($search !== '', fn ($query) => $query->searchText($search))
            ->orderBy('id')->paginate(20)->withQueryString();
        if ($records->currentPage() > $records->lastPage()) {
            return redirect()->to($request->fullUrlWithQuery(['page' => $records->lastPage()]));
        }

        return Inertia::render('archive/Book', [
            'book' => $book->load('parish')->loadCount(['records', 'records as total_records_count' => fn ($query) => $query->withTrashed()]),
            'records' => $records,
            'books' => Inertia::optional(fn () => MetricBook::query()->with('parish')->orderBy('year')->orderBy('id')->get()),
            'parishes' => Inertia::optional(fn () => Parish::query()->orderBy('name_be')->orderBy('id')->get()),
            'kind' => $kind,
            'search' => $search,
        ]);
    }

    public function store(SaveMetricBookRequest $request): RedirectResponse
    {
        try {
            $book = DB::transaction(fn () => MetricBook::query()->create($request->safe()->only(['parish_id', 'year'])));
        } catch (Throwable $exception) {
            $this->handleFailure($exception, $request);
        }

        return to_route('archive.books.show', $book);
    }

    public function update(SaveMetricBookRequest $request, MetricBook $book): RedirectResponse
    {
        try {
            DB::transaction(function () use ($request, $book): void {
                $current = MetricBook::query()->lockForUpdate()->findOrFail($book->id);
                $current->fill($request->safe()->only(['parish_id', 'year']));
                if ($current->isDirty(['parish_id', 'year']) && $current->records()->withTrashed()->exists() && ! $request->boolean('confirm_impact')) {
                    throw ValidationException::withMessages(['confirm_impact' => 'Пацвердзіце: змена парафіі або года ўплывае на ўсе запісы кнігі.']);
                }
                $current->save();
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->handleFailure($exception, $request);
        }

        return to_route('archive.books.show', $book);
    }

    public function destroy(MetricBook $book): RedirectResponse
    {
        if ($book->records()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['general' => 'У кнізе ёсць запісы. Яе нельга выдаліць.']);
        }
        try {
            MetricBook::query()->whereKey($book->id)->delete();
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503') {
                throw $exception;
            }
            throw ValidationException::withMessages(['general' => 'У кнізе ўжо ёсць запісы. Выдаленне адхілена.']);
        }

        return to_route('archive.parishes.books', $book->parish_id);
    }

    private function handleFailure(Throwable $exception, SaveMetricBookRequest $request): never
    {
        if ($exception instanceof QueryException && $exception->getCode() === '23505') {
            $existing = MetricBook::query()->where('parish_id', $request->integer('parish_id'))->where('year', $request->integer('year'))->first();
            throw ValidationException::withMessages([
                'year' => 'Кніга гэтай парафіі за гэты год ужо існуе.',
                'existing_book' => $existing ? route('archive.books.show', $existing) : route('archive.parishes.index'),
            ]);
        }
        report($exception);
        throw ValidationException::withMessages(['general' => 'Не ўдалося захаваць кнігу. Увод захаваны ў форме; паспрабуйце зноў.']);
    }
}
