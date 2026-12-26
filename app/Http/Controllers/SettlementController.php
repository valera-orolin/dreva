<?php

namespace App\Http\Controllers;

use App\Actions\ManageSettlement;
use App\Actions\ReadParish;
use App\Http\Requests\SaveSettlementRequest;
use App\Models\Parish;
use App\Models\Settlement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SettlementController extends Controller
{
    public function index(Request $request, int $parishId, ReadParish $readParish, ManageSettlement $manageSettlement): Response
    {
        $parish = $readParish->loadParish($parishId);
        $search = $request->validate(['q' => ['nullable', 'string', 'max:200']])['q'] ?? '';

        return Inertia::render('archive/Settlements', [
            'parish' => $parish,
            'settlements' => $manageSettlement->searchSettlementsInParish($parishId, $search),
            'search' => $search,
        ]);
    }

    public function show(int $settlementId, ManageSettlement $manageSettlement): Response
    {
        $settlement = $manageSettlement->loadSettlementDetails($settlementId);

        return Inertia::render('archive/Settlement', [
            'parish' => $settlement->parish,
            'settlement' => $settlement,
            'parishes' => Inertia::optional($manageSettlement->listParishOptions(...)),
        ]);
    }

    public function export(Parish $parish, ManageSettlement $manageSettlement): StreamedResponse
    {
        return response()->streamDownload(function () use ($parish, $manageSettlement): void {
            foreach ($manageSettlement->listSettlementNamesInParish($parish->id) as $name) {
                echo $name."\n";
            }
        }, "parish-{$parish->id}-settlements.txt", ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function store(SaveSettlementRequest $request, Parish $parish, ManageSettlement $manageSettlement): RedirectResponse
    {
        $settlement = $manageSettlement->create($parish->id, $request->safe()->only([
            'name_be', 'parish_id', 'alternative_names', 'settlement_type', 'note',
        ]));

        return to_route('archive.settlements.show', $settlement);
    }

    public function update(SaveSettlementRequest $request, Settlement $settlement, ManageSettlement $manageSettlement): RedirectResponse
    {
        $manageSettlement->update($settlement->id, $request->safe()->only([
            'name_be', 'parish_id', 'alternative_names', 'settlement_type', 'note',
        ]), $request->boolean('confirm_impact'));

        return to_route('archive.settlements.show', $settlement);
    }

    public function destroy(Settlement $settlement, ManageSettlement $manageSettlement): RedirectResponse
    {
        return to_route('archive.settlements.index', ['parish' => $manageSettlement->delete($settlement->id)]);
    }
}
