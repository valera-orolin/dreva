<?php

namespace App\Http\Controllers;

use App\Actions\ManageSurnameMembership;
use App\Actions\ReadParish;
use App\Actions\ReadSurnames;
use App\Actions\SaveSurname;
use App\Http\Requests\AttachSurnameRequest;
use App\Http\Requests\DeleteSurnameRequest;
use App\Http\Requests\SaveSurnameRequest;
use App\Models\Parish;
use App\Models\Surname;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ParishSurnameController extends Controller
{
    public function index(Request $request, int $parishId, ReadParish $readParish, ReadSurnames $readSurnames): Response
    {
        $parish = $readParish->loadParish($parishId);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:200'], 'dictionary_q' => ['nullable', 'string', 'max:200']]);
        $search = $data['q'] ?? '';
        $dictionarySearch = trim($data['dictionary_q'] ?? '');

        return Inertia::render('archive/ParishSurnames', [
            'parish' => $parish,
            ...$readSurnames->searchParishSurnamesWithOptionalDictionaryResults($parish, $search, $dictionarySearch),
            'search' => $search,
            'dictionarySearch' => $dictionarySearch,
        ]);
    }

    public function show(int $parishId, int $surnameId, ReadSurnames $readSurnames): Response
    {
        return Inertia::render('archive/Surname', $readSurnames->loadParishSurnameDetails($parishId, $surnameId));
    }

    public function store(SaveSurnameRequest $request, Parish $parish, SaveSurname $saveSurname): RedirectResponse
    {
        $saveSurname->handle($request->validated(), parishId: $parish->id);

        return to_route('archive.parish-surnames.index', $parish);
    }

    public function update(SaveSurnameRequest $request, Parish $parish, Surname $surname, SaveSurname $saveSurname): RedirectResponse
    {
        $saveSurname->handle($request->validated(), $surname->id, $parish->id);

        return to_route('archive.parish-surnames.show', [$parish, $surname]);
    }

    public function attach(AttachSurnameRequest $request, Parish $parish, ManageSurnameMembership $manageSurnameMembership): RedirectResponse
    {
        $manageSurnameMembership->attachSurnameToParish($parish->id, $request->integer('surname_id'));

        return to_route('archive.parish-surnames.index', $parish);
    }

    public function destroy(DeleteSurnameRequest $request, Parish $parish, Surname $surname, ManageSurnameMembership $manageSurnameMembership): RedirectResponse
    {
        $manageSurnameMembership->detachSurnameFromParish($parish->id, $surname->id);

        return to_route('archive.parish-surnames.index', $parish);
    }

    public function export(Request $request, int $parishId, ReadParish $readParish, ReadSurnames $readSurnames): StreamedResponse
    {
        $parish = $readParish->loadParish($parishId);
        $data = $request->validate([
            'language' => ['required_without:languages', Rule::in(['be', 'ru', 'pl'])],
            'languages' => ['required_without:language', 'array', 'list', 'min:1', 'max:3'],
            'languages.*' => ['required', 'string', 'distinct', Rule::in(['be', 'ru', 'pl'])],
        ]);
        $languages = $data['languages'] ?? [$data['language']];
        $languageSuffix = implode('-', $languages);

        return response()->streamDownload(function () use ($parish, $languages, $readSurnames): void {
            foreach ($readSurnames->exportParishSpellings($parish, $languages) as $line) {
                echo $line."\n";
            }
        }, "parish-{$parishId}-surnames-{$languageSuffix}.txt", ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
