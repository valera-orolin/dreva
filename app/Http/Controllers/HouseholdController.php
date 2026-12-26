<?php

namespace App\Http\Controllers;

use App\Actions\DeleteArchiveRecord;
use App\Actions\DuplicateArchiveRecord;
use App\Actions\ReadArchiveRecord;
use App\Actions\SaveArchiveRecord;
use App\Http\ArchiveRecordDuplicateValidation;
use App\Http\Requests\DeleteArchiveRecordRequest;
use App\Http\Requests\SaveHouseholdRequest;
use App\Models\RevisionMaterial;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class HouseholdController extends Controller
{
    public function show(int $material, int $record, ReadArchiveRecord $read): Response
    {
        $details = $read->inMaterial($material, $record);
        $settlement = $details['material']->settlement;

        return Inertia::render('archive/Record', [
            'parish' => $settlement->parish,
            'settlement' => $settlement,
            ...$details,
            'materials' => Inertia::optional($read->materials(...)),
        ]);
    }

    public function store(SaveHouseholdRequest $request, RevisionMaterial $material, SaveArchiveRecord $save): RedirectResponse
    {
        try {
            $record = $save->inMaterial($request->validated(), $material->id);
        } catch (DuplicateArchiveRecord $duplicate) {
            throw ArchiveRecordDuplicateValidation::exception($duplicate);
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

        return to_route('archive.households.show', ['material' => $record->revision_material_id, 'record' => $record]);
    }

    public function update(SaveHouseholdRequest $request, RevisionMaterial $material, int $record, SaveArchiveRecord $save): RedirectResponse
    {
        try {
            $savedRecord = $save->inMaterial($request->validated(), $material->id, $record);
        } catch (DuplicateArchiveRecord $duplicate) {
            throw ArchiveRecordDuplicateValidation::exception($duplicate);
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->failed($exception);
        }

        $previousUrl = $request->headers->get('referer', '');
        if (Str::before($previousUrl, '?') === route('archive.materials.show', $material)) {
            return redirect()->to($previousUrl);
        }

        return to_route('archive.households.show', ['material' => $savedRecord->revision_material_id, 'record' => $savedRecord]);
    }

    public function destroy(DeleteArchiveRecordRequest $request, RevisionMaterial $material, int $record, DeleteArchiveRecord $delete): RedirectResponse
    {
        try {
            $delete->handle($record, materialId: $material->id);
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->failed($exception);
        }

        return to_route('archive.materials.show', $material);
    }

    private function failed(Throwable $exception): never
    {
        report($exception);
        throw ValidationException::withMessages(['general' => 'Змена не захавана. Увод застаўся ў форме; паспрабуйце зноў.']);
    }
}
