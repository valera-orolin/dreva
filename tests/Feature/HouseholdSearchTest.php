<?php

use App\Models\ArchiveRecord;
use App\Models\RevisionMaterial;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

/** @return array<string, mixed> */
function householdSearchAttributes(RevisionMaterial $material, array $texts): array
{
    return ['metric_book_id' => null, 'revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold', 'texts' => $texts];
}

test('household search matches either text field without case sensitivity and trims the query', function (string $variant) {
    $material = RevisionMaterial::factory()->create();
    $match = ArchiveRecord::factory()->create(householdSearchAttributes($material, [$variant => 'Сям’я Кавальскіх у Дубку']));
    ArchiveRecord::factory()->create(householdSearchAttributes($material, ['translation' => 'Іншая сям’я']));

    $this->actingAs(User::factory()->create())->get(route('archive.materials.show', ['material' => $material, 'q' => '  КАВАЛЬСКІХ  ']))
        ->assertInertia(fn (Assert $page) => $page->where('search', 'КАВАЛЬСКІХ')->where('households.total', 1)->where('households.data.0.id', $match->id)->where('material.records_count', 2));
})->with(['transcription', 'translation']);

test('household search treats SQL pattern characters literally', function (string $literal, string $decoy) {
    $material = RevisionMaterial::factory()->create();
    $match = ArchiveRecord::factory()->create(householdSearchAttributes($material, ['translation' => $literal]));
    ArchiveRecord::factory()->create(householdSearchAttributes($material, ['transcription' => $decoy]));

    $this->actingAs(User::factory()->create())->get(route('archive.materials.show', ['material' => $material, 'q' => $literal]))
        ->assertInertia(fn (Assert $page) => $page->where('households.total', 1)->where('households.data.0.id', $match->id));
})->with([
    'percent' => ['Каваль%скія', 'Кавальскія'],
    'underscore' => ['Каваль_скія', 'Кавальскія'],
    'backslash' => ['Каваль\\скія', 'Кавальскія'],
]);

test('household search stays within its material and excludes other sources and removed rows', function () {
    $material = RevisionMaterial::factory()->create();
    $other = RevisionMaterial::factory()->create();
    $match = ArchiveRecord::factory()->create(householdSearchAttributes($material, ['transcription' => 'Кавальскі']));
    ArchiveRecord::factory()->create(householdSearchAttributes($other, ['translation' => 'Кавальскі']));
    ArchiveRecord::factory()->create([...householdSearchAttributes($material, ['translation' => 'Кавальскі']), 'deleted_at' => now()]);
    ArchiveRecord::factory()->create(['texts' => ['translation' => 'Кавальскі']]);

    $this->actingAs(User::factory()->create())->get(route('archive.materials.show', ['material' => $material, 'q' => 'Кавальскі']))
        ->assertInertia(fn (Assert $page) => $page->where('households.total', 1)->has('households.data', 1)->where('households.data.0.id', $match->id));
});

test('household search pagination retains the query', function () {
    $material = RevisionMaterial::factory()->create();
    ArchiveRecord::factory()->count(21)->create(householdSearchAttributes($material, ['translation' => 'Кавальскі']));

    $this->actingAs(User::factory()->create())->get(route('archive.materials.show', ['material' => $material, 'q' => 'Кавальскі']))
        ->assertInertia(fn (Assert $page) => $page->where('households.total', 21)->has('households.data', 20)->where('households.next_page_url', function (string $url): bool {
            parse_str(parse_url($url, PHP_URL_QUERY), $query);

            return $query === ['q' => 'Кавальскі', 'page' => '2'];
        }));
    $this->get(route('archive.materials.show', ['material' => $material, 'q' => 'Кавальскі', 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->where('search', 'Кавальскі')->where('households.current_page', 2)->has('households.data', 1));
});

test('clearing household search returns the list and invalid queries are rejected', function () {
    $material = RevisionMaterial::factory()->create();
    ArchiveRecord::factory()->count(2)->create(householdSearchAttributes($material, ['translation' => 'Тэкст двара']));
    $this->actingAs(User::factory()->create());

    $this->get(route('archive.materials.show', ['material' => $material, 'q' => '   ']))
        ->assertInertia(fn (Assert $page) => $page->where('search', '')->where('households.total', 2));
    $this->get(route('archive.materials.show', ['material' => $material, 'q' => 'Неіснуючая сям’я']))
        ->assertInertia(fn (Assert $page) => $page->where('households.total', 0)->has('households.data', 0));
    $this->get(route('archive.materials.show', ['material' => $material, 'q' => ['invalid']]))->assertSessionHasErrors('q');
    $this->get(route('archive.materials.show', ['material' => $material, 'q' => str_repeat('a', 256)]))->assertSessionHasErrors('q');
});

test('settlement household search reads both text fields across years independently of the year filter', function (string $variant) {
    $first = RevisionMaterial::factory()->create(['year' => 1795]);
    $second = RevisionMaterial::factory()->create(['settlement_id' => $first->settlement_id, 'year' => 1816]);
    $match = ArchiveRecord::factory()->create(householdSearchAttributes($first, [$variant => 'Сям’я Кавальскіх']));
    $later = ArchiveRecord::factory()->create(householdSearchAttributes($second, [$variant => 'Кавальскіх у іншым годзе']));
    ArchiveRecord::factory()->create(householdSearchAttributes(RevisionMaterial::factory()->create(), ['translation' => 'Кавальскіх']));
    ArchiveRecord::factory()->create([...householdSearchAttributes($first, ['translation' => 'Кавальскіх']), 'deleted_at' => now()]);
    ArchiveRecord::factory()->create(['texts' => ['translation' => 'Кавальскіх']]);
    ArchiveRecord::factory()->create(householdSearchAttributes($first, ['translation' => 'Іншая сям’я']));

    $this->actingAs(User::factory()->create())->get(route('archive.materials.index', ['settlement' => $first->settlement_id, 'q' => '1795', 'household_q' => '  КАВАЛЬСКІХ  ']))
        ->assertInertia(fn (Assert $page) => $page->component('archive/Materials')
            ->where('search', '1795')->where('householdSearch', 'КАВАЛЬСКІХ')
            ->where('materials.total', 1)->where('materials.data.0.id', $first->id)
            ->where('households.total', 2)->has('households.data', 2)
            ->where('households.data.0.id', $match->id)->where('households.data.0.material.year', 1795)
            ->where('households.data.1.id', $later->id)->where('households.data.1.material.year', 1816));
})->with(['transcription', 'translation']);

test('settlement household search treats SQL pattern characters literally', function (string $literal, string $decoy) {
    $material = RevisionMaterial::factory()->create();
    $match = ArchiveRecord::factory()->create(householdSearchAttributes($material, ['translation' => $literal]));
    ArchiveRecord::factory()->create(householdSearchAttributes($material, ['transcription' => $decoy]));

    $this->actingAs(User::factory()->create())->get(route('archive.materials.index', ['settlement' => $material->settlement_id, 'household_q' => $literal]))
        ->assertInertia(fn (Assert $page) => $page->where('households.total', 1)->where('households.data.0.id', $match->id));
})->with([
    'percent' => ['Каваль%скія', 'Кавальскія'],
    'underscore' => ['Каваль_скія', 'Кавальскія'],
    'backslash' => ['Каваль\\скія', 'Кавальскія'],
]);

test('materials and household results paginate independently and retain both searches', function () {
    $first = RevisionMaterial::factory()->create(['year' => 1800]);
    RevisionMaterial::factory()->count(20)
        ->sequence(fn (Sequence $sequence): array => ['year' => 1801 + $sequence->index])
        ->create(['settlement_id' => $first->settlement_id]);
    ArchiveRecord::factory()->count(21)->create(householdSearchAttributes($first, ['translation' => 'Кавальскі']));

    $this->actingAs(User::factory()->create())->get(route('archive.materials.index', ['settlement' => $first->settlement_id, 'q' => '18', 'household_q' => 'Кавальскі', 'page' => 2, 'households_page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->where('materials.current_page', 2)->has('materials.data', 1)
            ->where('households.current_page', 2)->has('households.data', 1)->where('households.total', 21)
            ->where('materials.prev_page_url', function (string $url): bool {
                parse_str(parse_url($url, PHP_URL_QUERY), $query);

                return $query['q'] === '18' && $query['household_q'] === 'Кавальскі' && $query['households_page'] === '2' && $query['page'] === '1';
            })
            ->where('households.prev_page_url', function (string $url): bool {
                parse_str(parse_url($url, PHP_URL_QUERY), $query);

                return $query['q'] === '18' && $query['household_q'] === 'Кавальскі' && $query['households_page'] === '1' && $query['page'] === '2';
            }));
});

test('blank settlement household search hides results and no matches leave materials visible', function () {
    $material = RevisionMaterial::factory()->create();
    ArchiveRecord::factory()->create(householdSearchAttributes($material, ['translation' => 'Іншая сям’я']));
    $this->actingAs(User::factory()->create());

    $this->get(route('archive.materials.index', ['settlement' => $material->settlement_id, 'household_q' => '   ']))
        ->assertInertia(fn (Assert $page) => $page->where('householdSearch', '')->where('households', null)->where('materials.total', 1));
    $this->get(route('archive.materials.index', ['settlement' => $material->settlement_id, 'household_q' => 'Кавальскі']))
        ->assertInertia(fn (Assert $page) => $page->where('households.total', 0)->has('households.data', 0)->where('materials.total', 1));
});

test('settlement household search rejects invalid queries', function (mixed $query) {
    $material = RevisionMaterial::factory()->create();

    $this->actingAs(User::factory()->create())->get(route('archive.materials.index', ['settlement' => $material->settlement_id, 'household_q' => $query]))
        ->assertSessionHasErrors('household_q');
})->with(['array' => [['invalid']], 'too long' => [str_repeat('a', 256)]]);

test('settlement household search requires a verified signed in researcher', function () {
    $material = RevisionMaterial::factory()->create();
    $url = route('archive.materials.index', ['settlement' => $material->settlement_id, 'household_q' => 'Прыватны тэкст']);

    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->create())->get($url)->assertRedirect(route('verification.notice'));
});
