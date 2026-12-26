<?php

use App\Actions\DuplicateArchiveRecord;
use App\Enums\RecordKind;
use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** @return array{type: string, transcription: string, translation: string, dates: array, source: string} */
function metricJsonRecord(string $suffix = '1'): array
{
    return [
        'type' => 'death',
        'transcription' => "  Исторіческій тэкст $suffix\n\nПахаванне  ",
        'translation' => "Беларускі пераклад $suffix",
        'dates' => [['type' => 'death', 'date' => '1803-01-27'], ['type' => 'burial', 'date' => '1803-01-29']],
        'source' => 'НГАБ 136-13-196, арк. 47 аб.',
    ];
}

function metricJsonUpload(array $records): UploadedFile
{
    return UploadedFile::fake()->createWithContent('records.json', json_encode($records, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
}

test('verified users import all record kinds with unchanged texts sources and historical date components', function () {
    $book = MetricBook::factory()->create(['year' => 1803]);
    $death = metricJsonRecord();
    $birth = array_replace(metricJsonRecord('2'), ['type' => 'birth', 'dates' => [['type' => 'birth', 'date' => '1803-02-01'], ['type' => 'baptism', 'date' => '1803-02-02']]]);
    $marriage = array_replace(metricJsonRecord('3'), ['type' => 'marriage', 'dates' => [['type' => 'marriage', 'date' => '1803-03-01'], ['type' => 'record', 'date' => '1803-03-02']]]);
    $unknown = array_replace(metricJsonRecord('4'), ['dates' => []]);
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.books.import', $book), ['file' => metricJsonUpload([$death, $birth, $marriage, $unknown])])
        ->assertSessionHasNoErrors()->assertRedirect(route('archive.books.show', $book));

    $records = $book->records()->orderBy('id')->get();
    expect($records)->toHaveCount(4);
    expect($records->pluck('record_kind')->all())->toBe(['DeathBurial', 'BirthBaptism', 'Marriage', 'DeathBurial']);
    expect($records[0]->texts)->toEqual(['transcription' => $death['transcription'], 'translation' => $death['translation']]);
    expect($records[0]->citation)->toBe($death['source']);
    expect($records[0]->dates)->toEqual([
        ['event' => 'Death', 'year' => 1803, 'month' => 1, 'day' => 27],
        ['event' => 'Burial', 'year' => 1803, 'month' => 1, 'day' => 29],
    ]);
    expect($records[1]->dates)->toEqual([
        ['event' => 'Birth', 'year' => 1803, 'month' => 2, 'day' => 1],
        ['event' => 'Baptism', 'year' => 1803, 'month' => 2, 'day' => 2],
    ]);
    expect($records[2]->dates)->toEqual([
        ['event' => 'Marriage', 'year' => 1803, 'month' => 3, 'day' => 1],
        ['event' => 'Unspecified', 'year' => 1803, 'month' => 3, 'day' => 2],
    ]);
    expect($records[3]->dates)->toEqual([]);
});

test('importing multiple records searches archive texts in one batch and reuses the locked book', function () {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());

    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $this->post(route('archive.books.import', $book), ['file' => metricJsonUpload([metricJsonRecord(), metricJsonRecord('2')])])
            ->assertSessionHasNoErrors();
        $queries = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
    }

    $statements = array_column($queries, 'query');
    $duplicateQueries = array_filter($statements, fn (string $query): bool => str_contains($query, '"archive_records"') && str_contains($query, "->>'transcription'"));
    $bookQueries = array_filter($statements, fn (string $query): bool => str_contains($query, 'from "metric_books"'));
    expect($duplicateQueries)->toHaveCount(1);
    expect($bookQueries)->toHaveCount(2);
    $this->assertDatabaseCount('archive_records', 2);
});

test('a duplicate in another book rejects the whole file even when earlier records are new', function (string $existingVariant, string $incomingVariant) {
    $book = MetricBook::factory()->create();
    $incoming = metricJsonRecord('duplicate');
    $existing = ArchiveRecord::factory()->create(['texts' => [$existingVariant => $incoming[$incomingVariant]]]);
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.books.import', $book), ['file' => metricJsonUpload([metricJsonRecord('new'), $incoming]), 'confirm_duplicate' => true])
        ->assertSessionHasErrors(['file' => 'Запіс №2: Транскрыпцыя ці пераклад ужо існуе (у архіве або раней у гэтым файле). Нічога не імпартавана.']);

    $this->assertDatabaseCount('archive_records', 1);
    $this->assertModelExists($existing);
    expect($book->records()->count())->toBe(0);
})->with([
    'transcription' => ['transcription', 'transcription'],
    'translation' => ['translation', 'translation'],
    'translation matches transcription' => ['transcription', 'translation'],
    'transcription matches translation' => ['translation', 'transcription'],
]);

test('repeated texts within a file reject the entire import', function () {
    $book = MetricBook::factory()->create();
    $first = metricJsonRecord();
    $second = array_replace(metricJsonRecord('2'), ['translation' => $first['translation']]);
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.books.import', $book), ['file' => metricJsonUpload([$first, $second])])->assertSessionHasErrors('file');

    $this->assertDatabaseCount('archive_records', 0);
});

test('invalid records reject the entire file', function (array $invalid) {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.books.import', $book), ['file' => metricJsonUpload([metricJsonRecord(), $invalid])])->assertSessionHasErrors('file');

    $this->assertDatabaseCount('archive_records', 0);
})->with([
    'unknown record type' => [array_replace(metricJsonRecord('2'), ['type' => 'other'])],
    'missing text' => [array_diff_key(metricJsonRecord('2'), ['transcription' => true])],
    'blank text' => [array_replace(metricJsonRecord('2'), ['translation' => " \n "])],
    'unexpected field' => [array_replace(metricJsonRecord('2'), ['metric_book_id' => 1])],
    'incompatible date event' => [array_replace(metricJsonRecord('2'), ['dates' => [['type' => 'baptism', 'date' => '1803-01-01']]])],
    'impossible date' => [array_replace(metricJsonRecord('2'), ['dates' => [['type' => 'death', 'date' => '1803-02-30']]])],
    'incomplete date' => [array_replace(metricJsonRecord('2'), ['dates' => [['type' => 'death', 'date' => '1803-02']]])],
    'missing source' => [array_diff_key(metricJsonRecord('2'), ['source' => true])],
    'unexpected date field' => [array_replace(metricJsonRecord('2'), ['dates' => [['type' => 'death', 'date' => '1803-01-01', 'extra' => true]]])],
]);

test('invalid date messages identify the field in the import JSON', function (string $date) {
    $book = MetricBook::factory()->create();
    $invalid = metricJsonRecord('2');
    $invalid['dates'][1]['date'] = $date;
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.books.import', $book), ['file' => metricJsonUpload([metricJsonRecord(), $invalid])])
        ->assertSessionHasErrors(['file' => 'Запіс №2: Поле record.dates.1.date павінна быць сапраўднай датай YYYY-MM-DD. Нічога не імпартавана.']);

    $this->assertDatabaseEmpty('archive_records');
})->with([
    'month out of range' => '1803-13-01',
    'day out of range' => '1803-01-32',
    'impossible calendar date' => '1803-02-29',
]);

test('malformed JSON and non-array roots cannot be imported', function (string $json) {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.books.import', $book), ['file' => UploadedFile::fake()->createWithContent('records.json', $json)])->assertSessionHasErrors('file');

    $this->assertDatabaseCount('archive_records', 0);
})->with(['broken' => ['[{'], 'object' => ['{}'], 'empty' => ['[]'], 'null' => ['null'], 'non-object record' => ['[1]'], 'object dates' => ['[{"dates":{}}]']]);

test('a storage failure after an earlier insert rolls the entire import back', function () {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());
    $event = 'eloquent.created: '.ArchiveRecord::class;
    app('events')->listen($event, function (ArchiveRecord $record): void {
        if ($record->texts['translation'] === 'Беларускі пераклад 2') {
            throw new RuntimeException('Injected import storage failure');
        }
    });

    try {
        $this->post(route('archive.books.import', $book), ['file' => metricJsonUpload([metricJsonRecord(), metricJsonRecord('2')])])
            ->assertSessionHasErrors(['file' => 'Не ўдалося імпартаваць файл. Нічога не захавана; паспрабуйце зноў.']);
    } finally {
        app('events')->forget($event);
    }

    $this->assertDatabaseCount('archive_records', 0);
});

test('a duplicate conflict during saving reports its import row and rolls back earlier inserts', function () {
    $book = MetricBook::factory()->create();
    $existing = ArchiveRecord::factory()->create();
    $this->actingAs(User::factory()->create());
    $event = 'eloquent.creating: '.ArchiveRecord::class;
    app('events')->listen($event, function (ArchiveRecord $record) use ($existing): void {
        if ($record->texts['translation'] === 'Беларускі пераклад 2') {
            throw new DuplicateArchiveRecord($existing->id, $existing->metric_book_id, RecordKind::BirthBaptism);
        }
    });

    try {
        $this->post(route('archive.books.import', $book), ['file' => metricJsonUpload([metricJsonRecord(), metricJsonRecord('2')])])
            ->assertSessionHasErrors(['file' => 'Запіс №2: Транскрыпцыя ці пераклад ужо існуе (у архіве або раней у гэтым файле). Нічога не імпартавана.']);
    } finally {
        app('events')->forget($event);
    }

    $this->assertDatabaseCount('archive_records', 1);
    $this->assertModelExists($existing);
});

test('import requires a file and rejects oversized and non-json uploads', function (string $kind) {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());
    $payload = match ($kind) {
        'missing' => [],
        'extension' => ['file' => UploadedFile::fake()->createWithContent('records.txt', '[]')],
        'size' => ['file' => UploadedFile::fake()->create('records.json', 10241)],
    };

    $this->post(route('archive.books.import', $book), $payload)->assertSessionHasErrors('file');

    $this->assertDatabaseCount('archive_records', 0);
})->with(['missing', 'extension', 'size']);

test('guests and unverified users cannot import records or preview files', function (string $endpoint) {
    $book = MetricBook::factory()->create();

    $this->post(route($endpoint, $book), ['file' => metricJsonUpload([metricJsonRecord()])])->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->create())
        ->post(route($endpoint, $book), ['file' => metricJsonUpload([metricJsonRecord()])])->assertRedirect(route('verification.notice'));

    $this->assertDatabaseCount('archive_records', 0);
})->with(['archive.books.import', 'archive.books.import-preview']);

test('importing or previewing a missing book returns not found', function (string $endpoint) {
    $this->actingAs(User::factory()->create());

    $this->post(route($endpoint, 999999), ['file' => metricJsonUpload([metricJsonRecord()])])->assertNotFound();

    $this->assertDatabaseCount('archive_records', 0);
})->with(['archive.books.import', 'archive.books.import-preview']);

test('the supplied 1803 deaths file imports all 42 records and cannot be imported twice', function () {
    $book = MetricBook::factory()->create(['year' => 1803]);
    $json = file_get_contents(base_path('NHAB_136-13-196_1803_deaths_04-45.json'));
    $sourceRecords = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.books.import', $book), ['file' => UploadedFile::fake()->createWithContent('deaths.json', $json)])
        ->assertSessionHasNoErrors()->assertRedirect(route('archive.books.show', $book));

    $records = $book->records()->orderBy('id')->get();
    expect($records)->toHaveCount(42);
    foreach ($records as $index => $record) {
        expect($record->texts)->toEqual(['transcription' => $sourceRecords[$index]['transcription'], 'translation' => $sourceRecords[$index]['translation']]);
        expect($record->citation)->toBe($sourceRecords[$index]['source']);
        expect($record->record_kind)->toBe('DeathBurial');
    }

    $this->post(route('archive.books.import', $book), ['file' => UploadedFile::fake()->createWithContent('deaths.json', $json)])
        ->assertSessionHasErrors(['file' => 'Запіс №1: Транскрыпцыя ці пераклад ужо існуе (у архіве або раней у гэтым файле). Нічога не імпартавана.']);

    $this->assertDatabaseCount('archive_records', 42);
});

test('preview returns every record and all its fields without creating archive records', function () {
    $book = MetricBook::factory()->create();
    $records = [metricJsonRecord(), array_replace(metricJsonRecord('2'), ['dates' => []])];
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.books.import-preview', $book), ['file' => metricJsonUpload($records)])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('archive.books.show', $book))
        ->assertInertiaFlash('importPreview', $records);

    $this->assertDatabaseCount('archive_records', 0);
});

test('preview rejects matching transcription or translation in the archive', function (string $variant) {
    $book = MetricBook::factory()->create();
    $record = metricJsonRecord();
    ArchiveRecord::factory()->create(['texts' => [$variant => $record[$variant]]]);
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.books.import-preview', $book), ['file' => metricJsonUpload([$record])])
        ->assertSessionHasErrors('file')->assertInertiaFlashMissing('importPreview');

    $this->assertDatabaseCount('archive_records', 1);
})->with(['transcription', 'translation']);

test('preview rejects repeated texts within the file without creating records', function () {
    $book = MetricBook::factory()->create();
    $record = metricJsonRecord();
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.books.import-preview', $book), ['file' => metricJsonUpload([$record, $record])])
        ->assertSessionHasErrors(['file' => 'Запіс №2: Транскрыпцыя ці пераклад ужо існуе (у архіве або раней у гэтым файле). Нічога не імпартавана.'])
        ->assertInertiaFlashMissing('importPreview');

    $this->assertDatabaseCount('archive_records', 0);
});

test('preview rejects an invalid record without returning a partial preview', function () {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.books.import-preview', $book), ['file' => metricJsonUpload([metricJsonRecord(), ['type' => 'death']])])
        ->assertSessionHasErrors('file')->assertInertiaFlashMissing('importPreview');

    $this->assertDatabaseCount('archive_records', 0);
});

test('confirmation rejects the whole file if a duplicate appeared after a successful preview', function () {
    $book = MetricBook::factory()->create();
    $records = [metricJsonRecord(), metricJsonRecord('2')];
    $this->actingAs(User::factory()->create());
    $this->post(route('archive.books.import-preview', $book), ['file' => metricJsonUpload($records)])->assertSessionHasNoErrors();
    ArchiveRecord::factory()->create(['texts' => ['translation' => $records[1]['translation']]]);

    $this->post(route('archive.books.import', $book), ['file' => metricJsonUpload($records)])->assertSessionHasErrors('file');

    $this->assertDatabaseCount('archive_records', 1);
    expect($book->records()->count())->toBe(0);
});
