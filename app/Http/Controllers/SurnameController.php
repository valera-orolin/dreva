<?php

namespace App\Http\Controllers;

use App\Actions\SaveSurname;
use App\Http\Requests\DeleteSurnameRequest;
use App\Http\Requests\SaveSurnameRequest;
use App\Models\Parish;
use App\Models\Surname;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SurnameController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->validate(['q' => ['nullable', 'string', 'max:200']])['q'] ?? '';

        return Inertia::render('archive/Surnames', [
            'surnames' => Surname::query()->search($search)->alphabetical()->paginate(12)->withQueryString(),
            'search' => $search,
            'parishes' => Inertia::optional(fn () => Parish::query()->orderBy('name_be')->orderBy('id')->get()),
        ]);
    }

    public function show(Surname $surname): Response
    {
        return Inertia::render('archive/Surname', [
            'surname' => $surname->load('parishes'),
            'parishes' => Inertia::optional(fn () => Parish::query()->orderBy('name_be')->orderBy('id')->get()),
        ]);
    }

    public function store(SaveSurnameRequest $request, SaveSurname $save): RedirectResponse
    {
        return to_route('archive.surnames.show', $save->handle($request->validated()));
    }

    public function update(SaveSurnameRequest $request, Surname $surname, SaveSurname $save): RedirectResponse
    {
        $save->handle($request->validated(), $surname);

        return to_route('archive.surnames.show', $surname);
    }

    public function destroy(DeleteSurnameRequest $request, Surname $surname): RedirectResponse
    {
        DB::transaction(function () use ($surname): void {
            Surname::query()->lockForUpdate()->findOrFail($surname->id)->delete();
        });

        return to_route('archive.surnames.index');
    }
}
