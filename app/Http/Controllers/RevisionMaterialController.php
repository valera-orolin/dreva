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
    public function index(Request $request, int $settlementId, ManageRevisionMaterial $manageRevisionMaterial): Response
    {
        $settlement = $manageRevisionMaterial->loadSettlementWithParish($settlementId);
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:4', 'regex:/^[0-9]*$/'],
            'household_q' => ['nullable', 'string', 'max:255'],
        ]);
        $search = $validated['q'] ?? '';
        $householdSearch = trim($validated['household_q'] ?? '');

        return Inertia::render('archive/Materials', [
            'parish' => $settlement->parish,
            'settlement' => $settlement,
            ...$manageRevisionMaterial->searchMaterialsWithOptionalHouseholdResults($settlementId, $search, $householdSearch),
            'search' => $search,
            'householdSearch' => $householdSearch,
        ]);
    }

    public function show(Request $request, int $materialId, ManageRevisionMaterial $manageRevisionMaterial): Response|RedirectResponse
    {
        $material = $manageRevisionMaterial->loadMaterialDetails($materialId);
        $search = trim($request->validate(['q' => ['nullable', 'string', 'max:255']])['q'] ?? '');
        $householdsPage = $manageRevisionMaterial->searchMaterialHouseholds($materialId, $search);
        if ($householdsPage->currentPage() > $householdsPage->lastPage()) {
            return redirect()->to($request->fullUrlWithQuery(['page' => $householdsPage->lastPage()]));
        }

        return Inertia::render('archive/Material', [
            'parish' => $material->settlement->parish,
            'settlement' => $material->settlement,
            'material' => $material,
            'households' => $householdsPage,
            'search' => $search,
            'materials' => Inertia::optional($manageRevisionMaterial->listRevisionMaterialOptions(...)),
        ]);
    }

    public function store(SaveRevisionMaterialRequest $request, Settlement $settlement, ManageRevisionMaterial $manageRevisionMaterial): RedirectResponse
    {
        $material = $manageRevisionMaterial->create(
            $settlement->id,
            $request->filled('settlement_id') ? $request->integer('settlement_id') : null,
            $request->safe()->only(['year']),
        );

        return to_route('archive.materials.show', $material);
    }

    public function update(SaveRevisionMaterialRequest $request, RevisionMaterial $material, ManageRevisionMaterial $manageRevisionMaterial): RedirectResponse
    {
        $manageRevisionMaterial->update(
            $material->id,
            $request->filled('settlement_id') ? $request->integer('settlement_id') : null,
            $request->safe()->only(['year']),
        );

        return to_route('archive.materials.show', $material);
    }

    public function destroy(RevisionMaterial $material, ManageRevisionMaterial $manageRevisionMaterial): RedirectResponse
    {
        return to_route('archive.materials.index', $manageRevisionMaterial->delete($material->id));
    }
}
