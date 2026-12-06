<?php

use App\Actions\SaveArchiveRecord;
use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\RevisionMaterial;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->withoutVite();
});

test('fresh archive storage preserves current data without obsolete fields', function () {
    $book = MetricBook::factory()->create(['year' => 1815]);
    $material = RevisionMaterial::factory()->create(['year' => 1816]);
    $active = ArchiveRecord::factory()->create([
        'metric_book_id' => $book->id,
        'texts' => ['transcription' => "  Арыгінал\n\nДругі абзац  ", 'translation' => 'Пераклад'],
        'dates' => [['event' => 'Birth', 'year' => null, 'month' => 6, 'day' => 22]],
        'citation' => '  НГАБ 136-13, арк. 24 аб.  ',
        'note' => 'Заўвага акта',
    ]);
    $deleted = ArchiveRecord::factory()->create([
        'metric_book_id' => null,
        'revision_material_id' => $material->id,
        'record_kind' => 'RevisionHousehold',
        'texts' => ['transcription' => 'Тэкст выдаленага двара'],
        'dates' => [],
        'citation' => 'Шыфр выдаленага двара',
        'deleted_at' => now(),
    ]);
    $expectedRecords = [];
    foreach ([$active, $deleted] as $record) {
        $expectedRecords[$record->id] = $record->fresh()->attributesToArray();
    }
    $expectedMaterial = $material->fresh()->attributesToArray();

    $active->refresh();
    $deleted->refresh();

    foreach ([$active, $deleted] as $record) {
        expect($record->fresh()->attributesToArray())->toEqual($expectedRecords[$record->id]);
    }
    expect($material->fresh()->attributesToArray())->toEqual($expectedMaterial);
    expect(Schema::hasColumn('revision_materials', 'revision_number'))->toBeFalse();
    $this->assertDatabaseCount('archive_records', 2);
    $this->assertSoftDeleted($deleted);
});

test('the database rejects reintroducing an excerpt in record text storage', function () {
    $record = ArchiveRecord::factory()->create(['texts' => ['transcription' => 'Захаваны тэкст']]);

    expect(fn () => DB::transaction(fn () => DB::table('archive_records')->where('id', $record->id)->update([
        'texts' => json_encode(['transcription' => 'Захаваны тэкст', 'excerpt' => 'Забароненая выпіска'], JSON_THROW_ON_ERROR),
    ])))->toThrow(QueryException::class);

    expect($record->fresh()->texts)->toBe(['transcription' => 'Захаваны тэкст']);
});

test('metric and household forms reject legacy excerpt payloads on creation and editing', function (bool $household) {
    $parent = $household ? RevisionMaterial::factory()->create() : MetricBook::factory()->create();
    $attributes = $household
        ? ['metric_book_id' => null, 'revision_material_id' => $parent->id, 'record_kind' => 'RevisionHousehold']
        : ['metric_book_id' => $parent->id, 'revision_material_id' => null, 'record_kind' => 'BirthBaptism'];
    $record = ArchiveRecord::factory()->create([...$attributes, 'texts' => ['transcription' => 'Захаваны тэкст']]);
    $payload = [...$attributes, 'texts' => ['transcription' => 'Новая праўка', 'excerpt' => 'Старое поле формы'], 'dates' => []];
    $prefix = $household ? 'archive.households' : 'archive.records';
    $this->actingAs(User::factory()->create());

    $this->post(route($prefix.'.store', $parent), $payload)->assertSessionHasErrors('texts');
    $this->patch(route($prefix.'.update', [$parent, $record]), $payload)->assertSessionHasErrors('texts');

    $this->assertDatabaseCount('archive_records', 1);
    expect($record->fresh()->texts)->toBe(['transcription' => 'Захаваны тэкст']);
})->with(['metric act' => false, 'revision household' => true]);

test('direct record saves reject unsupported text fields without creating a row', function () {
    $book = MetricBook::factory()->create();

    expect(fn () => app(SaveArchiveRecord::class)->handle([
        'metric_book_id' => $book->id,
        'record_kind' => 'BirthBaptism',
        'texts' => ['transcription' => 'Арыгінал', 'translation' => 'Пераклад', 'excerpt' => 'Выдаленая выпіска'],
        'dates' => [],
    ]))->toThrow(ValidationException::class);

    $this->assertDatabaseEmpty('archive_records');
});

test('direct record saves reject an excerpt as the only text without creating a row', function () {
    $book = MetricBook::factory()->create();

    expect(fn () => app(SaveArchiveRecord::class)->handle([
        'metric_book_id' => $book->id,
        'record_kind' => 'BirthBaptism',
        'texts' => ['excerpt' => 'Больш не падтрымліваецца'],
    ]))->toThrow(ValidationException::class);

    $this->assertDatabaseEmpty('archive_records');
});
