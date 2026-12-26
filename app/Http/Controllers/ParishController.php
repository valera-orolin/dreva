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
    public function index(Request $request, ReadParish $readParish): Response
    {
        $search = $request->validate(['q' => ['nullable', 'string', 'max:200']])['q'] ?? '';

        return Inertia::render('archive/Parishes', [
            'parishes' => $readParish->searchParishes($search),
            'search' => $search,
        ]);
    }

    public function show(int $parishId, ReadParish $readParish): Response
    {
        return Inertia::render('archive/Parish', ['parish' => $readParish->loadParish($parishId)]);
    }

    public function books(Request $request, int $parishId, ReadParish $readParish): Response
    {
        $parish = $readParish->loadParish($parishId);
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:4', 'regex:/^[0-9]*$/'],
            'act_q' => ['nullable', 'string', 'max:255'],
        ]);
        $search = $validated['q'] ?? '';
        $actSearch = trim($validated['act_q'] ?? '');

        return Inertia::render('archive/Books', [
            'parish' => $parish,
            ...$readParish->searchBooksWithOptionalActResults($parishId, $search, $actSearch),
            'search' => $search,
            'actSearch' => $actSearch,
            'parishes' => Inertia::optional($readParish->listParishOptions(...)),
        ]);
    }

    public function store(SaveParishRequest $request, ManageParish $manageParish): RedirectResponse
    {
        return to_route('archive.parishes.show', $manageParish->create($request->validated()));
    }

    public function update(SaveParishRequest $request, Parish $parish, ManageParish $manageParish): RedirectResponse
    {
        $manageParish->update($parish->id, $request->validated());

        return to_route('archive.parishes.show', $parish);
    }

    public function destroy(Parish $parish, ManageParish $manageParish): RedirectResponse
    {
        $manageParish->delete($parish->id);

        return to_route('archive.parishes.index');
    }
}
