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
    public function index(Request $request, int $parish, ReadParish $parishes, ManageSettlement $settlements): Response
    {
        $parishDetails = $parishes->show($parish);
        $search = $request->validate(['q' => ['nullable', 'string', 'max:200']])['q'] ?? '';

        return Inertia::render('archive/Settlements', [
            'parish' => $parishDetails,
            'settlements' => $settlements->inParish($parish, $search),
            'search' => $search,
        ]);
    }

    public function show(int $settlement, ManageSettlement $settlements): Response
    {
        $details = $settlements->show($settlement);

        return Inertia::render('archive/Settlement', [
            'parish' => $details->parish,
            'settlement' => $details,
            'parishes' => Inertia::optional($settlements->parishes(...)),
        ]);
    }

    public function export(Parish $parish, ManageSettlement $settlements): StreamedResponse
    {
        return response()->streamDownload(function () use ($parish, $settlements): void {
            foreach ($settlements->names($parish->id) as $name) {
                echo $name."\n";
            }
        }, "parish-{$parish->id}-settlements.txt", ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function store(SaveSettlementRequest $request, Parish $parish, ManageSettlement $settlements): RedirectResponse
    {
        $settlement = $settlements->create($parish->id, $request->safe()->only([
            'name_be', 'parish_id', 'alternative_names', 'settlement_type', 'note',
        ]));

        return to_route('archive.settlements.show', $settlement);
    }

    public function update(SaveSettlementRequest $request, Settlement $settlement, ManageSettlement $settlements): RedirectResponse
    {
        $settlements->update($settlement->id, $request->safe()->only([
            'name_be', 'parish_id', 'alternative_names', 'settlement_type', 'note',
        ]), $request->boolean('confirm_impact'));

        return to_route('archive.settlements.show', $settlement);
    }

    public function destroy(Settlement $settlement, ManageSettlement $settlements): RedirectResponse
    {
        return to_route('archive.settlements.index', ['parish' => $settlements->delete($settlement->id)]);
    }
}
