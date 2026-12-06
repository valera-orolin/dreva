<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveParishRequest;
use App\Models\ArchiveRecord;
use App\Models\Parish;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ParishController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->validate(['q' => ['nullable', 'string', 'max:200']])['q'] ?? '';

        return Inertia::render('archive/Parishes', [
            'parishes' => Parish::query()->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                $query->whereLike('name_be', $pattern)->orWhereLike('note', $pattern)
                    ->orWhereRaw("EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(confessions, '[]'::jsonb)) AS entry WHERE entry->>'confession' ILIKE ?)", [$pattern])
                    ->orWhereRaw("EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(alternative_names, '[]'::jsonb)) AS alternative WHERE alternative->>'name' ILIKE ?)", [$pattern]);
            }))->orderBy('name_be')->orderBy('id')->paginate(12)->withQueryString(),
            'search' => $search,
        ]);
    }

    public function show(Parish $parish): Response
    {
        return Inertia::render('archive/Parish', ['parish' => $parish]);
    }

    public function books(Request $request, Parish $parish): Response
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:4', 'regex:/^[0-9]*$/'],
            'act_q' => ['nullable', 'string', 'max:255'],
        ]);
        $search = $validated['q'] ?? '';
        $actSearch = trim($validated['act_q'] ?? '');

        return Inertia::render('archive/Books', [
            'parish' => $parish,
            'books' => $parish->books()->when($search !== '', fn ($query) => $query->whereRaw('CAST(year AS TEXT) LIKE ?', ['%'.$search.'%']))->withCount('records')->orderBy('year')->orderBy('id')->paginate(12)->withQueryString(),
            'search' => $search,
            'actSearch' => $actSearch,
            'acts' => $actSearch === '' ? null : ArchiveRecord::query()
                ->whereHas('book', fn ($query) => $query->where('parish_id', $parish->id))
                ->searchText($actSearch)
                ->with('book')->orderBy('metric_book_id')->orderBy('id')
                ->paginate(20, ['*'], 'acts_page')->withQueryString(),
            'parishes' => Inertia::optional(fn () => Parish::query()->orderBy('name_be')->orderBy('id')->get()),
        ]);
    }

    public function store(SaveParishRequest $request): RedirectResponse
    {
        $parish = Parish::query()->create($request->validated());

        return to_route('archive.parishes.show', $parish);
    }

    public function update(SaveParishRequest $request, Parish $parish): RedirectResponse
    {
        $parish->update($request->validated());

        return to_route('archive.parishes.show', $parish);
    }

    public function destroy(Parish $parish): RedirectResponse
    {
        if ($parish->books()->exists() || $parish->settlements()->exists()) {
            throw ValidationException::withMessages(['general' => 'Парафія выкарыстоўваецца. Яе можна рэдагаваць, але нельга выдаліць.']);
        }
        try {
            Parish::query()->whereKey($parish->id)->delete();
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503') {
                throw $exception;
            }
            throw ValidationException::withMessages(['general' => 'Парафія ўжо выкарыстоўваецца. Выдаленне адхілена.']);
        }

        return to_route('archive.parishes.index');
    }
}
