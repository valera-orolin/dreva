<?php

namespace App\Http\Controllers;

use App\Actions\DeleteArchiveRecord;
use App\Actions\DuplicateArchiveRecord;
use App\Actions\ReadArchiveRecord;
use App\Actions\SaveArchiveRecord;
use App\Http\ArchiveRecordDuplicateValidation;
use App\Http\Requests\DeleteArchiveRecordRequest;
use App\Http\Requests\SaveArchiveRecordRequest;
use App\Models\MetricBook;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ArchiveRecordController extends Controller
{
    public function show(int $bookId, int $recordId, ReadArchiveRecord $readArchiveRecord): Response
    {
        return Inertia::render('archive/Record', [
            ...$readArchiveRecord->loadRecordInBook($bookId, $recordId),
            'books' => Inertia::optional($readArchiveRecord->listMetricBookOptions(...)),
        ]);
    }

    public function store(SaveArchiveRecordRequest $request, MetricBook $book, SaveArchiveRecord $saveArchiveRecord): RedirectResponse
    {
        try {
            $record = $saveArchiveRecord->saveRecordInBook($request->buildSaveCommand(), $book->id);
        } catch (DuplicateArchiveRecord $duplicate) {
            throw ArchiveRecordDuplicateValidation::exception($duplicate);
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->reportMutationFailure($exception);
        }

        if ($request->boolean('save_and_continue')) {
            Inertia::flash('nextArchiveRecord', $record->only([
                'metric_book_id', 'revision_material_id', 'record_kind', 'dates', 'citation',
            ]));

            return back();
        }

        return to_route('archive.books.show', $record->metric_book_id);
    }

    public function update(SaveArchiveRecordRequest $request, MetricBook $book, int $recordId, SaveArchiveRecord $saveArchiveRecord): RedirectResponse
    {
        try {
            $savedRecord = $saveArchiveRecord->saveRecordInBook($request->buildSaveCommand(), $book->id, $recordId);
        } catch (DuplicateArchiveRecord $duplicate) {
            throw ArchiveRecordDuplicateValidation::exception($duplicate);
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->reportMutationFailure($exception);
        }

        $previousUrl = $request->headers->get('referer', '');
        if (Str::before($previousUrl, '?') === route('archive.books.show', $book)) {
            return redirect()->to($previousUrl);
        }

        return to_route('archive.records.show', ['book' => $savedRecord->metric_book_id, 'record' => $savedRecord]);
    }

    public function destroy(DeleteArchiveRecordRequest $request, MetricBook $book, int $recordId, DeleteArchiveRecord $deleteArchiveRecord): RedirectResponse
    {
        try {
            $deleteArchiveRecord->handle($recordId, bookId: $book->id);
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->reportMutationFailure($exception);
        }

        return to_route('archive.books.show', $book);
    }

    private function reportMutationFailure(Throwable $exception): never
    {
        report($exception);
        throw ValidationException::withMessages(['general' => 'Змена не захавана. Увод застаўся ў форме; паспрабуйце зноў.']);
    }
}
