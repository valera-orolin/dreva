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
    public function index(Request $request, ReadSurnames $surnames): Response
    {
        $search = $request->validate(['q' => ['nullable', 'string', 'max:200']])['q'] ?? '';

        return Inertia::render('archive/Surnames', [
            'surnames' => $surnames->search($search),
            'search' => $search,
            'parishes' => Inertia::optional($surnames->parishes(...)),
        ]);
    }

    public function show(int $surname, ReadSurnames $surnames): Response
    {
        return Inertia::render('archive/Surname', [
            'surname' => $surnames->show($surname),
            'parishes' => Inertia::optional($surnames->parishes(...)),
        ]);
    }

    public function store(SaveSurnameRequest $request, SaveSurname $save): RedirectResponse
    {
        return to_route('archive.surnames.show', $save->handle($request->validated()));
    }

    public function update(SaveSurnameRequest $request, Surname $surname, SaveSurname $save): RedirectResponse
    {
        $save->handle($request->validated(), $surname->id);

        return to_route('archive.surnames.show', $surname);
    }

    public function destroy(DeleteSurnameRequest $request, Surname $surname, ManageSurnameMembership $memberships): RedirectResponse
    {
        $memberships->delete($surname->id);

        return to_route('archive.surnames.index');
    }
}
