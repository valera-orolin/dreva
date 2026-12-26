<?php

use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\RevisionMaterial;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

beforeEach(function () {
    $this->withoutVite();
});

/** @return array<string, mixed> */
function metricRecordPayload(MetricBook $book, array $overrides = []): array
{
    return array_replace(['metric_book_id' => $book->id, 'record_kind' => 'BirthBaptism', 'texts' => ['transcription' => 'Тэставы поўны акт'], 'dates' => [], 'citation' => null, 'note' => null], $overrides);
}

function createMetricRecordThroughHttp(TestCase $test, MetricBook $book, array $overrides = []): ArchiveRecord
{
    $test->post(route('archive.records.store', $book), metricRecordPayload($book, $overrides))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('archive.books.show', $book));

    return ArchiveRecord::orderByDesc('id')->firstOrFail();
}

test('each metric type accepts one complete act with any initial text variant', function (string $kind, string $variant) {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());
    $text = "  Исторіческій тэкст\n\nСведкі і хросныя.\n  ";
    $citation = '  НГАБ 136-13-1192, арк. 58 аб.–59  ';
    $record = createMetricRecordThroughHttp($this, $book, ['record_kind' => $kind, 'texts' => [$variant => $text], 'citation' => $citation]);
    expect($record->texts)->toBe([$variant => $text]);
    expect($record->citation)->toBe($citation);
    expect($record->dates)->toEqual([]);
    expect($record->getAttributes())->not->toHaveKeys(['version']);
    $this->get(route('archive.records.show', [$book, $record]))->assertInertia(fn (Assert $page) => $page->where("record.texts.$variant", $text)->where('record.citation', $citation));
})->with([
    'birth transcription' => ['BirthBaptism', 'transcription'],
    'marriage translation' => ['Marriage', 'translation'],
    'death translation' => ['DeathBurial', 'translation'],
]);

test('saving requires a book metric kind and at least one nonblank text', function (array $invalid, string $field) {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create())->post(route('archive.records.store', $book), metricRecordPayload($book, $invalid))->assertSessionHasErrors($field);
    $this->assertDatabaseEmpty('archive_records');
})->with([
    'missing book' => [['metric_book_id' => null], 'metric_book_id'],
    'second source' => [['revision_material_id' => 1], 'revision_material_id'],
    'missing kind' => [['record_kind' => null], 'record_kind'],
    'revision is not metric' => [['record_kind' => 'RevisionHousehold'], 'record_kind'],
    'blank variants' => [['texts' => ['transcription' => " \n ", 'translation' => '']], 'texts'],
    'unknown variant' => [['texts' => ['unknown' => 'Тэкст']], 'texts'],
]);

test('partial event dates preserve unknown components and separate event meanings', function () {
    $book = MetricBook::factory()->create(['year' => 1815]);
    $this->actingAs(User::factory()->create());
    $dates = [['event' => 'Birth', 'year' => null, 'month' => 6, 'day' => null], ['event' => 'Baptism', 'year' => 1815, 'month' => null, 'day' => 22], ['event' => 'Unspecified', 'year' => null, 'month' => null, 'day' => 7]];
    $record = createMetricRecordThroughHttp($this, $book, ['dates' => $dates]);
    expect($record->dates)->toEqual($dates);
});

test('saving skips empty dates and retains each partial date in order', function () {
    $book = MetricBook::factory()->create(['year' => 1815]);
    $this->actingAs(User::factory()->create());
    $knownDates = [
        ['event' => 'Birth', 'year' => 1814, 'month' => null, 'day' => null],
        ['event' => 'Baptism', 'year' => null, 'month' => 6, 'day' => null],
        ['event' => 'Unspecified', 'year' => null, 'month' => null, 'day' => 22],
    ];

    $record = createMetricRecordThroughHttp($this, $book, ['dates' => [
        ['event' => 'Birth', 'year' => null, 'month' => null, 'day' => null],
        $knownDates[0],
        ['event' => 'Baptism', 'year' => '', 'month' => '', 'day' => ''],
        $knownDates[1],
        $knownDates[2],
    ]]);

    expect($record->dates)->toEqual($knownDates);
    $this->get(route('archive.records.show', [$book, $record]))
        ->assertInertia(fn (Assert $page) => $page->where('record.dates', $knownDates));
});

test('an empty date row saves no date on create or when clearing an existing date', function () {
    $book = MetricBook::factory()->create(['year' => 1815]);
    $this->actingAs(User::factory()->create());
    $emptyDates = [['event' => 'Birth', 'year' => null, 'month' => null, 'day' => null]];
    $undated = createMetricRecordThroughHttp($this, $book, ['dates' => $emptyDates]);
    expect($undated->dates)->toBe([]);
    $dated = createMetricRecordThroughHttp($this, $book, [
        'texts' => ['translation' => 'Іншы акт з вядомым годам'],
        'dates' => [['event' => 'Birth', 'year' => 1814, 'month' => null, 'day' => null]],
    ]);

    $this->patch(route('archive.records.update', [$book, $dated]), metricRecordPayload($book, [
        'texts' => $dated->texts,
        'dates' => $emptyDates,
    ]))->assertSessionHasNoErrors()
        ->assertRedirect(route('archive.records.show', [$book, $dated]));

    expect($dated->fresh()->dates)->toBe([]);
});

test('impossible known date components fail without creating an act', function (array $date) {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create())->post(route('archive.records.store', $book), metricRecordPayload($book, ['dates' => [$date]]))->assertSessionHasErrors();
    $this->assertDatabaseEmpty('archive_records');
})->with([
    'month thirteen' => [['event' => 'Unspecified', 'year' => null, 'month' => 13, 'day' => null]],
    'day zero' => [['event' => 'Unspecified', 'year' => null, 'month' => null, 'day' => 0]],
    'april thirty one' => [['event' => 'Death', 'year' => null, 'month' => 4, 'day' => 31]],
    'non leap february' => [['event' => 'Birth', 'year' => 1815, 'month' => 2, 'day' => 29]],
    'invalid event' => [['event' => 'Invented', 'year' => null, 'month' => null, 'day' => null]],
]);

test('later variants and citations replace the same record without retaining earlier states', function () {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createMetricRecordThroughHttp($this, $book, ['citation' => 'Першы шыфр']);
    $neighbor = createMetricRecordThroughHttp($this, $book, ['texts' => ['translation' => 'Суседні акт'], 'citation' => 'Суседні шыфр']);
    $this->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($book, ['texts' => ['transcription' => 'Тэставы поўны акт', 'translation' => 'Першы пераклад'], 'citation' => 'Новы шыфр']))->assertSessionHasNoErrors();
    $this->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($book, ['texts' => ['translation' => 'Выпраўлены пераклад'], 'citation' => '  ']))->assertSessionHasNoErrors();
    $record->refresh();
    expect($record->texts)->toBe(['translation' => 'Выпраўлены пераклад']);
    expect($record->citation)->toBeNull();
    expect($neighbor->fresh()->citation)->toBe('Суседні шыфр');
    $this->assertDatabaseCount('archive_records', 2);
    $this->get(route('archive.records.show', [$book, $record]))->assertInertia(fn (Assert $page) => $page
        ->where('record.texts', ['translation' => 'Выпраўлены пераклад'])
        ->missing('record.version')->missing('revisions'));
    $this->get("/archive/books/{$book->id}/records/{$record->id}/history")->assertNotFound();
});

test('an existing act cannot have all text variants cleared', function () {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createMetricRecordThroughHttp($this, $book);
    $this->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($book, ['texts' => []]))->assertSessionHasErrors('texts');
    expect($record->fresh()->texts)->toBe(['transcription' => 'Тэставы поўны акт']);
});

test('exact duplicates across variants and parishes warn with an existing link and allow explicit override', function () {
    $book = MetricBook::factory()->create();
    $other = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createMetricRecordThroughHttp($this, $book);
    $payload = metricRecordPayload($other, ['texts' => ['translation' => 'Тэставы поўны акт']]);
    $this->post(route('archive.records.store', $other), $payload)->assertSessionHasErrors('duplicate');
    expect(session('errors')->get('duplicate')[0])->toBe(route('archive.records.show', [$book, $record]));
    $this->assertDatabaseCount('archive_records', 1);
    $this->post(route('archive.records.store', $other), [...$payload, 'confirm_duplicate' => true])->assertSessionHasNoErrors();
    $copy = $other->records()->sole();
    $this->patch(route('archive.records.update', [$other, $copy]), [...$payload, 'note' => 'Не захаваць'])
        ->assertSessionHasErrors(['duplicate' => route('archive.records.show', [$book, $record])]);
    expect($copy->fresh()->note)->toBeNull();
    $this->assertDatabaseCount('archive_records', 2);
    $this->post(route('archive.records.store', $other), [...$payload, 'record_kind' => null, 'confirm_duplicate' => true])->assertSessionHasErrors('record_kind');
    $this->assertDatabaseCount('archive_records', 2);
});

test('duplicate matching excludes self replaced text removed records and unequal original strings', function () {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createMetricRecordThroughHttp($this, $book);
    $this->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($book))->assertSessionHasNoErrors();
    $this->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($book, ['texts' => ['transcription' => 'Новы тэкст']]))->assertSessionHasNoErrors();
    createMetricRecordThroughHttp($this, $book);
    createMetricRecordThroughHttp($this, $book, ['texts' => ['transcription' => ' Новы тэкст ']]);
    $this->delete(route('archive.records.destroy', [$book, $record]), ['confirmed' => true])->assertSessionHasNoErrors();
    createMetricRecordThroughHttp($this, $book, ['texts' => ['translation' => 'Новы тэкст']]);
    $this->assertDatabaseCount('archive_records', 4);
    expect(ArchiveRecord::count())->toBe(3);
});

test('later edits replace the current state without requiring a version token', function () {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createMetricRecordThroughHttp($this, $book);
    $this->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($book, ['texts' => ['translation' => 'Першая праўка']]))->assertSessionHasNoErrors();
    $this->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($book, ['texts' => ['translation' => 'Апошняя праўка']]))->assertSessionHasNoErrors();
    expect($record->fresh()->texts)->toBe(['translation' => 'Апошняя праўка']);
    $this->assertDatabaseCount('archive_records', 1);
});

test('moving an act and correcting its type preserves identity citation and dates', function () {
    $oldBook = MetricBook::factory()->create(['year' => 1815]);
    $newBook = MetricBook::factory()->create(['year' => 1816]);
    $this->actingAs(User::factory()->create());
    $dates = [['event' => 'Unspecified', 'year' => null, 'month' => 6, 'day' => 22]];
    $record = createMetricRecordThroughHttp($this, $oldBook, ['citation' => 'НГАБ 136', 'dates' => $dates]);
    $this->patch(route('archive.records.update', [$oldBook, $record]), metricRecordPayload($newBook, ['record_kind' => 'Marriage', 'dates' => $dates, 'citation' => 'НГАБ 136']))->assertRedirect(route('archive.records.show', [$newBook, $record]));
    expect($record->fresh()->metric_book_id)->toBe($newBook->id);
    expect($record->fresh()->record_kind)->toBe('Marriage');
    expect($record->fresh()->dates)->toEqual($dates);
    expect($record->fresh()->citation)->toBe('НГАБ 136');
    $this->assertDatabaseCount('archive_records', 1);
    $this->get(route('archive.books.show', $oldBook))->assertInertia(fn (Assert $page) => $page->where('records.total', 0));
    $this->get(route('archive.books.show', $newBook))->assertInertia(fn (Assert $page) => $page->where('records.total', 1));
});

test('metric edits return to their original list or the current record detail', function (bool $move, string $origin) {
    $book = MetricBook::factory()->create();
    $target = $move ? MetricBook::factory()->create() : $book;
    $this->actingAs(User::factory()->create());
    $record = createMetricRecordThroughHttp($this, $book);
    $listUrl = route('archive.books.show', $book).'?kind=BirthBaptism&q=Тэставы&page=2';
    $detailUrl = route('archive.records.show', [$book, $record]);
    $previousUrl = match ($origin) {
        'list' => $listUrl,
        'detail' => $detailUrl,
        'external' => 'https://outside.example'.parse_url($listUrl, PHP_URL_PATH).'?page=2',
    };

    $this->from($previousUrl)->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($target, [
        'note' => 'Праўка са спіса або старонкі акта',
    ]))->assertSessionHasNoErrors()
        ->assertRedirect($origin === 'list' ? $listUrl : route('archive.records.show', [$target, $record]));

    expect($record->fresh())->metric_book_id->toBe($target->id)
        ->note->toBe('Праўка са спіса або старонкі акта');
})->with([false, true])->with(['list', 'detail', 'external']);

test('the metric list returns to its last valid filtered page after the last matching act leaves', function (string $change, int $remaining, int $page, int $lastPage) {
    $book = MetricBook::factory()->create();
    $target = $change === 'move' ? MetricBook::factory()->create() : $book;
    ArchiveRecord::factory()->count($remaining)->create(['metric_book_id' => $book->id, 'texts' => ['translation' => 'Патрэбны акт']]);
    $record = ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'texts' => ['translation' => 'Патрэбны апошні акт']]);
    ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'record_kind' => 'Marriage', 'texts' => ['translation' => 'Патрэбны шлюб']]);
    ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'texts' => ['translation' => 'Іншы тэкст']]);
    $this->actingAs(User::factory()->create());
    $listUrl = route('archive.books.show', ['book' => $book, 'kind' => 'BirthBaptism', 'q' => 'Патрэбны', 'page' => $page]);
    $validUrl = route('archive.books.show', ['book' => $book, 'kind' => 'BirthBaptism', 'q' => 'Патрэбны', 'page' => $lastPage]);
    $this->get($listUrl)->assertInertia(fn (Assert $view) => $view->has('records.data', 1)->where('records.data.0.id', $record->id));

    $this->from($listUrl)->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($target, [
        'record_kind' => $change === 'kind' ? 'Marriage' : 'BirthBaptism',
        'texts' => ['translation' => $change === 'search' ? 'Цяпер іншы тэкст' : 'Патрэбны апошні акт'],
    ]))->assertSessionHasNoErrors()->assertRedirect($listUrl);

    $this->get($listUrl)->assertRedirect($validUrl);
    $this->get($validUrl)->assertInertia(fn (Assert $view) => $view
        ->where('records.total', $remaining)->where('records.current_page', $lastPage)->where('records.last_page', $lastPage)
        ->has('records.data', 20)->where('kind', 'BirthBaptism')->where('search', 'Патрэбны'));
    expect($record->fresh())->metric_book_id->toBe($target->id);
})->with([
    'move from page two' => ['move', 20, 2, 1],
    'move from page three' => ['move', 40, 3, 2],
    'change act kind' => ['kind', 20, 2, 1],
    'change matching text' => ['search', 20, 2, 1],
]);

test('an out of range empty metric list redirects once to page one', function () {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());
    $emptyUrl = route('archive.books.show', ['book' => $book, 'kind' => 'Marriage', 'q' => 'Няма', 'page' => 2]);
    $validUrl = route('archive.books.show', ['book' => $book, 'kind' => 'Marriage', 'q' => 'Няма', 'page' => 1]);

    $this->get($emptyUrl)->assertRedirect($validUrl);

    $this->get($validUrl)->assertInertia(fn (Assert $view) => $view
        ->where('records.total', 0)->where('records.current_page', 1)->where('records.last_page', 1)
        ->has('records.data', 0)->where('kind', 'Marriage')->where('search', 'Няма'));
});

test('confirmed deletion removes the active act while retaining one soft deleted row', function () {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createMetricRecordThroughHttp($this, $book);
    $neighbor = createMetricRecordThroughHttp($this, $book, ['texts' => ['transcription' => 'Іншы акт']]);
    $this->delete(route('archive.records.destroy', [$book, $record]), [])->assertSessionHasErrors('confirmed');
    expect($record->fresh()->deleted_at)->toBeNull();
    $this->delete(route('archive.records.destroy', [$book, $record]), ['confirmed' => true])->assertSessionHasNoErrors();
    $this->assertSoftDeleted($record);
    $retained = ArchiveRecord::withTrashed()->findOrFail($record->id);
    expect($retained->texts)->toBe(['transcription' => 'Тэставы поўны акт']);
    expect($neighbor->fresh()->texts)->toBe(['transcription' => 'Іншы акт']);
    $this->get(route('archive.records.show', [$book, $record]))->assertNotFound();
    $this->get("/archive/books/{$book->id}/records/{$record->id}/history")->assertNotFound();
    $this->delete(route('archive.records.destroy', [$book, $record]), ['confirmed' => true])->assertNotFound();
    $this->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($book))->assertNotFound();
    $this->get(route('archive.books.show', $book))->assertInertia(fn (Assert $page) => $page->where('records.total', 1));
});

test('confirmed deletion acts on the current state without requiring a version token', function () {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createMetricRecordThroughHttp($this, $book);
    $this->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($book, ['citation' => 'Свежая спасылка']))->assertSessionHasNoErrors();
    $this->delete(route('archive.records.destroy', [$book, $record]), ['confirmed' => true])->assertSessionHasNoErrors();
    $this->assertSoftDeleted($record);
    expect(ArchiveRecord::withTrashed()->findOrFail($record->id)->citation)->toBe('Свежая спасылка');
    $this->assertDatabaseCount('archive_records', 1);
});

test('record persistence failures roll back creates edits moves and deletions', function (string $operation) {
    $book = MetricBook::factory()->create();
    $other = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createMetricRecordThroughHttp($this, $book, ['citation' => 'Захаваная спасылка']);
    $event = 'eloquent.'.($operation === 'delete' ? 'deleted' : 'saved').': '.ArchiveRecord::class;
    app('events')->listen($event, function (): never {
        throw new RuntimeException('Injected record persistence failure');
    });
    try {
        $response = match ($operation) {
            'create' => $this->post(route('archive.records.store', $book), metricRecordPayload($book, ['texts' => ['translation' => 'Новы акт']])),
            'edit' => $this->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($other, ['texts' => ['translation' => 'Памылковая праўка'], 'citation' => 'Новая спасылка'])),
            'delete' => $this->delete(route('archive.records.destroy', [$book, $record]), ['confirmed' => true]),
        };
        $response->assertSessionHasErrors('general');
    } finally {
        app('events')->forget($event);
    }
    $this->assertDatabaseCount('archive_records', 1);
    expect($record->fresh()->texts)->toBe(['transcription' => 'Тэставы поўны акт']);
    expect($record->fresh()->citation)->toBe('Захаваная спасылка');
    expect($record->fresh()->metric_book_id)->toBe($book->id);
    expect($record->fresh()->deleted_at)->toBeNull();
})->with(['create', 'edit', 'delete']);

test('unexpected control fields cannot replace the persisted identity or deletion state', function () {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createMetricRecordThroughHttp($this, $book, ['id' => 99999, 'version' => 42, 'deleted_at' => '2020-01-01', 'snapshot' => ['texts' => ['translation' => 'Injected']]]);
    expect($record->id)->not->toBe(99999);
    expect($record->getAttributes())->not->toHaveKeys(['version']);
    expect($record->deleted_at)->toBeNull();
    expect($record->texts)->toBe(['transcription' => 'Тэставы поўны акт']);
});

test('record parent check enforces a single parent matching its manual kind', function (string $case) {
    $book = MetricBook::factory()->create();
    $material = RevisionMaterial::factory()->create();
    $attributes = match ($case) {
        'both' => ['metric_book_id' => $book->id, 'revision_material_id' => $material->id],
        'neither' => ['metric_book_id' => null, 'revision_material_id' => null],
        'wrong kind' => ['metric_book_id' => $book->id, 'record_kind' => 'RevisionHousehold'],
        'unknown kind' => ['metric_book_id' => $book->id, 'record_kind' => 'Invented'],
    };
    expect(fn () => DB::transaction(fn () => ArchiveRecord::factory()->create($attributes)))->toThrow(QueryException::class);
    $this->assertDatabaseEmpty('archive_records');
})->with(['both', 'neither', 'wrong kind', 'unknown kind']);

test('synthetic archive journey accounts for three active types after duplicate warning correction and confirmed removal', function () {
    $first = MetricBook::factory()->create(['year' => 1815]);
    $second = MetricBook::factory()->create(['year' => 1816]);
    $this->actingAs(User::factory()->create());
    $birth = createMetricRecordThroughHttp($this, $first, ['texts' => ['transcription' => 'ТЭСТ: нараджэнне і хросныя'], 'citation' => 'ТЭСТ: справа 1']);
    createMetricRecordThroughHttp($this, $first, ['record_kind' => 'Marriage', 'texts' => ['translation' => 'ТЭСТ: шлюб і сведкі'], 'citation' => 'ТЭСТ: справа 2']);
    createMetricRecordThroughHttp($this, $second, ['record_kind' => 'DeathBurial', 'texts' => ['translation' => 'ТЭСТ: смерць і пахаванне']]);
    $duplicate = metricRecordPayload($second, ['texts' => ['translation' => 'ТЭСТ: нараджэнне і хросныя']]);
    $this->post(route('archive.records.store', $second), $duplicate)->assertSessionHasErrors('duplicate');
    $this->post(route('archive.records.store', $second), [...$duplicate, 'confirm_duplicate' => true])->assertSessionHasNoErrors();
    $duplicateRecord = ArchiveRecord::orderByDesc('id')->firstOrFail();
    $this->patch(route('archive.records.update', [$first, $birth]), metricRecordPayload($first, ['confirm_duplicate' => true, 'texts' => ['transcription' => 'ТЭСТ: нараджэнне і хросныя', 'translation' => 'ТЭСТ: пераклад нараджэння']]))->assertSessionHasNoErrors();
    expect($birth->fresh()->texts)->toEqual(['transcription' => 'ТЭСТ: нараджэнне і хросныя', 'translation' => 'ТЭСТ: пераклад нараджэння']);
    $this->post(route('archive.records.store', $first), metricRecordPayload($first, ['texts' => []]))->assertSessionHasErrors('texts');
    $this->delete(route('archive.records.destroy', [$second, $duplicateRecord]), ['confirmed' => false])->assertSessionHasErrors('confirmed');
    expect(ArchiveRecord::count())->toBe(4);
    $this->delete(route('archive.records.destroy', [$second, $duplicateRecord]), ['confirmed' => true])->assertSessionHasNoErrors();
    expect(ArchiveRecord::count())->toBe(3);
    expect(ArchiveRecord::withTrashed()->count())->toBe(4);
    expect(ArchiveRecord::query()->orderBy('id')->pluck('record_kind')->all())->toBe(['BirthBaptism', 'Marriage', 'DeathBurial']);
});

test('soft deleted acts continue to restrict physical removal of their book', function () {
    $book = MetricBook::factory()->create();
    $record = ArchiveRecord::factory()->create(['metric_book_id' => $book->id]);
    $record->delete();
    expect(fn () => DB::transaction(fn () => $book->delete()))->toThrow(QueryException::class);
    $this->assertModelExists($book);
    $this->assertSoftDeleted($record);
});

test('record updates require a known target book without a version token', function () {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createMetricRecordThroughHttp($this, $book);
    $this->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($book, ['metric_book_id' => 999999]))->assertSessionHasErrors('metric_book_id');
    $this->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($book))->assertSessionHasNoErrors();
    expect($record->fresh()->metric_book_id)->toBe($book->id);
    $this->assertDatabaseCount('archive_records', 1);
});

test('minimal metric input accepts omitted dates and converts known numeric date components without inventing unknown values', function () {
    $book = MetricBook::factory()->create(['year' => 1815]);
    $this->actingAs(User::factory()->create());
    $this->post(route('archive.records.store', $book), [
        'metric_book_id' => $book->id,
        'record_kind' => 'Marriage',
        'texts' => ['translation' => 'Тэставы акт без вядомай даты'],
    ])->assertSessionHasNoErrors();
    $record = ArchiveRecord::sole();
    expect($record->dates)->toBe([]);

    $this->patch(route('archive.records.update', [$book, $record]), metricRecordPayload($book, [
        'dates' => [['event' => 'Unspecified', 'year' => null, 'month' => '6', 'day' => '22']],
    ]))->assertSessionHasNoErrors();
    expect($record->fresh()->dates)->toEqual([['event' => 'Unspecified', 'year' => null, 'month' => 6, 'day' => 22]]);
});
