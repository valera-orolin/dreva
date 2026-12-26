<?php

use App\Actions\DuplicateArchiveRecord;
use App\Actions\ReadArchiveRecordInput;
use App\Actions\SaveArchiveRecord;
use App\Enums\RecordKind;
use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\Parish;
use App\Models\RevisionMaterial;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('metric acts create edit and move while ignoring the removed source number', function () {
    $book = MetricBook::factory()->create();
    $target = MetricBook::factory()->create();
    $payload = ['metric_book_id' => $book->id, 'record_kind' => 'Marriage', 'historical_number' => '007а/2', 'texts' => ['translation' => 'Шлюбны акт']];
    $this->actingAs(User::factory()->create());
    $this->post(route('archive.records.store', $book), $payload)->assertSessionHasNoErrors();
    $record = ArchiveRecord::sole();
    expect(Schema::hasColumn('archive_records', 'historical_number'))->toBeFalse();
    expect($record->getAttributes())->not->toHaveKey('historical_number');
    expect(app(ReadArchiveRecordInput::class)->handle($record->id))->not->toHaveKey('historical_number');
    $this->get(route('archive.records.show', [$book, $record]))->assertInertia(fn (Assert $page) => $page->missing('record.historical_number'));
    $this->post(route('archive.records.store', $book), [...$payload, 'texts' => ['translation' => 'Іншы шлюбны акт']])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('archive_records', 2);
    $this->patch(route('archive.records.update', [$book, $record]), [...$payload, 'texts' => ['translation' => 'Выпраўлены шлюбны акт']])->assertSessionHasNoErrors();
    expect($record->fresh()->texts)->toBe(['translation' => 'Выпраўлены шлюбны акт']);
    $this->patch(route('archive.records.update', [$book, $record]), [...$payload, 'metric_book_id' => $target->id])->assertSessionHasNoErrors();
    expect($record->fresh()->metric_book_id)->toBe($target->id);
});

test('removed source number input is ignored during metric act updates', function (mixed $number) {
    $record = ArchiveRecord::factory()->create(['texts' => ['translation' => 'Актуальны тэкст']]);
    $this->actingAs(User::factory()->create())->patch(route('archive.records.update', [$record->metric_book_id, $record]), [
        'metric_book_id' => $record->metric_book_id, 'record_kind' => 'Marriage', 'historical_number' => $number, 'texts' => ['translation' => 'Не захаваць'],
    ])->assertSessionHasNoErrors();
    expect($record->fresh()->texts)->toBe(['translation' => 'Не захаваць']);
    expect($record->fresh()->getAttributes())->not->toHaveKey('historical_number');
})->with(['array' => [['1']], 'too long' => [str_repeat('1', 256)]]);

test('shared validation rejects malformed direct saves before changing current state', function (array $invalid) {
    $record = ArchiveRecord::factory()->create(['texts' => ['translation' => 'Актуальны тэкст']]);
    $before = $record->fresh()->getAttributes();
    expect(fn () => app(SaveArchiveRecord::class)->handle(array_replace([
        'metric_book_id' => $record->metric_book_id, 'record_kind' => 'Marriage', 'texts' => ['translation' => 'Не захаваць'],
    ], $invalid), $record->id))->toThrow(ValidationException::class);
    expect($record->fresh()->getAttributes())->toBe($before);
    $this->assertDatabaseCount('archive_records', 1);
})->with([
    'scalar texts' => [['texts' => 'text']],
    'list texts' => [['texts' => ['text']]],
    'non string text' => [['texts' => ['translation' => ['text']]]],
    'unknown text key' => [['texts' => ['translation' => 'text', 'other' => 'text']]],
    'scalar dates' => [['dates' => 'date']],
    'object dates' => [['dates' => ['year' => 1815]]],
    'scalar entry' => [['dates' => ['date']]],
    'unknown event' => [['dates' => [['event' => 'Invalid', 'year' => null, 'month' => 2, 'day' => 1]]]],
    'impossible date' => [['dates' => [['event' => 'Marriage', 'year' => 1900, 'month' => 2, 'day' => 29]]]],
    'impossible partial date' => [['dates' => [['event' => 'Marriage', 'year' => null, 'month' => 4, 'day' => 31]]]],
    'fractional year' => [['dates' => [['event' => 'Marriage', 'year' => 1815.5, 'month' => null, 'day' => null]]]],
    'missing component' => [['dates' => [['event' => 'Marriage', 'year' => 1815, 'month' => null]]]],
    'empty year' => [['dates' => [['event' => 'Marriage', 'year' => '', 'month' => null, 'day' => null]]]],
    'whitespace year' => [['dates' => [['event' => 'Marriage', 'year' => " \t ", 'month' => null, 'day' => null]]]],
    'empty month' => [['dates' => [['event' => 'Marriage', 'year' => null, 'month' => '', 'day' => null]]]],
    'whitespace month' => [['dates' => [['event' => 'Marriage', 'year' => null, 'month' => " \t ", 'day' => null]]]],
    'empty day' => [['dates' => [['event' => 'Marriage', 'year' => null, 'month' => null, 'day' => '']]]],
    'whitespace day' => [['dates' => [['event' => 'Marriage', 'year' => null, 'month' => null, 'day' => " \t "]]]],
]);

test('partial dates retain unknown components and entirely unknown dates are omitted', function () {
    $book = MetricBook::factory()->create();
    $dates = [
        ['event' => 'Marriage', 'year' => null, 'month' => 2, 'day' => 29],
        ['event' => 'Unspecified', 'year' => 1815, 'month' => null, 'day' => null],
        ['event' => 'Unspecified', 'year' => null, 'month' => null, 'day' => null],
    ];
    $text = "  Исторіческій тэкст\n\nДругі абзац  ";
    $record = app(SaveArchiveRecord::class)->handle(['metric_book_id' => $book->id, 'record_kind' => 'Marriage', 'texts' => ['transcription' => $text], 'dates' => $dates]);
    expect($record->fresh()->texts)->toBe(['transcription' => $text]);
    expect($record->fresh()->dates)->toEqual(array_slice($dates, 0, 2));
});

test('a direct save reports the duplicate record and its source', function (string $model, string $sourceKey, RecordKind $kind) {
    $source = $model::factory()->create();
    $duplicate = ArchiveRecord::factory()->create([
        'metric_book_id' => null,
        $sourceKey => $source->id,
        'record_kind' => $kind->value,
        'texts' => ['transcription' => 'Паўторны тэкст'],
    ]);
    $book = MetricBook::factory()->create();

    expect(fn () => app(SaveArchiveRecord::class)->saveRecordInBook([
        'metric_book_id' => $book->id,
        'record_kind' => 'Marriage',
        'texts' => ['translation' => 'Паўторны тэкст'],
    ], $book->id))->toThrow(function (DuplicateArchiveRecord $exception) use ($duplicate, $source, $kind): void {
        expect($exception->recordId)->toBe($duplicate->id);
        expect($exception->sourceId)->toBe($source->id);
        expect($exception->recordKind)->toBe($kind);
    });

    $this->assertDatabaseCount('archive_records', 1);
})->with([
    'metric act' => [MetricBook::class, 'metric_book_id', RecordKind::Marriage],
    'revision household' => [RevisionMaterial::class, 'revision_material_id', RecordKind::RevisionHousehold],
]);

test('storage rejects invalid top level JSON shapes atomically', function (string $column, string $value) {
    $record = ArchiveRecord::factory()->create();
    expect(fn () => DB::transaction(fn () => DB::table('archive_records')->where('id', $record->id)->update([$column => $value, 'note' => 'Не захаваць'])))->toThrow(QueryException::class);
    expect($record->fresh()->note)->toBe($record->note);
})->with([['texts', '[]'], ['texts', '"text"'], ['dates', '{}'], ['dates', 'null']]);

test('existing unknown confession text stays searchable and preservable in edits', function () {
    $periods = [['confession' => '  Ранейшая невядомая назва  ', 'from_year' => null]];
    $parish = Parish::factory()->create(['confessions' => $periods]);
    $this->actingAs(User::factory()->create())->patch(route('archive.parishes.update', $parish), ['name_be' => $parish->name_be, 'confessions' => $periods, 'note' => 'Удакладненне'])->assertSessionHasNoErrors();
    expect($parish->fresh()->confessions)->toEqual($periods);
    $this->get(route('archive.parishes.index', ['q' => 'невядомая назва']))->assertInertia(fn (Assert $page) => $page->where('parishes.total', 1));
});

test('populated upgrade preserves current content grouping and timestamps and merges legacy confessions once', function () {
    DB::beginTransaction();
    try {
        DB::statement('CREATE SCHEMA archive_upgrade_test');
        DB::statement('SET LOCAL search_path TO archive_upgrade_test');
        (require database_path('migrations/2026_12_03_071534_create_parish_archive_tables.php'))->up();
        $now = '2025-01-02 03:04:05';
        $periods = [['confession' => 'Каталіцызм', 'from_year' => 1800], ['confession' => 'Уніяцтва', 'from_year' => 1700], ['confession' => 'Каталіцызм', 'from_year' => 1905]];
        $parish = DB::table('parishes')->insertGetId(['name_be' => 'Архіў', 'confession' => 'Рымска-каталіцкая', 'confessions' => json_encode($periods), 'created_at' => $now, 'updated_at' => $now]);
        $unknown = DB::table('parishes')->insertGetId(['name_be' => 'Невядомая', 'confession' => ' Невядомае напісанне ', 'confessions' => '[]', 'created_at' => $now, 'updated_at' => $now]);
        $alias = DB::table('parishes')->insertGetId(['name_be' => 'Праваслаўная', 'confession' => 'Праваслаўная']);
        $settlement = DB::table('settlements')->insertGetId(['parish_id' => $parish, 'name_be' => 'Сяло']);
        $book = DB::table('metric_books')->insertGetId(['parish_id' => $parish, 'year' => 1815, 'version' => 8, 'created_at' => $now, 'updated_at' => $now]);
        $material = DB::table('revision_materials')->insertGetId(['settlement_id' => $settlement, 'year' => null, 'version' => 9, 'created_at' => $now, 'updated_at' => $now]);
        $record = DB::table('archive_records')->insertGetId(['metric_book_id' => $book, 'record_kind' => 'Marriage', 'texts' => json_encode(['transcription' => "  Исторіческій тэкст\n  "]), 'dates' => '[{"event":"Marriage","year":null,"month":2,"day":29}]', 'note' => 'Заўвага', 'citation' => '  Шыфр  ', 'created_at' => $now, 'updated_at' => $now]);
        $household = DB::table('archive_records')->insertGetId(['revision_material_id' => $material, 'record_kind' => 'RevisionHousehold', 'household_number' => '007а', 'texts' => '{"translation":"Двор"}', 'dates' => '[]', 'deleted_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $before = DB::table('archive_records')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        (require database_path('migrations/2026_12_06_094510_simplify_parish_archive_current_state.php'))->up();
        $after = DB::table('archive_records')->orderBy('id')->get()->map(function ($row) {
            expect($row->historical_number)->toBeNull();
            unset($row->historical_number);

            return (array) $row;
        })->all();
        expect($after)->toBe($before);
        expect(json_decode(DB::table('parishes')->where('id', $parish)->value('confessions'), true))->toEqual($periods);
        expect(json_decode(DB::table('parishes')->where('id', $unknown)->value('confessions'), true))->toEqual([['confession' => ' Невядомае напісанне ', 'from_year' => null]]);
        expect(json_decode(DB::table('parishes')->where('id', $alias)->value('confessions'), true))->toEqual([['confession' => 'Праваслаўе', 'from_year' => null]]);
        expect(DB::table('metric_books')->where('id', $book)->first())->toMatchArray(['parish_id' => $parish, 'year' => 1815, 'created_at' => $now, 'updated_at' => $now]);
        expect(DB::table('revision_materials')->where('id', $material)->first())->toMatchArray(['settlement_id' => $settlement, 'year' => null, 'created_at' => $now, 'updated_at' => $now]);
        expect(Schema::hasColumn('metric_books', 'version'))->toBeFalse();
        expect(Schema::hasColumn('revision_materials', 'version'))->toBeFalse();
        expect(Schema::hasColumn('parishes', 'confession'))->toBeFalse();
        expect(Schema::hasIndex('settlements', 'settlements_parish_id_index'))->toBeTrue();
        expect(Schema::hasIndex('revision_materials', 'revision_materials_settlement_unknown_year_unique'))->toBeTrue();
    } finally {
        DB::rollBack();
    }
});

test('malformed populated upgrade rolls back confession merges and retains old columns', function (string $confessions) {
    DB::beginTransaction();
    try {
        DB::statement('CREATE SCHEMA archive_upgrade_invalid_test');
        DB::statement('SET LOCAL search_path TO archive_upgrade_invalid_test');
        (require database_path('migrations/2026_12_03_071534_create_parish_archive_tables.php'))->up();
        $first = DB::table('parishes')->insertGetId(['name_be' => 'Першая', 'confession' => 'Праваслаўная']);
        DB::table('parishes')->insert(['name_be' => 'Няправільная', 'confession' => 'Каталіцкая', 'confessions' => $confessions]);
        expect(fn () => (require database_path('migrations/2026_12_06_094510_simplify_parish_archive_current_state.php'))->up())->toThrow(RuntimeException::class);
        expect(DB::table('parishes')->where('id', $first)->value('confessions'))->toBeNull();
        expect(Schema::hasColumn('parishes', 'confession'))->toBeTrue();
        expect(Schema::hasColumn('metric_books', 'version'))->toBeTrue();
        expect(Schema::hasColumn('archive_records', 'historical_number'))->toBeFalse();
    } finally {
        DB::rollBack();
    }
})->with(['object' => '{}', 'JSON null' => 'null', 'scalar' => '"text"', 'invalid period' => '[{"confession":17}]']);

test('invalid existing record JSON rolls back the complete schema simplification', function (string $column, string $value) {
    DB::beginTransaction();
    try {
        DB::statement('CREATE SCHEMA archive_upgrade_json_test');
        DB::statement('SET LOCAL search_path TO archive_upgrade_json_test');
        (require database_path('migrations/2026_12_03_071534_create_parish_archive_tables.php'))->up();
        $parish = DB::table('parishes')->insertGetId(['name_be' => 'Парафія', 'confession' => 'Праваслаўная']);
        $book = DB::table('metric_books')->insertGetId(['parish_id' => $parish, 'year' => 1815, 'version' => 8]);
        $record = DB::table('archive_records')->insertGetId(['metric_book_id' => $book, 'record_kind' => 'Marriage', 'texts' => '{"translation":"Тэкст"}', 'dates' => '[]', $column => $value]);
        expect(fn () => (require database_path('migrations/2026_12_06_094510_simplify_parish_archive_current_state.php'))->up())->toThrow(QueryException::class);
        expect(DB::table('parishes')->where('id', $parish)->value('confessions'))->toBeNull();
        expect(DB::table('metric_books')->where('id', $book)->value('version'))->toBe(8);
        expect(DB::table('archive_records')->where('id', $record)->value($column))->toBe($value);
        expect(Schema::hasColumn('parishes', 'confession'))->toBeTrue();
        expect(Schema::hasColumn('archive_records', 'historical_number'))->toBeFalse();
        expect(Schema::hasIndex('settlements', 'settlements_parish_id_index'))->toBeFalse();
    } finally {
        DB::rollBack();
    }
})->with([['texts', '[]'], ['dates', '{}']]);
