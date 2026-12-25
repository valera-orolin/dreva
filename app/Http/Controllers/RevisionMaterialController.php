<?php

namespace App\Http\Controllers;

use App\Actions\ManageRevisionMaterial;
use App\Http\Requests\SaveRevisionMaterialRequest;
use App\Models\RevisionMaterial;
use App\Models\Settlement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RevisionMaterialController extends Controller
{
    public function index(Request $request, int $settlement, ManageRevisionMaterial $materials): Response
    {
        $settlementDetails = $materials->settlement($settlement);
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:4', 'regex:/^[0-9]*$/'],
            'household_q' => ['nullable', 'string', 'max:255'],
        ]);
        $search = $validated['q'] ?? '';
        $householdSearch = trim($validated['household_q'] ?? '');

        return Inertia::render('archive/Materials', [
            'parish' => $settlementDetails->parish,
            'settlement' => $settlementDetails,
            ...$materials->inSettlement($settlement, $search, $householdSearch),
            'search' => $search,
            'householdSearch' => $householdSearch,
        ]);
    }

    public function show(Request $request, int $material, ManageRevisionMaterial $materials): Response|RedirectResponse
    {
        $details = $materials->show($material);
        $search = trim($request->validate(['q' => ['nullable', 'string', 'max:255']])['q'] ?? '');
        $households = $materials->households($material, $search);
        if ($households->currentPage() > $households->lastPage()) {
            return redirect()->to($request->fullUrlWithQuery(['page' => $households->lastPage()]));
        }

        return Inertia::render('archive/Material', [
            'parish' => $details->settlement->parish,
            'settlement' => $details->settlement,
            'material' => $details,
            'households' => $households,
            'search' => $search,
            'materials' => Inertia::optional($materials->options(...)),
        ]);
    }

    public function store(SaveRevisionMaterialRequest $request, Settlement $settlement, ManageRevisionMaterial $materials): RedirectResponse
    {
        $material = $materials->create(
            $settlement->id,
            $request->filled('settlement_id') ? $request->integer('settlement_id') : null,
            $request->safe()->only(['year']),
        );

        return to_route('archive.materials.show', $material);
    }

    public function update(SaveRevisionMaterialRequest $request, RevisionMaterial $material, ManageRevisionMaterial $materials): RedirectResponse
    {
        $materials->update(
            $material->id,
            $request->filled('settlement_id') ? $request->integer('settlement_id') : null,
            $request->safe()->only(['year']),
        );

        return to_route('archive.materials.show', $material);
    }

    public function destroy(RevisionMaterial $material, ManageRevisionMaterial $materials): RedirectResponse
    {
        return to_route('archive.materials.index', $materials->delete($material->id));
    }
}
