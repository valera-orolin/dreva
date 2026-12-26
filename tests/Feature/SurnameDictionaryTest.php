<?php

use App\Actions\SaveSurname;
use App\Models\ArchiveRecord;
use App\Models\Parish;
use App\Models\Surname;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->withoutVite();
    $this->actingAs(User::factory()->create());
});

test('global create and reopen retain all spellings and multiple memberships', function () {
    $parishes = Parish::factory()->count(2)->create();
    $data = ['name_be' => '  Кавальскі  ', 'name_ru' => 'Ковальский', 'name_pl' => 'Kowalski', 'alternative_names' => [['name' => 'Кавальскі-Воўк', 'language' => 'be'], ['name' => 'Kowalsky']], 'parish_ids' => $parishes->modelKeys()];

    $response = $this->post(route('archive.surnames.store'), $data);

    $surname = Surname::query()->sole();
    $response->assertRedirect(route('archive.surnames.show', $surname));
    expect($surname->name_be)->toBe('Кавальскі');
    expect($surname->alternative_names)->toBe($data['alternative_names']);
    expect($surname->parishes()->count())->toBe(2);
    $this->get(route('archive.surnames.show', $surname))->assertInertia(fn (Assert $page) => $page->component('archive/Surname')->where('surname.name_pl', 'Kowalski')->has('surname.parishes', 2)->has('surname.alternative_names', 2));
});

test('invalid spellings preserve existing values and memberships', function (mixed $primary, array $alternatives) {
    $surname = Surname::factory()->hasAttached(Parish::factory())->create(['name_be' => 'Кавальскі']);
    $before = $surname->fresh()->getAttributes();

    $this->patch(route('archive.surnames.update', $surname), ['name_be' => $primary, 'alternative_names' => $alternatives, 'parish_ids' => []])->assertSessionHasErrors();

    expect($surname->fresh()->getAttributes())->toBe($before);
    expect($surname->parishes()->count())->toBe(1);
})->with([
    'all blank despite alternatives' => ['  ', [['name' => 'Кавальскі']]],
    'line break in primary' => ["Кавальскі\nВоўк", []],
    'line break in alternative' => ['Кавальскі', [['name' => "А\rБ"]]],
    'malformed primary' => [['unexpected'], []],
    'numeric primary' => [12, []],
    'malformed alternatives' => ['Кавальскі', ['unexpected']],
]);

test('same-language normalized duplicates fail but self edits and cross-language matches succeed', function (string $language) {
    $field = 'name_'.$language;
    $surname = Surname::factory()->create(['name_be' => null, $field => 'Кавальскі']);
    $payload = [$field => '  КАВАЛЬСКІ  ', 'alternative_names' => []];

    $this->post(route('archive.surnames.store'), $payload)->assertSessionHasErrors($field);
    $this->patch(route('archive.surnames.update', $surname), $payload)->assertSessionHasNoErrors();
    $other = $language === 'be' ? 'ru' : 'be';
    $this->post(route('archive.surnames.store'), ['name_'.$other => 'Кавальскі', 'alternative_names' => []])->assertSessionHasNoErrors();

    $this->assertDatabaseCount('surnames', 2);
})->with(['be', 'ru', 'pl']);

test('database prevents duplicates even when request validation is bypassed', function (string $language) {
    Surname::factory()->create(['name_'.$language => 'Кавальскі']);

    expect(fn () => DB::transaction(fn () => Surname::factory()->create(['name_'.$language => "\u{2003}КАВАЛЬСКІ\u{2003}"])))->toThrow(QueryException::class);
})->with(['be', 'ru', 'pl']);

test('a duplicate spelling still reports the correct language after the unique index is renamed', function (string $language) {
    $field = 'name_'.$language;
    Surname::factory()->create([$field => 'Кавальскі']);
    $parish = Parish::factory()->create();
    DB::statement('ALTER INDEX surnames_normalized_'.$language.'_unique RENAME TO renamed_surname_spelling_index');

    expect(fn () => app(SaveSurname::class)->handle([$field => 'КАВАЛЬСКІ', 'alternative_names' => []], parishId: $parish->id))
        ->toThrow(function (ValidationException $exception) use ($field): void {
            expect($exception->errors())->toHaveKeys([$field])->toHaveCount(1);
        });

    $this->assertDatabaseCount('surnames', 1);
    $this->assertDatabaseCount('parish_surname', 0);
})->with(['be', 'ru', 'pl']);

test('parish creation attaches once and shared editing preserves every membership', function () {
    $parish = Parish::factory()->create();
    $other = Parish::factory()->create();
    $this->post(route('archive.parish-surnames.store', $parish), ['name_be' => 'Кавальскі', 'alternative_names' => []])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('archive.parish-surnames.index', $parish));
    $surname = Surname::query()->sole();
    $this->post(route('archive.parish-surnames.attach', $parish), ['surname_id' => $surname->id])->assertSessionHasNoErrors();
    $this->post(route('archive.parish-surnames.attach', $other), ['surname_id' => $surname->id])->assertSessionHasNoErrors();

    $this->patch(route('archive.parish-surnames.update', [$parish, $surname]), ['name_pl' => 'Kowalski', 'alternative_names' => [], 'parish_ids' => []])->assertSessionHasNoErrors();

    expect($surname->fresh()->name_be)->toBeNull();
    expect($surname->fresh()->name_pl)->toBe('Kowalski');
    expect($surname->parishes()->count())->toBe(2);
    $this->get(route('archive.parish-surnames.show', [$other, $surname]))->assertInertia(fn (Assert $page) => $page->where('surname.name_pl', 'Kowalski'));
});

test('global membership editing replaces selected links atomically', function () {
    $surname = Surname::factory()->hasAttached(Parish::factory())->create();
    $other = Parish::factory()->create();
    $this->patch(route('archive.surnames.update', $surname), ['name_be' => $surname->name_be, 'alternative_names' => [], 'parish_ids' => [$other->id]])->assertSessionHasNoErrors();
    expect($surname->parishes()->pluck('parishes.id')->all())->toBe([$other->id]);

    $this->patch(route('archive.surnames.update', $surname), ['name_be' => 'Changed', 'alternative_names' => [], 'parish_ids' => [999999]])->assertSessionHasErrors('parish_ids.0');
    expect($surname->fresh()->name_be)->not->toBe('Changed');
    expect($surname->parishes()->pluck('parishes.id')->all())->toBe([$other->id]);
});

test('failed membership insert rolls back surname creation and shared edit', function () {
    $surname = Surname::factory()->create(['name_be' => 'Кавальскі']);
    foreach ([null, $surname] as $entry) {
        expect(fn () => app(SaveSurname::class)->handle(['name_be' => 'Змена', 'alternative_names' => [], 'parish_ids' => [999999]], $entry?->id))->toThrow(QueryException::class);
    }
    $this->assertDatabaseCount('surnames', 1);
    expect($surname->fresh()->name_be)->toBe('Кавальскі');
    $this->assertDatabaseCount('parish_surname', 0);
});

test('catalogue and parish searches include every spelling before pagination', function () {
    $parish = Parish::factory()->create();
    Surname::factory()->count(13)->hasAttached($parish)->create();
    $surname = Surname::factory()->hasAttached($parish)->create(['name_be' => 'Яворскі', 'name_ru' => 'Яворский', 'name_pl' => 'Jaworski', 'alternative_names' => [['name' => 'Яворовіч']]]);
    Surname::factory()->create(['name_be' => 'Іншая парафія']);

    foreach (['Яворскі', 'Яворский', 'Jaworski', 'яВОРОвіч'] as $query) {
        $this->get(route('archive.surnames.index', ['q' => $query]))->assertInertia(fn (Assert $page) => $page->where('surnames.total', 1)->where('surnames.data.0.id', $surname->id));
        $this->get(route('archive.parish-surnames.index', [$parish, 'q' => $query]))->assertInertia(fn (Assert $page) => $page->where('surnames.total', 1)->where('surnames.data.0.id', $surname->id));
    }
    $this->get(route('archive.parish-surnames.index', [$parish, 'dictionary_q' => '']))->assertInertia(fn (Assert $page) => $page->where('dictionary', null));
    $this->get(route('archive.parish-surnames.index', $parish))->assertInertia(fn (Assert $page) => $page->where('surnames.total', 14)->has('surnames.data', 12));
    $this->get(route('archive.surnames.index'))->assertInertia(fn (Assert $page) => $page->where('surnames.total', 15)->has('surnames.data', 12));
    $this->get(route('archive.parish-surnames.index', [$parish, 'dictionary_q' => 'Іншая']))->assertInertia(fn (Assert $page) => $page->where('dictionary.total', 1));
    $this->get(route('archive.parish-surnames.index', [$parish, 'q' => '%']))->assertInertia(fn (Assert $page) => $page->where('surnames.total', 0));
});

test('parish detach and confirmed global deletion leave unrelated archive data intact', function () {
    $record = ArchiveRecord::factory()->create();
    $parishes = Parish::factory()->count(2)->create();
    $surname = Surname::factory()->hasAttached($parishes)->create();
    $other = Surname::factory()->hasAttached($parishes->first())->create();

    $this->delete(route('archive.surnames.destroy', $surname))->assertSessionHasErrors('confirmed');
    $this->delete(route('archive.parish-surnames.destroy', [$parishes->first(), $surname]), ['confirmed' => true])->assertSessionHasNoErrors();
    $this->assertModelExists($surname);
    expect($surname->parishes()->pluck('parishes.id')->all())->toBe([$parishes->last()->id]);
    $this->delete(route('archive.surnames.destroy', $surname), ['confirmed' => true])->assertRedirect(route('archive.surnames.index'));

    $this->assertModelMissing($surname);
    $this->assertModelExists($other);
    $this->assertModelExists($record);
    expect($other->parishes()->count())->toBe(1);
    $this->assertDatabaseCount('parish_surname', 1);
});

test('deleting an unused parish detaches dictionary entries without deleting them', function () {
    $parish = Parish::factory()->create();
    $surname = Surname::factory()->hasAttached($parish)->create();

    $this->delete(route('archive.parishes.destroy', $parish))->assertSessionHasNoErrors();

    $this->assertModelMissing($parish);
    $this->assertModelExists($surname);
    $this->assertDatabaseCount('parish_surname', 0);
});

test('export contains all selected primary spellings and skips missing translations', function (string $language, string $expected) {
    $parish = Parish::factory()->create();
    Surname::factory()->hasAttached($parish)->create(['name_be' => 'Кавальскі', 'name_ru' => 'Ковальский', 'name_pl' => 'Kowalski', 'alternative_names' => [['name' => 'NOT_EXPORTED']]]);
    Surname::factory()->hasAttached($parish)->create(['name_be' => 'Воўк', 'name_ru' => null, 'name_pl' => null]);
    Surname::factory()->create(['name_be' => 'UNLINKED']);
    $this->expectsDatabaseQueryCount(2);

    $response = $this->get(route('archive.parish-surnames.export', [$parish, 'language' => $language, 'q' => 'no match', 'page' => 999]));

    $response->assertDownload("parish-{$parish->id}-surnames-{$language}.txt")->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    expect($response->streamedContent())->toBe($expected);
})->with(['be' => ['be', "Воўк\nКавальскі\n"], 'ru' => ['ru', "Ковальский\n"], 'pl' => ['pl', "Kowalski\n"]]);

test('empty parish exports empty text and invalid language is rejected', function () {
    $parish = Parish::factory()->create();

    expect($this->get(route('archive.parish-surnames.export', [$parish, 'language' => 'be']))->streamedContent())->toBe('');
    $this->get(route('archive.parish-surnames.export', [$parish, 'language' => 'en']))->assertSessionHasErrors('language');
});

test('export joins one to three chosen spellings in selection order', function (array $languages, string $expected) {
    $parish = Parish::factory()->create();
    Surname::factory()->hasAttached($parish)->create(['name_be' => 'Кавальскі', 'name_ru' => 'Ковальский', 'name_pl' => 'Kowalski', 'alternative_names' => [['name' => 'NOT_EXPORTED']]]);
    Surname::factory()->hasAttached($parish)->create(['name_be' => 'Воўк', 'name_ru' => null, 'name_pl' => 'Wilk']);
    Surname::factory()->hasAttached($parish)->create(['name_be' => null, 'name_ru' => 'Лис', 'name_pl' => null]);
    Surname::factory()->create(['name_be' => 'UNLINKED']);

    $response = $this->get(route('archive.parish-surnames.export', [$parish, 'languages' => $languages, 'q' => 'no match', 'page' => 999]));

    $response->assertDownload('parish-'.$parish->id.'-surnames-'.implode('-', $languages).'.txt')
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    expect($response->streamedContent())->toBe($expected);
})->with([
    'one language' => [['be'], "Воўк\nКавальскі\n"],
    'two languages Polish first' => [['pl', 'be'], "Wilk Воўк\nKowalski Кавальскі\n"],
    'three languages Russian first' => [['ru', 'pl', 'be'], "Wilk Воўк\nКовальский Kowalski Кавальскі\nЛис\n"],
    'different order' => [['be', 'pl', 'ru'], "Воўк Wilk\nКавальскі Kowalski Ковальский\nЛис\n"],
]);

test('export rejects invalid language selections', function (mixed $languages, string $error) {
    $parish = Parish::factory()->create();

    $this->get(route('archive.parish-surnames.export', [$parish, 'languages' => $languages]))
        ->assertSessionHasErrors($error);
})->with([
    'empty' => [[], 'languages'],
    'not a list' => ['be', 'languages'],
    'unknown language' => [['be', 'en'], 'languages.1'],
    'repeated language' => [['be', 'be'], 'languages.0'],
    'more than three' => [['be', 'ru', 'pl', 'be'], 'languages'],
    'blank optional slot sent directly' => [['be', ''], 'languages.1'],
    'associative list' => [['first' => 'be'], 'languages'],
]);

test('nested reads mutations and missing resources return 404', function () {
    $parish = Parish::factory()->create();
    $surname = Surname::factory()->hasAttached(Parish::factory())->create();
    foreach (['get', 'patch', 'delete'] as $method) {
        $this->{$method}(route('archive.parish-surnames.'.match ($method) {
            'get' => 'show', 'patch' => 'update', 'delete' => 'destroy'
        }, [$parish, $surname]), ['name_be' => 'Injected', 'alternative_names' => [], 'confirmed' => true])->assertNotFound();
    }
    $this->get(route('archive.surnames.show', 999999))->assertNotFound();
    $this->get(route('archive.parish-surnames.export', [999999, 'language' => 'be']))->assertNotFound();
    $this->post(route('archive.parish-surnames.attach', 999999), ['surname_id' => $surname->id])->assertNotFound();
    $this->post(route('archive.parish-surnames.attach', $parish), ['surname_id' => 999999])->assertSessionHasErrors('surname_id');
    $this->assertDatabaseCount('parish_surname', 1);
    expect($surname->fresh()->name_be)->not->toBe('Injected');
});

test('failed deletion rolls back dictionary and membership changes', function (bool $global) {
    $parishes = Parish::factory()->count(2)->create();
    $surname = Surname::factory()->hasAttached($parishes)->create();
    DB::unprepared("CREATE FUNCTION reject_surname_deletion() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'Deliberate deletion failure'; END; \$\$");
    $table = $global ? 'surnames' : 'parish_surname';
    DB::unprepared("CREATE TRIGGER zz_reject_deletion AFTER DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION reject_surname_deletion()");

    $url = $global ? route('archive.surnames.destroy', $surname) : route('archive.parish-surnames.destroy', [$parishes->first(), $surname]);
    $this->delete($url, ['confirmed' => true])->assertServerError();

    $this->assertModelExists($surname);
    expect($surname->parishes()->count())->toBe(2);
})->with(['global' => true, 'parish detach' => false]);

test('shared edit cannot restore a membership removed since its initial read', function () {
    $parish = Parish::factory()->create();
    $surname = Surname::factory()->hasAttached($parish)->create(['name_be' => 'Кавальскі']);
    $surname->parishes()->detach($parish->id);

    expect(fn () => app(SaveSurname::class)->handle(['name_be' => 'Змена', 'alternative_names' => []], $surname->id, $parish->id))->toThrow(HttpException::class);

    expect($surname->fresh()->name_be)->toBe('Кавальскі');
    $this->assertDatabaseCount('parish_surname', 0);
});

test('all surname lists and exports use Belarusian alphabetical order with language fallbacks', function () {
    $parish = Parish::factory()->create();
    $surnames = Surname::factory()->count(8)->hasAttached($parish)->sequence(
        ['name_be' => 'Яворскі', 'name_ru' => 'Адамов'],
        ['name_be' => null, 'name_ru' => 'Жукоў', 'name_pl' => 'Abacki'],
        ['name_be' => 'Ельскі', 'name_ru' => 'Ельский'],
        ['name_be' => 'Ўласік', 'name_ru' => 'Уласик'],
        ['name_be' => 'Ёлкін', 'name_ru' => 'Ёлкин'],
        ['name_be' => 'Фёдараў', 'name_ru' => 'Федоров'],
        ['name_be' => 'Урбан', 'name_ru' => 'Урбан'],
        ['name_be' => null, 'name_ru' => null, 'name_pl' => 'Zalewski'],
    )->create(['alternative_names' => [['name' => 'Сартаванне']]]);
    $expectedIds = array_map(fn (int $position): int => $surnames[$position]->id, [2, 4, 1, 6, 3, 5, 0, 7]);

    $this->get(route('archive.surnames.index'))->assertInertia(fn (Assert $page) => $page
        ->where('surnames.data', fn ($rows) => collect($rows)->pluck('id')->all() === $expectedIds));
    $this->get(route('archive.parish-surnames.index', [$parish, 'dictionary_q' => '']))->assertInertia(fn (Assert $page) => $page
        ->where('surnames.data', fn ($rows) => collect($rows)->pluck('id')->all() === $expectedIds)
        ->where('dictionary', null));
    $otherParish = Parish::factory()->create();
    $this->get(route('archive.parish-surnames.index', [$otherParish, 'dictionary_q' => 'Сартаванне']))->assertInertia(fn (Assert $page) => $page
        ->where('dictionary.data', fn ($rows) => collect($rows)->pluck('id')->all() === $expectedIds));
    $export = $this->get(route('archive.parish-surnames.export', [$parish, 'language' => 'ru']));

    expect($export->streamedContent())->toBe("Ельский\nЁлкин\nЖукоў\nУрбан\nУласик\nФедоров\nАдамов\n");
});

test('dictionary selection stays hidden until a nonblank search is submitted', function (array $query) {
    $parish = Parish::factory()->create();
    Surname::factory()->create();

    $this->get(route('archive.parish-surnames.index', [$parish, ...$query]))
        ->assertInertia(fn (Assert $page) => $page->where('dictionary', null));
})->with([
    'no search' => [[]],
    'empty search' => [['dictionary_q' => '']],
    'whitespace search' => [['dictionary_q' => '   ']],
]);

test('dictionary search excludes current parish memberships before pagination', function () {
    $parish = Parish::factory()->create();
    Surname::factory()->count(13)->hasAttached($parish)->sequence(fn ($sequence) => ['name_be' => 'Кавальскі '.$sequence->index])->create();
    $available = Surname::factory()->hasAttached(Parish::factory())->create(['name_be' => 'Кавальскі іншы']);

    $this->get(route('archive.parish-surnames.index', [$parish, 'dictionary_q' => 'Кавальскі']))
        ->assertInertia(fn (Assert $page) => $page->where('dictionary.total', 1)->where('dictionary.data.0.id', $available->id));
    $this->post(route('archive.parish-surnames.attach', $parish), ['surname_id' => $available->id])->assertSessionHasNoErrors();
    $this->get(route('archive.parish-surnames.index', [$parish, 'dictionary_q' => 'Кавальскі']))
        ->assertInertia(fn (Assert $page) => $page->where('dictionary.total', 0)->has('dictionary.data', 0));
});
