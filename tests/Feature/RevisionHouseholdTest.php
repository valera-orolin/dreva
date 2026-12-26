<?php

use App\Actions\ReadArchiveRecordInput;
use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\Parish;
use App\Models\RevisionMaterial;
use App\Models\Settlement;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

/** @return array<string, mixed> */
function householdPayload(RevisionMaterial $material, array $overrides = []): array
{
    return array_replace([
        'revision_material_id' => $material->id,

        'texts' => ['transcription' => "  Двор № 12\n\nІван, Ганна.\n  "],
        'dates' => [],
        'citation' => '  НГАБ 136-13-1527, арк. 324 аб.  ',
        'note' => null,
    ], $overrides);
}

function createHouseholdThroughHttp($test, RevisionMaterial $material, array $overrides = []): ArchiveRecord
{
    $test->post(route('archive.households.store', $material), householdPayload($material, $overrides))->assertSessionHasNoErrors();

    return ArchiveRecord::query()->orderByDesc('id')->firstOrFail();
}

test('one complete household is saved as one current state with exact text and citation', function () {
    $settlement = Settlement::factory()->create();
    $material = RevisionMaterial::factory()->create(['settlement_id' => $settlement->id, 'year' => null]);
    $this->actingAs(User::factory()->create());
    $text = "  Двор № 12\n\nІван, Ганна.\n  ";
    $citation = '  НГАБ 136-13-1527, арк. 324 аб.  ';
    $record = createHouseholdThroughHttp($this, $material, ['texts' => ['transcription' => $text], 'citation' => $citation, 'note' => 'Заўвага двара']);

    expect($record->record_kind)->toBe('RevisionHousehold');
    expect($record->metric_book_id)->toBeNull();
    expect($record->revision_material_id)->toBe($material->id);
    expect($record->texts)->toBe(['transcription' => $text]);
    expect($record->citation)->toBe($citation);
    expect($record->note)->toBe('Заўвага двара');
    expect($record->getAttributes())->not->toHaveKeys(['version']);
    expect(app(ReadArchiveRecordInput::class)->handle($record->id))->toMatchArray([
        'record_kind' => 'RevisionHousehold',
        'revision_material_id' => $material->id,
        'settlement_id' => $settlement->id,
        'parish_id' => $settlement->parish_id,
        'revision_year' => null,
        'texts' => ['transcription' => $text],
        'citation' => $citation,
    ]);
    $this->get(route('archive.households.show', [$material, $record]))->assertInertia(fn (Assert $page) => $page
        ->component('archive/Record')->where('record.texts.transcription', $text)->where('material.year', null));
});

test('household edits preserve identity and replace its current text and citation', function () {
    $material = RevisionMaterial::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createHouseholdThroughHttp($this, $material, ['texts' => ['transcription' => 'Першапачатковая выпіска']]);
    $recordId = $record->id;

    $this->patch(route('archive.households.update', [$material, $record]), householdPayload($material, [
        'texts' => ['transcription' => 'Выпраўленая выпіска', 'translation' => 'Пераклад двара'],
        'note' => 'Удакладненая заўвага',
        'citation' => 'Новы шыфр двара',
    ]))->assertSessionHasNoErrors();
    $record->refresh();
    expect($record->id)->toBe($recordId);
    expect($record->texts)->toEqual(['transcription' => 'Выпраўленая выпіска', 'translation' => 'Пераклад двара']);
    expect($record->note)->toBe('Удакладненая заўвага')->and($record->citation)->toBe('Новы шыфр двара');
    $this->assertDatabaseCount('archive_records', 1);
    $this->get(route('archive.households.show', [$material, $record]))->assertInertia(fn (Assert $page) => $page
        ->where('record.texts', ['transcription' => 'Выпраўленая выпіска', 'translation' => 'Пераклад двара'])
        ->missing('record.version')->missing('record.historical_number')->missing('revisions'));
    $this->get("/archive/materials/{$material->id}/households/{$record->id}/history")->assertNotFound();
});

test('household edits return to their original list or the current record detail', function (bool $move, string $origin) {
    $material = RevisionMaterial::factory()->create();
    $target = $move ? RevisionMaterial::factory()->create() : $material;
    $this->actingAs(User::factory()->create());
    $record = createHouseholdThroughHttp($this, $material);
    $listUrl = route('archive.materials.show', $material).'?q=Іван&page=2';
    $detailUrl = route('archive.households.show', [$material, $record]);
    $previousUrl = match ($origin) {
        'list' => $listUrl,
        'detail' => $detailUrl,
        'external' => 'https://outside.example'.parse_url($listUrl, PHP_URL_PATH).'?page=2',
    };

    $this->from($previousUrl)->patch(route('archive.households.update', [$material, $record]), householdPayload($target, [
        'note' => 'Праўка са спіса або старонкі двара',
    ]))->assertSessionHasNoErrors()
        ->assertRedirect($origin === 'list' ? $listUrl : route('archive.households.show', [$target, $record]));

    expect($record->fresh())->revision_material_id->toBe($target->id)
        ->note->toBe('Праўка са спіса або старонкі двара');
})->with([false, true])->with(['list', 'detail', 'external']);

test('the household list returns to its last valid filtered page after the last matching household leaves', function (string $change, int $remaining, int $page, int $lastPage) {
    $material = RevisionMaterial::factory()->create();
    $target = $change === 'move' ? RevisionMaterial::factory()->create() : $material;
    $attributes = ['metric_book_id' => null, 'revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold'];
    ArchiveRecord::factory()->count($remaining)->create([...$attributes, 'texts' => ['translation' => 'Патрэбны двор']]);
    $record = ArchiveRecord::factory()->create([...$attributes, 'texts' => ['translation' => 'Патрэбны апошні двор']]);
    ArchiveRecord::factory()->create([...$attributes, 'texts' => ['translation' => 'Іншы тэкст']]);
    $this->actingAs(User::factory()->create());
    $listUrl = route('archive.materials.show', ['material' => $material, 'q' => 'Патрэбны', 'page' => $page]);
    $validUrl = route('archive.materials.show', ['material' => $material, 'q' => 'Патрэбны', 'page' => $lastPage]);
    $this->get($listUrl)->assertInertia(fn (Assert $view) => $view->has('households.data', 1)->where('households.data.0.id', $record->id));

    $this->from($listUrl)->patch(route('archive.households.update', [$material, $record]), householdPayload($target, [
        'texts' => ['translation' => $change === 'search' ? 'Цяпер іншы тэкст' : 'Патрэбны апошні двор'],
    ]))->assertSessionHasNoErrors()->assertRedirect($listUrl);

    $this->get($listUrl)->assertRedirect($validUrl);
    $this->get($validUrl)->assertInertia(fn (Assert $view) => $view
        ->where('households.total', $remaining)->where('households.current_page', $lastPage)->where('households.last_page', $lastPage)
        ->has('households.data', 20)->where('search', 'Патрэбны'));
    expect($record->fresh())->revision_material_id->toBe($target->id);
})->with([
    'move from page two' => ['move', 20, 2, 1],
    'move from page three' => ['move', 40, 3, 2],
    'change matching text' => ['search', 20, 2, 1],
]);

test('an out of range empty household list redirects once to page one', function () {
    $material = RevisionMaterial::factory()->create();
    $this->actingAs(User::factory()->create());
    $emptyUrl = route('archive.materials.show', ['material' => $material, 'q' => 'Няма', 'page' => 2]);
    $validUrl = route('archive.materials.show', ['material' => $material, 'q' => 'Няма', 'page' => 1]);

    $this->get($emptyUrl)->assertRedirect($validUrl);

    $this->get($validUrl)->assertInertia(fn (Assert $view) => $view
        ->where('households.total', 0)->where('households.current_page', 1)->where('households.last_page', 1)
        ->has('households.data', 0)->where('search', 'Няма'));
});

test('moving a household to another material preserves its identity text and citation', function () {
    $settlement = Settlement::factory()->create();
    $source = RevisionMaterial::factory()->create(['settlement_id' => $settlement->id, 'year' => null]);
    $target = RevisionMaterial::factory()->create(['settlement_id' => $settlement->id, 'year' => 1834]);
    $this->actingAs(User::factory()->create());
    $text = '  Поўны тэкст двара з абзацамі.\n\nДругі сказ.  ';
    $citation = 'НГАБ, арк. 12';
    $record = createHouseholdThroughHttp($this, $source, ['texts' => ['transcription' => $text], 'citation' => $citation]);

    $movingPayload = householdPayload($target, [
        'texts' => ['transcription' => $text],
    ]);
    unset($movingPayload['citation']);
    $this->patch(route('archive.households.update', [$source, $record]), $movingPayload)
        ->assertSessionHasNoErrors()->assertRedirect(route('archive.households.show', [$target, $record]));

    $moved = $record->fresh();
    expect($moved->id)->toBe($record->id);
    expect($moved->revision_material_id)->toBe($target->id);
    expect($moved->texts)->toBe(['transcription' => $text]);
    expect($moved->citation)->toBe($citation);
    $this->assertDatabaseCount('archive_records', 1);
    $this->get(route('archive.households.show', [$source, $record]))->assertNotFound();
    $this->get(route('archive.households.show', [$target, $record]))->assertInertia(fn (Assert $page) => $page->where('record.revision_material_id', $target->id));
});

test('moving a household across settlements preserves its identity and exposes the target parish', function () {
    $sourceSettlement = Settlement::factory()->create();
    $targetParish = Parish::factory()->create();
    $targetSettlement = Settlement::factory()->create(['parish_id' => $targetParish->id]);
    $source = RevisionMaterial::factory()->create(['settlement_id' => $sourceSettlement->id]);
    $target = RevisionMaterial::factory()->create(['settlement_id' => $targetSettlement->id]);
    $this->actingAs(User::factory()->create());
    $record = createHouseholdThroughHttp($this, $source, ['texts' => ['transcription' => 'Двор з памылковым населеным пунктам'], 'citation' => 'Шыфр двара']);

    $movingPayload = householdPayload($target, [
        'texts' => ['transcription' => 'Двор з памылковым населеным пунктам'],
    ]);
    unset($movingPayload['citation']);
    $this->patch(route('archive.households.update', [$source, $record]), $movingPayload)->assertSessionHasNoErrors();

    expect($record->fresh()->revision_material_id)->toBe($target->id)
        ->and($record->fresh()->citation)->toBe('Шыфр двара');
    $this->get(route('archive.households.show', [$target, $record]))->assertInertia(fn (Assert $page) => $page
        ->where('record.revision_material_id', $target->id)
        ->where('settlement.id', $targetSettlement->id)
        ->where('parish.id', $targetParish->id));
});

test('exact duplicates warn across metric acts and households and allow an explicit override', function () {
    $text = 'Дакладна аднолькавы тэкст двара і акта';
    $book = MetricBook::factory()->create();
    $record = ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'record_kind' => 'Marriage', 'texts' => ['transcription' => $text]]);
    $material = RevisionMaterial::factory()->create();
    $this->actingAs(User::factory()->create());

    $payload = householdPayload($material, ['texts' => ['transcription' => $text], 'citation' => null]);
    $this->post(route('archive.households.store', $material), $payload)
        ->assertSessionHasErrors(['duplicate' => route('archive.records.show', [$book, $record])]);
    $this->post(route('archive.households.store', $material), [...$payload, 'confirm_duplicate' => true])->assertSessionHasNoErrors();
    $household = ArchiveRecord::query()->where('record_kind', 'RevisionHousehold')->sole();
    expect($household->texts)->toBe(['transcription' => $text]);
    $this->patch(route('archive.households.update', [$material, $household]), [...$payload, 'note' => 'Не захаваць'])
        ->assertSessionHasErrors(['duplicate' => route('archive.records.show', [$book, $record])]);
    expect($household->fresh()->note)->toBeNull();

    $secondBook = MetricBook::factory()->create();
    $householdOnlyText = 'Тэкст, які існуе толькі ў рэвізскім двары';
    $secondMaterial = RevisionMaterial::factory()->create(['settlement_id' => $material->settlement_id, 'year' => 1816]);
    $this->post(route('archive.households.store', $secondMaterial), householdPayload($secondMaterial, ['texts' => ['transcription' => $householdOnlyText], 'citation' => null]))->assertSessionHasNoErrors();
    $metric = [
        'metric_book_id' => $secondBook->id,
        'record_kind' => 'BirthBaptism',
        'texts' => ['translation' => $householdOnlyText],
        'dates' => [],
    ];
    $existingHousehold = $secondMaterial->records()->sole();
    $this->post(route('archive.records.store', $secondBook), $metric)
        ->assertSessionHasErrors(['duplicate' => route('archive.households.show', [$secondMaterial, $existingHousehold])]);
});

test('confirmed deletion removes a household from storage and leaves its material intact', function () {
    $material = RevisionMaterial::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createHouseholdThroughHttp($this, $material, ['texts' => ['transcription' => 'Памылковы двор'], 'citation' => 'Шыфр двара']);
    $recordId = $record->id;

    $this->delete(route('archive.households.destroy', [$material, $record]), ['confirmed' => false])
        ->assertSessionHasErrors('confirmed');
    expect($record->fresh()->deleted_at)->toBeNull();

    $this->delete(route('archive.households.destroy', [$material, $record]), ['confirmed' => true])
        ->assertSessionHasNoErrors()->assertRedirect(route('archive.materials.show', $material));
    $this->assertModelMissing($record);
    $this->assertDatabaseMissing('archive_records', ['id' => $recordId]);
    $this->assertModelExists($material);
    expect(app(ReadArchiveRecordInput::class)->handle($recordId))->toBeNull();
    $this->get(route('archive.households.show', [$material, $record]))->assertNotFound();
    $this->delete(route('archive.households.destroy', [$material, $record]), ['confirmed' => true])->assertNotFound();
    expect(ArchiveRecord::withTrashed()->whereKey($recordId)->exists())->toBeFalse();
    $this->get(route('archive.materials.show', $material))->assertInertia(fn (Assert $page) => $page->where('material.records_count', 0)->missing('material.total_records_count')->has('households.data', 0));
});

test('a deleted household does not trigger a duplicate warning for its stored text', function () {
    $material = RevisionMaterial::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createHouseholdThroughHttp($this, $material, ['texts' => ['transcription' => 'Тэкст памылковага двара']]);
    $this->delete(route('archive.households.destroy', [$material, $record]), ['confirmed' => true])
        ->assertSessionHasNoErrors();

    $this->post(route('archive.households.store', $material), householdPayload($material, ['texts' => ['transcription' => 'Тэкст памылковага двара']]))
        ->assertSessionHasNoErrors();

    expect($material->records()->count())->toBe(1);
    expect($material->records()->withTrashed()->count())->toBe(1);
});

test('household mutations reject a mismatched material context and invalid source kinds', function () {
    $material = RevisionMaterial::factory()->create();
    $wrong = RevisionMaterial::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createHouseholdThroughHttp($this, $material);

    $this->get(route('archive.households.show', [$wrong, $record]))->assertNotFound();
    $this->get("/archive/materials/{$wrong->id}/households/{$record->id}/history")->assertNotFound();
    $this->patch(route('archive.households.update', [$wrong, $record]), householdPayload($wrong))->assertNotFound();
    $this->delete(route('archive.households.destroy', [$wrong, $record]), ['confirmed' => true])->assertNotFound();
    $this->post(route('archive.households.store', $material), [...householdPayload($wrong), 'revision_material_id' => $wrong->id])->assertNotFound();
    $this->post(route('archive.households.store', $material), [...householdPayload($material), 'record_kind' => 'Marriage'])->assertSessionHasErrors('record_kind');
    $this->patch(route('archive.households.update', [$material, $record]), [...householdPayload($material), 'revision_material_id' => 999999])
        ->assertSessionHasErrors('revision_material_id');
    expect($record->fresh()->revision_material_id)->toBe($material->id);
});

test('households require one material and one nonblank text without inventing attribution', function () {
    $material = RevisionMaterial::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.households.store', $material), householdPayload($material, ['texts' => ['transcription' => '   ', 'translation' => '']]))
        ->assertSessionHasErrors('texts');
    $this->post(route('archive.households.store', $material), householdPayload($material, ['texts' => ['unknown' => 'Тэкст']]))
        ->assertSessionHasErrors('texts');
    $this->assertDatabaseEmpty('archive_records');
});

test('later household edits replace the current state and allow confirmed deletion without version tokens', function () {
    $source = RevisionMaterial::factory()->create();
    $target = RevisionMaterial::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createHouseholdThroughHttp($this, $source, ['texts' => ['transcription' => 'Пачатковы тэкст']]);

    $this->patch(route('archive.households.update', [$source, $record]), householdPayload($source, [
        'texts' => ['transcription' => 'Першая праўка'],
    ]))->assertSessionHasNoErrors();
    $this->patch(route('archive.households.update', [$source, $record]), householdPayload($target, [
        'texts' => ['transcription' => 'Апошняя праўка'],
    ]))->assertSessionHasNoErrors();

    expect($record->fresh()->revision_material_id)->toBe($target->id);
    expect($record->fresh()->texts)->toBe(['transcription' => 'Апошняя праўка']);
    $this->assertDatabaseCount('archive_records', 1);
    $this->delete(route('archive.households.destroy', [$target, $record]), ['confirmed' => true])
        ->assertSessionHasNoErrors();
    $this->assertModelMissing($record);
    $this->assertDatabaseMissing('archive_records', ['id' => $record->id]);
});

test('record persistence failures roll back household creates edits moves and deletions', function (string $operation) {
    $source = RevisionMaterial::factory()->create();
    $target = RevisionMaterial::factory()->create();
    $this->actingAs(User::factory()->create());
    $record = createHouseholdThroughHttp($this, $source, ['texts' => ['transcription' => 'Захаваны двор'], 'citation' => 'Захаваны шыфр']);
    $event = 'eloquent.'.($operation === 'delete' ? 'deleted' : 'saved').': '.ArchiveRecord::class;
    app('events')->listen($event, function (): never {
        throw new RuntimeException('Injected household persistence failure');
    });
    try {
        $response = match ($operation) {
            'create' => $this->post(route('archive.households.store', $source), householdPayload($source, ['texts' => ['transcription' => 'Новы двор']])),
            'edit' => $this->patch(route('archive.households.update', [$source, $record]), householdPayload($source, ['texts' => ['translation' => 'Памылковая праўка'], 'citation' => 'Новы шыфр'])),
            'move' => $this->patch(route('archive.households.update', [$source, $record]), householdPayload($target, ['texts' => ['transcription' => 'Захаваны двор']])),
            'delete' => $this->delete(route('archive.households.destroy', [$source, $record]), ['confirmed' => true]),
        };
        $response->assertSessionHasErrors('general');
    } finally {
        app('events')->forget($event);
    }

    $this->assertDatabaseCount('archive_records', 1);
    expect($record->fresh()->texts)->toBe(['transcription' => 'Захаваны двор']);
    expect($record->fresh()->citation)->toBe('Захаваны шыфр');
    expect($record->fresh()->revision_material_id)->toBe($source->id);
    expect($record->fresh()->deleted_at)->toBeNull();
})->with(['create', 'edit', 'move', 'delete']);

test('household deletion permanently removes only the selected household', function () {
    $material = RevisionMaterial::factory()->create();
    $household = ['metric_book_id' => null, 'revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold'];
    $active = ArchiveRecord::factory()->create([...$household, 'household_number' => '12']);
    $removed = ArchiveRecord::factory()->create([...$household, 'household_number' => '13']);
    $metric = ArchiveRecord::factory()->create();
    $removedMetric = ArchiveRecord::factory()->create(['deleted_at' => now()]);

    $this->actingAs(User::factory()->create())
        ->delete(route('archive.households.destroy', [$material, $removed]), ['confirmed' => true])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseMissing('archive_records', ['id' => $removed->id]);
    $this->assertModelExists($active);
    expect($active->fresh()->household_number)->toBe('12');
    $this->assertModelExists($metric);
    $this->assertSoftDeleted($removedMetric);
    $this->assertModelExists($material);
    $this->assertDatabaseCount('archive_records', 3);
});
