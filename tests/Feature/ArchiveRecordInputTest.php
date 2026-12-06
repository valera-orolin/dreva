<?php

use App\Actions\DeleteArchiveRecord;
use App\Actions\ReadArchiveRecordInput;
use App\Actions\SaveArchiveRecord;
use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\RevisionMaterial;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

/** @return array<string, mixed> */
function metricInputPayload(MetricBook $book, array $overrides = []): array
{
    return array_replace(['metric_book_id' => $book->id, 'record_kind' => 'DeathBurial', 'texts' => ['transcription' => "  Исторіческій тэкст\n\nПахаванне  "], 'dates' => [['event' => 'Burial', 'year' => null, 'month' => 7, 'day' => 17]], 'note' => 'Нявызначаная дата', 'citation' => 'НГАБ 136-13'], $overrides);
}

test('internal input reads the complete current active record in one database statement', function () {
    $book = MetricBook::factory()->create(['year' => 1807]);
    $record = app(SaveArchiveRecord::class)->handle(metricInputPayload($book));
    $record = app(SaveArchiveRecord::class)->handle(metricInputPayload($book, ['texts' => ['translation' => 'Актуальны пераклад'], 'citation' => 'Новы шыфр']), $record);
    Queue::fake();
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $input = app(ReadArchiveRecordInput::class)->handle($record->id);
        $queries = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
    }
    expect($queries)->toHaveCount(1);
    expect($input)->toMatchArray([
        'archive_record_id' => $record->id, 'record_kind' => 'DeathBurial',
        'metric_book_id' => $book->id, 'parish_id' => $book->parish_id, 'book_year' => 1807,
        'revision_material_id' => null, 'settlement_id' => null,
        'note' => 'Нявызначаная дата', 'citation' => 'Новы шыфр',
        'texts' => ['translation' => 'Актуальны пераклад'],
        'dates' => [['event' => 'Burial', 'year' => null, 'month' => 7, 'day' => 17]],
    ]);
    expect($input)->not->toHaveKeys(['version', 'revision_number', 'revisions']);
    Queue::assertNothingPushed();
});

test('internal input excludes removed and absent identities while one current row remains', function () {
    $book = MetricBook::factory()->create();
    $record = app(SaveArchiveRecord::class)->handle(metricInputPayload($book));
    app(DeleteArchiveRecord::class)->handle($record);
    expect(app(ReadArchiveRecordInput::class)->handle($record->id))->toBeNull();
    expect(app(ReadArchiveRecordInput::class)->handle(999999))->toBeNull();
    $this->assertSoftDeleted($record);
    $this->assertDatabaseCount('archive_records', 1);
    expect(ArchiveRecord::withTrashed()->findOrFail($record->id)->texts)->toBe(['transcription' => "  Исторіческій тэкст\n\nПахаванне  "]);
});

test('revision input derives parish and preserves unknown revision metadata', function () {
    $material = RevisionMaterial::factory()->create();
    $record = ArchiveRecord::factory()->create(['metric_book_id' => null, 'revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold', 'texts' => ['transcription' => 'Тэставы двор'], 'citation' => null]);
    $input = app(ReadArchiveRecordInput::class)->handle($record->id);
    expect($input)->toMatchArray(['archive_record_id' => $record->id, 'record_kind' => 'RevisionHousehold', 'revision_material_id' => $material->id, 'settlement_id' => $material->settlement_id, 'parish_id' => $material->settlement->parish_id, 'revision_year' => null, 'metric_book_id' => null, 'book_year' => null, 'citation' => null]);
});

test('current record storage has no version fields and retains optional historical numbers and no revision table', function () {
    $book = MetricBook::factory()->create();
    $record = app(SaveArchiveRecord::class)->handle(metricInputPayload($book));
    app(SaveArchiveRecord::class)->handle(metricInputPayload($book, ['texts' => ['translation' => 'Апошні пераклад']]), $record);

    expect(Schema::hasTable('archive_record_revisions'))->toBeFalse();
    expect(Schema::hasColumn('archive_records', 'version'))->toBeFalse();
    expect(Schema::hasColumn('archive_records', 'historical_number'))->toBeTrue();
    $this->assertDatabaseCount('archive_records', 1);
    expect($record->fresh()->texts)->toBe(['translation' => 'Апошні пераклад']);
});

test('fresh storage preserves the complete current record and identity without legacy history', function (bool $household) {
    $attributes = $household
        ? ['metric_book_id' => null, 'revision_material_id' => RevisionMaterial::factory()->create()->id, 'record_kind' => 'RevisionHousehold']
        : ['metric_book_id' => MetricBook::factory()->create()->id, 'revision_material_id' => null, 'record_kind' => 'Marriage'];
    $record = ArchiveRecord::factory()->create([
        ...$attributes,
        'texts' => ['transcription' => "  Актуальны тэкст\n\nДругі абзац.  ", 'translation' => 'Актуальны пераклад'],
        'dates' => $household ? [] : [['event' => 'Unspecified', 'year' => null, 'month' => 6, 'day' => 22]],
        'citation' => '  НГАБ 136-13, арк. 24 аб.  ',
        'note' => 'Актуальная заўвага',
    ]);
    $before = collect($record->fresh()->getAttributes())->except(['version'])->all();

    $record->refresh();

    expect($record->fresh()->getAttributes())->toBe($before);
    expect(Schema::hasTable('archive_record_revisions'))->toBeFalse();
    expect(Schema::hasColumn('archive_records', 'version'))->toBeFalse();
    expect(Schema::hasColumn('archive_records', 'historical_number'))->toBeTrue();
    $this->assertDatabaseCount('archive_records', 1);
    expect(app(ReadArchiveRecordInput::class)->handle($record->id))->toMatchArray([
        'archive_record_id' => $record->id,
        ...$attributes,
        'texts' => $record->texts,
        'dates' => $record->dates,
        'citation' => $record->citation,
    ]);
})->with(['metric act' => false, 'revision household' => true]);
