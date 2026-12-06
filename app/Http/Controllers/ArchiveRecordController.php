<?php

namespace App\Http\Controllers;

use App\Actions\DeleteArchiveRecord;
use App\Actions\SaveArchiveRecord;
use App\Http\Requests\DeleteArchiveRecordRequest;
use App\Http\Requests\SaveArchiveRecordRequest;
use App\Models\ArchiveRecord;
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
    public function show(MetricBook $book, ArchiveRecord $record): Response
    {
        $this->checkParent($book, $record);

        return Inertia::render('archive/Record', [
            'book' => $book->load('parish'), 'record' => $record,
            'books' => Inertia::optional(fn () => MetricBook::query()->with('parish')->orderBy('year')->orderBy('id')->get()),
        ]);
    }

    public function store(SaveArchiveRecordRequest $request, MetricBook $book, SaveArchiveRecord $save): RedirectResponse
    {
        abort_unless($request->integer('metric_book_id') === $book->id, 404);
        try {
            $record = $save->handle($request->validated());
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->failed($exception);
        }

        if ($request->boolean('save_and_continue')) {
            Inertia::flash('nextArchiveRecord', $record->only([
                'metric_book_id', 'revision_material_id', 'record_kind', 'dates', 'citation',
            ]));

            return back();
        }

        return to_route('archive.books.show', $record->metric_book_id);
    }

    public function update(SaveArchiveRecordRequest $request, MetricBook $book, ArchiveRecord $record, SaveArchiveRecord $save): RedirectResponse
    {
        $this->checkParent($book, $record);
        try {
            $record = $save->handle($request->validated(), $record);
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->failed($exception);
        }

        $previousUrl = $request->headers->get('referer', '');
        if (Str::before($previousUrl, '?') === route('archive.books.show', $book)) {
            return redirect()->to($previousUrl);
        }

        return to_route('archive.records.show', ['book' => $record->metric_book_id, 'record' => $record]);
    }

    public function destroy(DeleteArchiveRecordRequest $request, MetricBook $book, ArchiveRecord $record, DeleteArchiveRecord $delete): RedirectResponse
    {
        $this->checkParent($book, $record);
        try {
            $delete->handle($record);
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->failed($exception);
        }

        return to_route('archive.books.show', $book);
    }

    private function checkParent(MetricBook $book, ArchiveRecord $record): void
    {
        abort_unless($record->metric_book_id === $book->id, 404);
    }

    private function failed(Throwable $exception): never
    {
        report($exception);
        throw ValidationException::withMessages(['general' => 'Змена не захавана. Увод застаўся ў форме; паспрабуйце зноў.']);
    }
}
