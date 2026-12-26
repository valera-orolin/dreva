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
    public function previewImport(ImportMetricBookRecordsRequest $request, MetricBook $book, ImportMetricBookRecords $importMetricBookRecords): RedirectResponse
    {
        try {
            $importPreviewRecords = $importMetricBookRecords->previewImportRecords($book->id, $request->file('file')->getContent());
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['file' => 'Не ўдалося праверыць файл. Паспрабуйце зноў.']);
        }

        Inertia::flash('importPreview', $importPreviewRecords);

        return to_route('archive.books.show', $book);
    }

    public function importRecords(ImportMetricBookRecordsRequest $request, MetricBook $book, ImportMetricBookRecords $importMetricBookRecords): RedirectResponse
    {
        try {
            $importedRecordCount = $importMetricBookRecords->handle($book->id, $request->file('file')->getContent());
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['file' => 'Не ўдалося імпартаваць файл. Нічога не захавана; паспрабуйце зноў.']);
        }

        Inertia::flash('importedRecords', $importedRecordCount);

        return to_route('archive.books.show', $book);
    }

    public function show(Request $request, int $bookId, ManageMetricBook $manageMetricBook): Response|RedirectResponse
    {
        $metricBook = $manageMetricBook->loadBookDetails($bookId);
        $kind = $request->query('kind');
        abort_unless($kind === null || in_array($kind, ['BirthBaptism', 'Marriage', 'DeathBurial'], true), 404);
        $search = trim($request->validate(['q' => ['nullable', 'string', 'max:255']])['q'] ?? '');
        $bookRecordsPage = $manageMetricBook->searchBookRecords($bookId, $kind, $search);
        if ($bookRecordsPage->currentPage() > $bookRecordsPage->lastPage()) {
            return redirect()->to($request->fullUrlWithQuery(['page' => $bookRecordsPage->lastPage()]));
        }

        return Inertia::render('archive/Book', [
            'book' => $metricBook,
            'records' => $bookRecordsPage,
            'books' => Inertia::optional($manageMetricBook->listMetricBookOptions(...)),
            'parishes' => Inertia::optional($manageMetricBook->listParishOptions(...)),
            'kind' => $kind,
            'search' => $search,
        ]);
    }

    public function store(SaveMetricBookRequest $request, ManageMetricBook $manageMetricBook): RedirectResponse
    {
        $metricBook = $manageMetricBook->create(['parish_id' => $request->integer('parish_id'), 'year' => $request->integer('year')]);

        return to_route('archive.books.show', $metricBook);
    }

    public function update(SaveMetricBookRequest $request, MetricBook $book, ManageMetricBook $manageMetricBook): RedirectResponse
    {
        $manageMetricBook->update($book->id, [
            'parish_id' => $request->integer('parish_id'),
            'year' => $request->integer('year'),
        ], $request->boolean('confirm_impact'));

        return to_route('archive.books.show', $book);
    }

    public function destroy(MetricBook $book, ManageMetricBook $manageMetricBook): RedirectResponse
    {
        return to_route('archive.parishes.books', $manageMetricBook->delete($book->id));
    }
}
