<?php

namespace App\Http\Controllers;

use App\Actions\ImportMetricBookRecords;
use App\Actions\ManageMetricBook;
use App\Http\Requests\ImportMetricBookRecordsRequest;
use App\Http\Requests\SaveMetricBookRequest;
use App\Models\MetricBook;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class MetricBookController extends Controller
{
    public function previewImport(ImportMetricBookRecordsRequest $request, MetricBook $book, ImportMetricBookRecords $import): RedirectResponse
    {
        try {
            $records = $import->preview($book->id, $request->file('file')->getContent());
        } catch (ValidationException|ModelNotFoundException $exception) {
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
            $count = $import->handle($book->id, $request->file('file')->getContent());
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['file' => 'Не ўдалося імпартаваць файл. Нічога не захавана; паспрабуйце зноў.']);
        }

        Inertia::flash('importedRecords', $count);

        return to_route('archive.books.show', $book);
    }

    public function show(Request $request, int $book, ManageMetricBook $books): Response|RedirectResponse
    {
        $details = $books->show($book);
        $kind = $request->query('kind');
        abort_unless($kind === null || in_array($kind, ['BirthBaptism', 'Marriage', 'DeathBurial'], true), 404);
        $search = trim($request->validate(['q' => ['nullable', 'string', 'max:255']])['q'] ?? '');
        $records = $books->records($book, $kind, $search);
        if ($records->currentPage() > $records->lastPage()) {
            return redirect()->to($request->fullUrlWithQuery(['page' => $records->lastPage()]));
        }

        return Inertia::render('archive/Book', [
            'book' => $details,
            'records' => $records,
            'books' => Inertia::optional($books->books(...)),
            'parishes' => Inertia::optional($books->parishes(...)),
            'kind' => $kind,
            'search' => $search,
        ]);
    }

    public function store(SaveMetricBookRequest $request, ManageMetricBook $books): RedirectResponse
    {
        $book = $books->create(['parish_id' => $request->integer('parish_id'), 'year' => $request->integer('year')]);

        return to_route('archive.books.show', $book);
    }

    public function update(SaveMetricBookRequest $request, MetricBook $book, ManageMetricBook $books): RedirectResponse
    {
        $books->update($book->id, [
            'parish_id' => $request->integer('parish_id'),
            'year' => $request->integer('year'),
        ], $request->boolean('confirm_impact'));

        return to_route('archive.books.show', $book);
    }

    public function destroy(MetricBook $book, ManageMetricBook $books): RedirectResponse
    {
        return to_route('archive.parishes.books', $books->delete($book->id));
    }
}
