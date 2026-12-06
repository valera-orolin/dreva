<?php

namespace App\Http\Controllers;

use App\Actions\DeleteArchiveRecord;
use App\Actions\SaveArchiveRecord;
use App\Enums\RecordKind;
use App\Http\Requests\DeleteArchiveRecordRequest;
use App\Http\Requests\SaveHouseholdRequest;
use App\Models\ArchiveRecord;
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
    public function show(RevisionMaterial $material, ArchiveRecord $record): Response
    {
        $this->checkParent($material, $record);

        return Inertia::render('archive/Record', [
            'parish' => $material->settlement->parish,
            'settlement' => $material->settlement,
            'material' => $material->load('settlement.parish'),
            'record' => $record,
            'materials' => Inertia::optional(fn () => RevisionMaterial::query()
                ->with('settlement.parish')->orderByRaw('year IS NULL')->orderBy('year')->orderBy('id')->get()),
        ]);
    }

    public function store(SaveHouseholdRequest $request, RevisionMaterial $material, SaveArchiveRecord $save): RedirectResponse
    {
        $targetId = $request->filled('revision_material_id') ? $request->integer('revision_material_id') : $material->id;
        abort_unless($targetId === $material->id, 404);
        try {
            $record = $save->handle([...$request->validated(), 'revision_material_id' => $material->id, 'record_kind' => RecordKind::RevisionHousehold->value]);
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

    public function update(SaveHouseholdRequest $request, RevisionMaterial $material, ArchiveRecord $record, SaveArchiveRecord $save): RedirectResponse
    {
        $this->checkParent($material, $record);
        $targetId = $request->filled('revision_material_id') ? $request->integer('revision_material_id') : $material->id;
        try {
            $record = $save->handle([...$request->validated(), 'revision_material_id' => $targetId, 'record_kind' => RecordKind::RevisionHousehold->value], $record);
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->failed($exception);
        }

        $previousUrl = $request->headers->get('referer', '');
        if (Str::before($previousUrl, '?') === route('archive.materials.show', $material)) {
            return redirect()->to($previousUrl);
        }

        return to_route('archive.households.show', ['material' => $record->revision_material_id, 'record' => $record]);
    }

    public function destroy(DeleteArchiveRecordRequest $request, RevisionMaterial $material, ArchiveRecord $record, DeleteArchiveRecord $delete): RedirectResponse
    {
        $this->checkParent($material, $record);
        try {
            $delete->handle($record);
        } catch (ValidationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->failed($exception);
        }

        return to_route('archive.materials.show', $material);
    }

    private function checkParent(RevisionMaterial $material, ArchiveRecord $record): void
    {
        abort_unless($record->revision_material_id === $material->id, 404);
    }

    private function failed(Throwable $exception): never
    {
        report($exception);
        throw ValidationException::withMessages(['general' => 'Змена не захавана. Увод застаўся ў форме; паспрабуйце зноў.']);
    }
}
