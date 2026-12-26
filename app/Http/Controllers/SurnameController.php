<?php

namespace App\Http\Controllers;

use App\Actions\ManageSurnameMembership;
use App\Actions\ReadSurnames;
use App\Actions\SaveSurname;
use App\Http\Requests\DeleteSurnameRequest;
use App\Http\Requests\SaveSurnameRequest;
use App\Models\Surname;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SurnameController extends Controller
{
    public function index(Request $request, ReadSurnames $readSurnames): Response
    {
        $search = $request->validate(['q' => ['nullable', 'string', 'max:200']])['q'] ?? '';

        return Inertia::render('archive/Surnames', [
            'surnames' => $readSurnames->searchDictionary($search),
            'search' => $search,
            'parishes' => Inertia::optional($readSurnames->listParishOptions(...)),
        ]);
    }

    public function show(int $surnameId, ReadSurnames $readSurnames): Response
    {
        return Inertia::render('archive/Surname', [
            'surname' => $readSurnames->loadSurnameDetails($surnameId),
            'parishes' => Inertia::optional($readSurnames->listParishOptions(...)),
        ]);
    }

    public function store(SaveSurnameRequest $request, SaveSurname $saveSurname): RedirectResponse
    {
        return to_route('archive.surnames.show', $saveSurname->handle($request->validated()));
    }

    public function update(SaveSurnameRequest $request, Surname $surname, SaveSurname $saveSurname): RedirectResponse
    {
        $saveSurname->handle($request->validated(), $surname->id);

        return to_route('archive.surnames.show', $surname);
    }

    public function destroy(DeleteSurnameRequest $request, Surname $surname, ManageSurnameMembership $manageSurnameMembership): RedirectResponse
    {
        $manageSurnameMembership->deleteDictionarySurname($surname->id);

        return to_route('archive.surnames.index');
    }
}
