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
    public function show(int $materialId, int $recordId, ReadArchiveRecord $readArchiveRecord): Response
    {
        $householdDetails = $readArchiveRecord->loadHouseholdInMaterial($materialId, $recordId);
        $settlement = $householdDetails['material']->settlement;

        return Inertia::render('archive/Record', [
            'parish' => $settlement->parish,
            'settlement' => $settlement,
            ...$householdDetails,
            'materials' => Inertia::optional($readArchiveRecord->listRevisionMaterialOptions(...)),
        ]);
    }

    public function store(SaveHouseholdRequest $request, RevisionMaterial $material, SaveArchiveRecord $saveArchiveRecord): RedirectResponse
    {
        try {
            $record = $saveArchiveRecord->saveHouseholdInMaterial($request->buildSaveCommand(), $material->id);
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

        return to_route('archive.households.show', ['material' => $record->revision_material_id, 'record' => $record]);
    }

    public function update(SaveHouseholdRequest $request, RevisionMaterial $material, int $recordId, SaveArchiveRecord $saveArchiveRecord): RedirectResponse
    {
        try {
            $savedRecord = $saveArchiveRecord->saveHouseholdInMaterial($request->buildSaveCommand(), $material->id, $recordId);
        } catch (DuplicateArchiveRecord $duplicate) {
            throw ArchiveRecordDuplicateValidation::exception($duplicate);
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->reportMutationFailure($exception);
        }

        $previousUrl = $request->headers->get('referer', '');
        if (Str::before($previousUrl, '?') === route('archive.materials.show', $material)) {
            return redirect()->to($previousUrl);
        }

        return to_route('archive.households.show', ['material' => $savedRecord->revision_material_id, 'record' => $savedRecord]);
    }

    public function destroy(DeleteArchiveRecordRequest $request, RevisionMaterial $material, int $recordId, DeleteArchiveRecord $deleteArchiveRecord): RedirectResponse
    {
        try {
            $deleteArchiveRecord->handle($recordId, materialId: $material->id);
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->reportMutationFailure($exception);
        }

        return to_route('archive.materials.show', $material);
    }

    private function reportMutationFailure(Throwable $exception): never
    {
        report($exception);
        throw ValidationException::withMessages(['general' => 'Змена не захавана. Увод застаўся ў форме; паспрабуйце зноў.']);
    }
}
