<?php

use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\Parish;
use App\Models\RevisionMaterial;
use App\Models\Settlement;
use App\Models\Surname;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutVite();
});

test('guests and unverified accounts cannot read or mutate any archive surface', function (bool $unverified) {
    $book = MetricBook::factory()->create();
    $record = ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'texts' => ['transcription' => 'PRIVATE_ARCHIVE_TEXT']]);
    $settlement = Settlement::factory()->create(['parish_id' => $book->parish_id]);
    $material = RevisionMaterial::factory()->create(['settlement_id' => $settlement->id]);
    $household = ArchiveRecord::factory()->create(['metric_book_id' => null, 'revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold', 'texts' => ['transcription' => 'PRIVATE_HOUSEHOLD_TEXT']]);
    if ($unverified) {
        $this->actingAs(User::factory()->unverified()->create());
    }
    $destination = route($unverified ? 'verification.notice' : 'login');
    $surname = Surname::factory()->hasAttached($book->parish)->create(['name_be' => 'PRIVATE_SURNAME']);
    $requests = [
        ['get', route('archive.surnames.index'), []],
        ['get', route('archive.surnames.show', $surname), []],
        ['post', route('archive.surnames.store'), ['name_be' => 'Injected', 'alternative_names' => []]],
        ['patch', route('archive.surnames.update', $surname), ['name_be' => 'Injected', 'alternative_names' => []]],
        ['delete', route('archive.surnames.destroy', $surname), ['confirmed' => true]],
        ['get', route('archive.parish-surnames.index', $book->parish_id), []],
        ['get', route('archive.parish-surnames.show', [$book->parish_id, $surname]), []],
        ['get', route('archive.parish-surnames.export', [$book->parish_id, 'language' => 'be']), []],
        ['post', route('archive.parish-surnames.store', $book->parish_id), ['name_be' => 'Injected', 'alternative_names' => []]],
        ['post', route('archive.parish-surnames.attach', $book->parish_id), ['surname_id' => $surname->id]],
        ['patch', route('archive.parish-surnames.update', [$book->parish_id, $surname]), ['name_be' => 'Injected', 'alternative_names' => []]],
        ['delete', route('archive.parish-surnames.destroy', [$book->parish_id, $surname]), ['confirmed' => true]],
        ['get', route('archive.parishes.index'), []],
        ['get', route('archive.parishes.show', $book->parish_id), []],
        ['get', route('archive.parishes.books', $book->parish_id), []],
        ['get', route('archive.settlements.index', $book->parish_id), []],
        ['get', route('archive.settlements.export', $book->parish_id), []],
        ['get', route('archive.settlements.show', $settlement), []],
        ['get', route('archive.materials.index', $settlement), []],
        ['get', route('archive.materials.show', $material), []],
        ['delete', route('archive.materials.destroy', $material), []],
        ['get', route('archive.households.show', [$material, $household]), []],
        ['get', route('archive.books.show', $book), []],
        ['get', route('archive.records.show', [$book, $record]), []],
        ['post', route('archive.parishes.store'), ['name_be' => 'Injected']],
        ['patch', route('archive.parishes.update', $book->parish_id), ['name_be' => 'Injected']],
        ['delete', route('archive.parishes.destroy', $book->parish_id), []],
        ['post', route('archive.settlements.store', $book->parish_id), ['parish_id' => $book->parish_id, 'name_be' => 'Injected settlement']],
        ['patch', route('archive.settlements.update', $settlement), ['parish_id' => $book->parish_id, 'name_be' => 'Injected settlement']],
        ['delete', route('archive.settlements.destroy', $settlement), []],
        ['post', route('archive.materials.store', $settlement), ['year' => 1815]],
        ['patch', route('archive.materials.update', $material), ['settlement_id' => $settlement->id, 'year' => 1816]],
        ['post', route('archive.households.store', $material), ['revision_material_id' => $material->id, 'texts' => ['transcription' => 'Injected'], 'dates' => []]],
        ['patch', route('archive.households.update', [$material, $household]), ['revision_material_id' => $material->id, 'texts' => ['transcription' => 'Injected'], 'dates' => []]],
        ['delete', route('archive.households.destroy', [$material, $household]), ['confirmed' => true]],
        ['post', route('archive.books.store'), ['parish_id' => $book->parish_id, 'year' => 1815]],
        ['patch', route('archive.books.update', $book), ['parish_id' => $book->parish_id, 'year' => 1816]],
        ['delete', route('archive.books.destroy', $book), []],
        ['post', route('archive.records.store', $book), ['metric_book_id' => $book->id, 'record_kind' => 'Marriage', 'texts' => ['translation' => 'PRIVATE_ARCHIVE_TEXT'], 'dates' => []]],
        ['patch', route('archive.records.update', [$book, $record]), ['metric_book_id' => $book->id, 'record_kind' => 'Marriage', 'texts' => ['translation' => 'Injected'], 'dates' => []]],
        ['delete', route('archive.records.destroy', [$book, $record]), ['confirmed' => true]],
    ];
    foreach ($requests as [$method, $url, $payload]) {
        $response = $this->{$method}($url, $payload);
        $response->assertRedirect($destination)->assertDontSee('PRIVATE_ARCHIVE_TEXT')->assertDontSee('PRIVATE_HOUSEHOLD_TEXT')->assertDontSee('PRIVATE_SURNAME');
    }
    $this->assertDatabaseCount('surnames', 1);
    expect($surname->fresh()->name_be)->toBe('PRIVATE_SURNAME');
    expect($surname->parishes()->count())->toBe(1);
    $this->assertDatabaseCount('archive_records', 2);
    expect($record->fresh()->texts)->toBe(['transcription' => 'PRIVATE_ARCHIVE_TEXT']);
    expect($household->fresh()->texts)->toBe(['transcription' => 'PRIVATE_HOUSEHOLD_TEXT']);
    expect($record->fresh()->deleted_at)->toBeNull();
    expect($household->fresh()->deleted_at)->toBeNull();
})->with(['guest' => false, 'unverified' => true]);

test('records must match the book in every nested route', function () {
    $book = MetricBook::factory()->create();
    $wrong = MetricBook::factory()->create();
    $record = ArchiveRecord::factory()->create(['metric_book_id' => $book->id]);
    $this->actingAs(User::factory()->create());
    $this->get(route('archive.records.show', [$wrong, $record]))->assertNotFound();
    $this->get("/archive/books/{$wrong->id}/records/{$record->id}/history")->assertNotFound();
    $this->patch(route('archive.records.update', [$wrong, $record]), ['metric_book_id' => $wrong->id, 'record_kind' => 'Marriage', 'texts' => ['transcription' => 'Injected'], 'dates' => []])->assertNotFound();
    $this->delete(route('archive.records.destroy', [$wrong, $record]), ['confirmed' => true])->assertNotFound();
    $this->post(route('archive.records.store', $book), ['metric_book_id' => $wrong->id, 'record_kind' => 'Marriage', 'texts' => ['transcription' => 'Injected'], 'dates' => []])->assertNotFound();
    expect($record->fresh()->metric_book_id)->toBe($book->id);
    $this->assertDatabaseCount('archive_records', 1);
});

test('record detail loads the record and each ancestor once', function (string $parentModel, string $parentKey, string $kind, string $routeName, int $queryCount) {
    $parent = $parentModel::factory()->create();
    $record = ArchiveRecord::factory()->create([
        'metric_book_id' => null,
        'revision_material_id' => null,
        $parentKey => $parent->id,
        'record_kind' => $kind,
    ]);
    $this->actingAs(User::factory()->create());
    $this->expectsDatabaseQueryCount($queryCount);

    $this->get(route($routeName, [$parent, $record]))->assertOk();
})->with([
    'metric act' => [MetricBook::class, 'metric_book_id', 'Marriage', 'archive.records.show', 3],
    'revision household' => [RevisionMaterial::class, 'revision_material_id', 'RevisionHousehold', 'archive.households.show', 4],
]);

test('malformed archive route ids cannot select an existing book by numeric prefix', function () {
    $book = MetricBook::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('archive.books.show', $book->id.'invalid'))
        ->assertNotFound();
});

dataset('archive record mutations', [
    'update metric act' => ['patch', 'archive.records.update', MetricBook::class, 'metric_book_id', 'Marriage'],
    'delete metric act' => ['delete', 'archive.records.destroy', MetricBook::class, 'metric_book_id', 'Marriage'],
    'update revision household' => ['patch', 'archive.households.update', RevisionMaterial::class, 'revision_material_id', 'RevisionHousehold'],
    'delete revision household' => ['delete', 'archive.households.destroy', RevisionMaterial::class, 'revision_material_id', 'RevisionHousehold'],
]);

test('record mutations load the target once under a lock', function (string $method, string $routeName, string $parentModel, string $parentKey, string $kind) {
    $parent = $parentModel::factory()->create();
    $record = ArchiveRecord::factory()->create([
        'metric_book_id' => null,
        'revision_material_id' => null,
        $parentKey => $parent->id,
        'record_kind' => $kind,
    ]);
    $this->actingAs(User::factory()->create());

    $recordLookups = [];
    DB::listen(function (QueryExecuted $query) use (&$recordLookups): void {
        if (str_starts_with($query->sql, 'select * from "archive_records" where "archive_records"."id" =')) {
            $recordLookups[] = $query->sql;
        }
    });
    $this->{$method}(route($routeName, [$parent, $record]), [
        $parentKey => $parent->id,
        'record_kind' => $kind,
        'texts' => ['transcription' => 'Updated text'],
        'confirmed' => true,
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($recordLookups)->toHaveCount(1);
    expect($recordLookups[0])->toEndWith('for update');
})->with('archive record mutations');

test('mutating a missing record returns 404 even with an invalid payload', function (string $method, string $routeName, string $parentModel, string $parentKey, string $kind) {
    $parent = $parentModel::factory()->create();

    $this->actingAs(User::factory()->create())
        ->json(strtoupper($method), route($routeName, [$parent, PHP_INT_MAX]))
        ->assertNotFound();
})->with('archive record mutations');

test('moving an archive record checks the target source once', function (string $routeName, string $parentModel, string $parentKey, string $kind, string $table) {
    $parent = $parentModel::factory()->create();
    $target = $parentModel::factory()->create();
    $record = ArchiveRecord::factory()->create([
        'metric_book_id' => null,
        $parentKey => $parent->id,
        'record_kind' => $kind,
        'citation' => 'Захаваны шыфр',
    ]);
    $this->actingAs(User::factory()->create());

    $targetChecks = [];
    DB::listen(function (QueryExecuted $query) use ($table, &$targetChecks): void {
        if (str_starts_with($query->sql, 'select exists(') && str_contains($query->sql, 'from "'.$table.'"')) {
            $targetChecks[] = $query->bindings;
        }
    });
    $this->patch(route($routeName, [$parent, $record]), [
        $parentKey => (string) $target->id,
        'record_kind' => $kind,
        'texts' => ['translation' => '  Новы тэкст  ', 'transcription' => '  '],
    ])->assertSessionHasNoErrors();

    expect($targetChecks)->toBe([[$target->id]]);
    $record->refresh();
    expect($record->{$parentKey})->toBe($target->id);
    expect($record->texts)->toBe(['translation' => '  Новы тэкст  ']);
    expect($record->citation)->toBe('Захаваны шыфр');
})->with([
    'metric act' => ['archive.records.update', MetricBook::class, 'metric_book_id', 'Marriage', 'metric_books'],
    'revision household' => ['archive.households.update', RevisionMaterial::class, 'revision_material_id', 'RevisionHousehold', 'revision_materials'],
]);

test('archive pages load their route resource once', function (string $model, string $routeName, int $queryCount) {
    $resource = $model::factory()->create();
    $this->actingAs(User::factory()->create());
    $this->expectsDatabaseQueryCount($queryCount);

    $this->get(route($routeName, $resource))->assertOk();
})->with([
    'parish' => [Parish::class, 'archive.parishes.show', 1],
    'parish books' => [Parish::class, 'archive.parishes.books', 2],
    'parish settlements' => [Parish::class, 'archive.settlements.index', 2],
    'parish surnames' => [Parish::class, 'archive.parish-surnames.index', 2],
    'book' => [MetricBook::class, 'archive.books.show', 3],
    'settlement' => [Settlement::class, 'archive.settlements.show', 2],
    'settlement materials' => [Settlement::class, 'archive.materials.index', 3],
    'revision material' => [RevisionMaterial::class, 'archive.materials.show', 4],
    'surname' => [Surname::class, 'archive.surnames.show', 2],
]);

test('parish surname detail loads the parish and scoped surname once', function () {
    $parish = Parish::factory()->create();
    $surname = Surname::factory()->hasAttached($parish)->create();
    $this->actingAs(User::factory()->create());
    $this->expectsDatabaseQueryCount(3);

    $this->get(route('archive.parish-surnames.show', [$parish, $surname]))->assertOk();
});

test('a missing book returns 404 before invalid search parameters are reported', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('archive.books.show', ['book' => PHP_INT_MAX, 'q' => ['invalid']]))->assertNotFound();
});

test('logout closes archive reads and public pages receive no research props', function () {
    $record = ArchiveRecord::factory()->create(['texts' => ['transcription' => 'PRIVATE_ARCHIVE_TEXT'], 'citation' => 'PRIVATE_ARCHIVE_CITATION']);
    $this->actingAs(User::factory()->create());
    $this->post(route('logout'))->assertRedirect(route('home'));
    $this->get(route('archive.records.show', [$record->metric_book_id, $record]))->assertRedirect(route('login'))->assertDontSee('PRIVATE_ARCHIVE_TEXT');
    $this->get(route('home'))->assertRedirect(route('login'))->assertDontSee('PRIVATE_ARCHIVE_TEXT')->assertDontSee('PRIVATE_ARCHIVE_CITATION');
    $this->get(route('login'))->assertDontSee('PRIVATE_ARCHIVE_TEXT')->assertDontSee('PRIVATE_ARCHIVE_CITATION');
});

test('public errors never reveal archived research content', function () {
    $record = ArchiveRecord::factory()->create(['texts' => ['transcription' => 'PRIVATE_ARCHIVE_TEXT']]);
    $this->get('/archive/nonexistent')->assertNotFound()->assertDontSee('PRIVATE_ARCHIVE_TEXT');
    $this->getJson("/archive/books/{$record->metric_book_id}/records/{$record->id}/history")->assertNotFound()->assertDontSee('PRIVATE_ARCHIVE_TEXT');
});

test('authenticated home redirects without exposing archive data in its response', function () {
    ArchiveRecord::factory()->create(['texts' => ['transcription' => 'PRIVATE_ARCHIVE_TEXT'], 'citation' => 'PRIVATE_ARCHIVE_CITATION']);
    $this->actingAs(User::factory()->create());
    $this->get(route('home'))->assertRedirect(route('archive.parishes.index'))->assertDontSee('PRIVATE_ARCHIVE_TEXT')->assertDontSee('PRIVATE_ARCHIVE_CITATION');
});

test('removed record history URLs expose no current or earlier research content', function () {
    $book = MetricBook::factory()->create();
    $record = ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'texts' => ['transcription' => 'PRIVATE_ARCHIVE_TEXT']]);
    $material = RevisionMaterial::factory()->create();
    $household = ArchiveRecord::factory()->create(['metric_book_id' => null, 'revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold', 'texts' => ['transcription' => 'PRIVATE_HOUSEHOLD_TEXT']]);
    $this->actingAs(User::factory()->create());

    $this->get("/archive/books/{$book->id}/records/{$record->id}/history")->assertNotFound()->assertDontSee('PRIVATE_ARCHIVE_TEXT');
    $this->get("/archive/materials/{$material->id}/households/{$household->id}/history")->assertNotFound()->assertDontSee('PRIVATE_HOUSEHOLD_TEXT');
});
