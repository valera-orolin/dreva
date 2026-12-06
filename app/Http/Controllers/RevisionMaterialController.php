<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveRevisionMaterialRequest;
use App\Models\ArchiveRecord;
use App\Models\RevisionMaterial;
use App\Models\Settlement;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class RevisionMaterialController extends Controller
{
    public function index(Request $request, Settlement $settlement): Response
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:4', 'regex:/^[0-9]*$/'],
            'household_q' => ['nullable', 'string', 'max:255'],
        ]);
        $search = $validated['q'] ?? '';
        $householdSearch = trim($validated['household_q'] ?? '');

        return Inertia::render('archive/Materials', [
            'parish' => $settlement->parish,
            'settlement' => $settlement,
            'materials' => $settlement->materials()
                ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                    $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                    $query->whereRaw('CAST(year AS TEXT) LIKE ?', [$pattern]);
                }))
                ->withCount('records')->orderByRaw('year IS NULL')->orderBy('year')->orderBy('id')->paginate(20)->withQueryString(),
            'search' => $search,
            'householdSearch' => $householdSearch,
            'households' => $householdSearch === '' ? null : ArchiveRecord::query()
                ->whereHas('material', fn ($query) => $query->where('settlement_id', $settlement->id))
                ->searchText($householdSearch)
                ->with('material')->orderBy('revision_material_id')->orderBy('id')
                ->paginate(20, ['*'], 'households_page')->withQueryString(),
        ]);
    }

    public function show(Request $request, RevisionMaterial $material): Response|RedirectResponse
    {
        $search = trim($request->validate(['q' => ['nullable', 'string', 'max:255']])['q'] ?? '');
        $material->load('settlement.parish')->loadCount('records');
        $households = $material->records()
            ->when($search !== '', fn ($query) => $query->searchText($search))
            ->orderBy('id')->paginate(20)->withQueryString();
        if ($households->currentPage() > $households->lastPage()) {
            return redirect()->to($request->fullUrlWithQuery(['page' => $households->lastPage()]));
        }

        return Inertia::render('archive/Material', [
            'parish' => $material->settlement->parish,
            'settlement' => $material->settlement,
            'material' => $material,
            'households' => $households,
            'search' => $search,
            'materials' => Inertia::optional(fn () => RevisionMaterial::query()
                ->with('settlement.parish')->orderByRaw('year IS NULL')->orderBy('year')->orderBy('id')->get()),
        ]);
    }

    public function store(SaveRevisionMaterialRequest $request, Settlement $settlement): RedirectResponse
    {
        $requestedSettlementId = $request->validated('settlement_id');
        abort_unless($requestedSettlementId === null || (int) $requestedSettlementId === $settlement->id, 404);
        $data = $request->safe()->only(['year']);
        try {
            $material = DB::transaction(fn () => RevisionMaterial::query()->create([...$data, 'settlement_id' => $settlement->id]));
        } catch (Throwable $exception) {
            $this->handleFailure($exception, $request);
        }

        return to_route('archive.materials.show', $material);
    }

    public function update(SaveRevisionMaterialRequest $request, RevisionMaterial $material): RedirectResponse
    {
        if ($request->filled('settlement_id') && $request->integer('settlement_id') !== $material->settlement_id) {
            throw ValidationException::withMessages(['settlement_id' => 'Рэвізская казка застаецца ў выбраным населеным пункце. Перанясіце двор у іншую казку, калі патрэбна іншае групаванне.']);
        }
        try {
            DB::transaction(function () use ($request, $material): void {
                $current = RevisionMaterial::query()->lockForUpdate()->findOrFail($material->id);
                $current->fill($request->safe()->only(['year']));
                $current->save();
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->handleFailure($exception, $request);
        }

        return to_route('archive.materials.show', $material);
    }

    public function destroy(RevisionMaterial $material): RedirectResponse
    {
        if ($material->records()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['general' => 'У рэвізскай казцы ёсць двары. Яе нельга выдаліць.']);
        }
        try {
            RevisionMaterial::query()->whereKey($material->id)->delete();
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503') {
                throw $exception;
            }
            throw ValidationException::withMessages(['general' => 'У казцы ўжо ёсць двары. Выдаленне адхілена.']);
        }

        return to_route('archive.materials.index', $material->settlement_id);
    }

    private function handleFailure(Throwable $exception, SaveRevisionMaterialRequest $request): never
    {
        if ($exception instanceof QueryException && $exception->getCode() === '23505') {
            throw ValidationException::withMessages(['year' => $request->filled('year')
                ? 'Рэвізская казка гэтага населенага пункта за гэты год ужо існуе.'
                : 'Рэвізская казка гэтага населенага пункта без пазначанага года ўжо існуе.']);
        }
        report($exception);
        throw ValidationException::withMessages(['general' => 'Не ўдалося захаваць рэвізскую казку. Увод застаўся ў форме; паспрабуйце зноў.']);
    }
}
