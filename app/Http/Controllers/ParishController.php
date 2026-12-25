<?php

namespace App\Http\Controllers;

use App\Actions\ManageParish;
use App\Actions\ReadParish;
use App\Http\Requests\SaveParishRequest;
use App\Models\Parish;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ParishController extends Controller
{
    public function index(Request $request, ReadParish $parishes): Response
    {
        $search = $request->validate(['q' => ['nullable', 'string', 'max:200']])['q'] ?? '';

        return Inertia::render('archive/Parishes', [
            'parishes' => $parishes->search($search),
            'search' => $search,
        ]);
    }

    public function show(int $parish, ReadParish $parishes): Response
    {
        return Inertia::render('archive/Parish', ['parish' => $parishes->show($parish)]);
    }

    public function books(Request $request, int $parish, ReadParish $parishes): Response
    {
        $parishDetails = $parishes->show($parish);
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:4', 'regex:/^[0-9]*$/'],
            'act_q' => ['nullable', 'string', 'max:255'],
        ]);
        $search = $validated['q'] ?? '';
        $actSearch = trim($validated['act_q'] ?? '');

        return Inertia::render('archive/Books', [
            'parish' => $parishDetails,
            ...$parishes->books($parish, $search, $actSearch),
            'search' => $search,
            'actSearch' => $actSearch,
            'parishes' => Inertia::optional($parishes->options(...)),
        ]);
    }

    public function store(SaveParishRequest $request, ManageParish $parishes): RedirectResponse
    {
        return to_route('archive.parishes.show', $parishes->create($request->validated()));
    }

    public function update(SaveParishRequest $request, Parish $parish, ManageParish $parishes): RedirectResponse
    {
        $parishes->update($parish->id, $request->validated());

        return to_route('archive.parishes.show', $parish);
    }

    public function destroy(Parish $parish, ManageParish $parishes): RedirectResponse
    {
        $parishes->delete($parish->id);

        return to_route('archive.parishes.index');
    }
}
