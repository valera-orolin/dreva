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
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ParishSurnameController extends Controller
{
    public function index(Request $request, Parish $parish): Response
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:200'], 'dictionary_q' => ['nullable', 'string', 'max:200']]);
        $dictionarySearch = trim($data['dictionary_q'] ?? '');

        return Inertia::render('archive/ParishSurnames', [
            'parish' => $parish,
            'surnames' => $parish->surnames()->search($data['q'] ?? '')->alphabetical()->paginate(12)->withQueryString(),
            'search' => $data['q'] ?? '',
            'dictionarySearch' => $dictionarySearch,
            'dictionary' => $dictionarySearch !== '' ? Surname::query()
                ->whereDoesntHave('parishes', fn ($query) => $query->whereKey($parish->id))
                ->search($dictionarySearch)->alphabetical()->paginate(12, ['*'], 'dictionary_page')->withQueryString() : null,
        ]);
    }

    public function show(Parish $parish, Surname $surname): Response
    {
        abort_unless($parish->surnames()->whereKey($surname->id)->exists(), 404);

        return Inertia::render('archive/Surname', ['parish' => $parish, 'surname' => $surname->load('parishes')]);
    }

    public function store(SaveSurnameRequest $request, Parish $parish, SaveSurname $save): RedirectResponse
    {
        $save->handle($request->validated(), parish: $parish);

        return to_route('archive.parish-surnames.index', $parish);
    }

    public function update(SaveSurnameRequest $request, Parish $parish, Surname $surname, SaveSurname $save): RedirectResponse
    {
        abort_unless($parish->surnames()->whereKey($surname->id)->exists(), 404);
        $save->handle($request->validated(), $surname, $parish);

        return to_route('archive.parish-surnames.show', [$parish, $surname]);
    }

    public function attach(Request $request, Parish $parish): RedirectResponse
    {
        $data = $request->validate(['surname_id' => ['required', 'integer', Rule::exists('surnames', 'id')]]);
        DB::transaction(function () use ($data, $parish): void {
            $surname = Surname::query()->lockForUpdate()->findOrFail((int) $data['surname_id']);
            $surname->parishes()->syncWithoutDetaching([$parish->id]);
        });

        return to_route('archive.parish-surnames.index', $parish);
    }

    public function destroy(DeleteSurnameRequest $request, Parish $parish, Surname $surname): RedirectResponse
    {
        DB::transaction(function () use ($parish, $surname): void {
            $surname = Surname::query()->lockForUpdate()->findOrFail($surname->id);
            abort_unless($surname->parishes()->whereKey($parish->id)->exists(), 404);
            $surname->parishes()->detach($parish->id);
        });

        return to_route('archive.parish-surnames.index', $parish);
    }

    public function export(Request $request, Parish $parish): StreamedResponse
    {
        $data = $request->validate([
            'language' => ['required_without:languages', Rule::in(['be', 'ru', 'pl'])],
            'languages' => ['required_without:language', 'array', 'list', 'min:1', 'max:3'],
            'languages.*' => ['required', 'string', 'distinct', Rule::in(['be', 'ru', 'pl'])],
        ]);
        $languages = $data['languages'] ?? [$data['language']];
        $languageSuffix = implode('-', $languages);

        return response()->streamDownload(function () use ($parish, $languages): void {
            foreach ($parish->surnames()->alphabetical()->cursor() as $surname) {
                $spellings = [];
                foreach ($languages as $language) {
                    $spelling = $surname->{'name_'.$language};
                    if ($spelling !== null) {
                        $spellings[] = $spelling;
                    }
                }
                if ($spellings !== []) {
                    echo implode(' ', $spellings)."\n";
                }
            }
        }, "parish-{$parish->id}-surnames-{$languageSuffix}.txt", ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
