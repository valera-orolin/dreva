<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveSettlementRequest;
use App\Models\Parish;
use App\Models\Settlement;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SettlementController extends Controller
{
    public function index(Request $request, Parish $parish): Response
    {
        $search = $request->validate(['q' => ['nullable', 'string', 'max:200']])['q'] ?? '';

        return Inertia::render('archive/Settlements', [
            'parish' => $parish,
            'settlements' => $parish->settlements()
                ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                    $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                    $query->whereLike('name_be', $pattern)->orWhereLike('settlement_type', $pattern)->orWhereLike('note', $pattern)
                        ->orWhereRaw("EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(alternative_names, '[]'::jsonb)) AS alternative WHERE alternative->>'name' ILIKE ?)", [$pattern]);
                }))
                ->withCount('materials')->orderByRaw('LOWER(name_be) COLLATE "be-x-icu"')->orderBy('id')->paginate(20)->withQueryString(),
            'search' => $search,
        ]);
    }

    public function show(Settlement $settlement): Response
    {
        $settlement->load('parish')->loadCount('materials');

        return Inertia::render('archive/Settlement', [
            'parish' => $settlement->parish,
            'settlement' => $settlement,
            'parishes' => Inertia::optional(fn () => Parish::query()->orderBy('name_be')->orderBy('id')->get()),
        ]);
    }

    public function export(Parish $parish): StreamedResponse
    {
        return response()->streamDownload(function () use ($parish): void {
            foreach ($parish->settlements()->select('name_be')->orderByRaw('LOWER(name_be) COLLATE "be-x-icu"')->orderBy('id')->cursor() as $settlement) {
                echo $settlement->name_be."\n";
            }
        }, "parish-{$parish->id}-settlements.txt", ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function store(SaveSettlementRequest $request, Parish $parish): RedirectResponse
    {
        abort_unless($request->integer('parish_id') === $parish->id, 404);
        $settlement = Settlement::query()->create($request->safe()->only([
            'name_be', 'parish_id', 'alternative_names', 'settlement_type', 'note',
        ]));

        return to_route('archive.settlements.show', $settlement);
    }

    public function update(SaveSettlementRequest $request, Settlement $settlement): RedirectResponse
    {
        DB::transaction(function () use ($request, $settlement): void {
            $current = Settlement::query()->lockForUpdate()->findOrFail($settlement->id);
            $current->fill($request->safe()->only(['name_be', 'parish_id', 'alternative_names', 'settlement_type', 'note']));
            if ($current->isDirty('parish_id') && $current->materials()->exists() && ! $request->boolean('confirm_impact')) {
                throw ValidationException::withMessages(['confirm_impact' => 'Пацвердзіце: змена парафіі змяняе даследчую прыналежнасць ўсіх рэвізскіх казак гэтага населенага пункта.']);
            }
            $current->save();
        });

        return to_route('archive.settlements.show', $settlement);
    }

    public function destroy(Settlement $settlement): RedirectResponse
    {
        if ($settlement->materials()->exists()) {
            throw ValidationException::withMessages(['general' => 'Населены пункт выкарыстоўваецца рэвізскімі казкамі. Яго можна рэдагаваць, але нельга выдаліць.']);
        }
        try {
            Settlement::query()->whereKey($settlement->id)->delete();
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503') {
                throw $exception;
            }
            throw ValidationException::withMessages(['general' => 'Населены пункт ужо выкарыстоўваецца. Выдаленне адхілена.']);
        }

        return to_route('archive.settlements.index', ['parish' => $settlement->parish_id]);
    }
}
