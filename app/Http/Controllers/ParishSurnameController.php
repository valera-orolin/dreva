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
    public function index(Request $request, int $parish, ReadParish $parishes, ReadSurnames $surnames): Response
    {
        $parishDetails = $parishes->show($parish);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:200'], 'dictionary_q' => ['nullable', 'string', 'max:200']]);
        $search = $data['q'] ?? '';
        $dictionarySearch = trim($data['dictionary_q'] ?? '');

        return Inertia::render('archive/ParishSurnames', [
            'parish' => $parishDetails,
            ...$surnames->inParish($parishDetails, $search, $dictionarySearch),
            'search' => $search,
            'dictionarySearch' => $dictionarySearch,
        ]);
    }

    public function show(int $parish, int $surname, ReadSurnames $surnames): Response
    {
        return Inertia::render('archive/Surname', $surnames->showInParish($parish, $surname));
    }

    public function store(SaveSurnameRequest $request, Parish $parish, SaveSurname $save): RedirectResponse
    {
        $save->handle($request->validated(), parishId: $parish->id);

        return to_route('archive.parish-surnames.index', $parish);
    }

    public function update(SaveSurnameRequest $request, Parish $parish, Surname $surname, SaveSurname $save): RedirectResponse
    {
        $save->handle($request->validated(), $surname->id, $parish->id);

        return to_route('archive.parish-surnames.show', [$parish, $surname]);
    }

    public function attach(AttachSurnameRequest $request, Parish $parish, ManageSurnameMembership $memberships): RedirectResponse
    {
        $memberships->attach($parish->id, $request->integer('surname_id'));

        return to_route('archive.parish-surnames.index', $parish);
    }

    public function destroy(DeleteSurnameRequest $request, Parish $parish, Surname $surname, ManageSurnameMembership $memberships): RedirectResponse
    {
        $memberships->detach($parish->id, $surname->id);

        return to_route('archive.parish-surnames.index', $parish);
    }

    public function export(Request $request, int $parish, ReadParish $parishes, ReadSurnames $surnames): StreamedResponse
    {
        $parishDetails = $parishes->show($parish);
        $data = $request->validate([
            'language' => ['required_without:languages', Rule::in(['be', 'ru', 'pl'])],
            'languages' => ['required_without:language', 'array', 'list', 'min:1', 'max:3'],
            'languages.*' => ['required', 'string', 'distinct', Rule::in(['be', 'ru', 'pl'])],
        ]);
        $languages = $data['languages'] ?? [$data['language']];
        $languageSuffix = implode('-', $languages);

        return response()->streamDownload(function () use ($parishDetails, $languages, $surnames): void {
            foreach ($surnames->export($parishDetails, $languages) as $line) {
                echo $line."\n";
            }
        }, "parish-{$parish}-surnames-{$languageSuffix}.txt", ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
