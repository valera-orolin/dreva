<?php

use App\Actions\ReadArchiveRecordInput;
use App\Actions\SaveArchiveRecord;
use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\RevisionMaterial;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('household numbers preserve source notation and can be edited or cleared', function () {
    $material = RevisionMaterial::factory()->create();
    $payload = ['texts' => ['translation' => 'Поўны тэкст двара'], 'household_number' => '007а', 'citation' => 'НГАБ, арк. 12'];
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.households.store', $material), $payload)->assertSessionHasNoErrors();
    $record = ArchiveRecord::sole();
    expect($record->household_number)->toBe('007а');
    expect($record->dates)->toBe([]);
    expect(app(ReadArchiveRecordInput::class)->handle($record->id))->toMatchArray(['household_number' => '007а']);
    $this->get(route('archive.households.show', [$material, $record]))->assertInertia(fn (Assert $page) => $page->where('record.household_number', '007а')->where('record.dates', []));

    $this->patch(route('archive.households.update', [$material, $record]), [...$payload, 'household_number' => '008/1'])->assertSessionHasNoErrors();
    expect($record->fresh()->household_number)->toBe('008/1');
    $this->patch(route('archive.households.update', [$material, $record]), [...$payload, 'household_number' => ''])->assertSessionHasNoErrors();
    expect($record->fresh()->household_number)->toBeNull();
    $this->assertDatabaseCount('archive_records', 1);
});

test('an unknown household number may be omitted and a move retains the number', function () {
    $source = RevisionMaterial::factory()->create();
    $target = RevisionMaterial::factory()->create();
    $this->actingAs(User::factory()->create());
    $this->post(route('archive.households.store', $source), ['texts' => ['transcription' => 'Арыгінальны двор']])->assertSessionHasNoErrors();
    $record = ArchiveRecord::sole();
    expect($record->household_number)->toBeNull();
    $record->update(['household_number' => '12']);

    $this->patch(route('archive.households.update', [$source, $record]), ['revision_material_id' => $target->id, 'texts' => ['transcription' => 'Арыгінальны двор']])
        ->assertRedirect(route('archive.households.show', [$target, $record]));

    expect($record->fresh()->household_number)->toBe('12');
    expect($record->fresh()->dates)->toBe([]);
    expect($record->fresh()->revision_material_id)->toBe($target->id);
});

test('household forms reject dates and leave current data intact', function () {
    $material = RevisionMaterial::factory()->create();
    $record = ArchiveRecord::factory()->create(['metric_book_id' => null, 'revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold', 'household_number' => '17']);
    $payload = ['texts' => ['translation' => 'Новы тэкст'], 'household_number' => '18', 'dates' => [['event' => 'Birth', 'year' => 1815, 'month' => 6, 'day' => 12]]];
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.households.store', $material), $payload)->assertSessionHasErrors('dates');
    $this->patch(route('archive.households.update', [$material, $record]), $payload)->assertSessionHasErrors('dates');

    expect($record->fresh()->household_number)->toBe('17');
    expect($record->fresh()->dates)->toBe([]);
    $this->assertDatabaseCount('archive_records', 1);
});

test('invalid household numbers are rejected', function (mixed $number) {
    $material = RevisionMaterial::factory()->create();

    $this->actingAs(User::factory()->create())->post(route('archive.households.store', $material), ['texts' => ['translation' => 'Поўны двор'], 'household_number' => $number])
        ->assertSessionHasErrors('household_number');

    $this->assertDatabaseEmpty('archive_records');
})->with(['array' => [['17']], 'too long' => [str_repeat('1', 256)]]);

test('metric acts retain event dates and reject household numbers', function () {
    $book = MetricBook::factory()->create();
    $dates = [['event' => 'Birth', 'year' => 1815, 'month' => 6, 'day' => 12]];
    $record = ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'dates' => $dates]);

    $this->actingAs(User::factory()->create())->patch(route('archive.records.update', [$book, $record]), ['metric_book_id' => $book->id, 'record_kind' => 'BirthBaptism', 'texts' => ['translation' => 'Тэкст акта'], 'household_number' => '17'])
        ->assertSessionHasErrors('household_number');

    expect($record->fresh()->dates)->toEqual($dates);
    expect($record->fresh()->household_number)->toBeNull();
});

test('direct household saves reject dates without creating a row', function () {
    $material = RevisionMaterial::factory()->create();

    expect(fn () => app(SaveArchiveRecord::class)->handle(['revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold', 'household_number' => '05', 'texts' => ['transcription' => 'Поўны двор'], 'dates' => [['event' => 'Birth', 'year' => 1815, 'month' => null, 'day' => null]]]))->toThrow(ValidationException::class);
    $this->assertDatabaseEmpty('archive_records');
});

test('database constraints keep household dates and metric household numbers out', function (bool $household) {
    $attributes = $household ? ['metric_book_id' => null, 'revision_material_id' => RevisionMaterial::factory()->create()->id, 'record_kind' => 'RevisionHousehold'] : [];
    $record = ArchiveRecord::factory()->create($attributes);
    $change = $household ? ['dates' => json_encode([['event' => 'Birth', 'year' => 1815, 'month' => null, 'day' => null]], JSON_THROW_ON_ERROR)] : ['household_number' => '17'];

    expect(fn () => DB::transaction(fn () => DB::table('archive_records')->where('id', $record->id)->update($change)))->toThrow(QueryException::class);

    expect($record->fresh()->dates)->toBe([]);
    expect($record->fresh()->household_number)->toBeNull();
})->with(['household dates' => true, 'metric household number' => false]);

test('fresh storage retains metric dates and keeps household dates empty', function () {
    $dates = [['event' => 'Birth', 'year' => 1815, 'month' => 6, 'day' => 12]];
    $metric = ArchiveRecord::factory()->create(['dates' => $dates]);
    $material = RevisionMaterial::factory()->create();
    $household = ArchiveRecord::factory()->create(['metric_book_id' => null, 'revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold', 'dates' => [], 'citation' => 'НГАБ 136-13', 'note' => 'Заўвага']);
    $deleted = ArchiveRecord::factory()->create(['metric_book_id' => null, 'revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold', 'dates' => [], 'deleted_at' => now()]);
    $expected = [];
    foreach ([$metric, $household, $deleted] as $record) {
        $expected[$record->id] = [...$record->fresh()->attributesToArray(), 'household_number' => null];
        if ($record->record_kind === 'RevisionHousehold') {
            $expected[$record->id]['dates'] = [];
        }
    }

    $metric->refresh();
    $household->refresh();

    foreach ([$metric, $household, $deleted] as $record) {
        expect($record->fresh()->attributesToArray())->toEqual($expected[$record->id]);
    }
    $this->assertSoftDeleted($deleted);
    $this->assertDatabaseCount('archive_records', 3);
});
