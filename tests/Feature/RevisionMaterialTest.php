<?php

use App\Models\ArchiveRecord;
use App\Models\Parish;
use App\Models\RevisionMaterial;
use App\Models\Settlement;
use App\Models\User;
use App\Repositories\ArchiveSourceInUse;
use App\Repositories\RevisionMaterialRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

/** @return array<string, mixed> */
function revisionMaterialPayload(Settlement $settlement, array $overrides = []): array
{
    return array_replace(['settlement_id' => $settlement->id, 'year' => null], $overrides);
}

test('revision materials keep unknown or known years and derive their parish through the settlement', function () {
    $parish = Parish::factory()->create();
    $settlement = Settlement::factory()->create(['parish_id' => $parish->id]);
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.materials.store', $settlement), ['year' => null])->assertSessionHasNoErrors();
    $unknown = RevisionMaterial::query()->orderByDesc('id')->firstOrFail();
    expect($unknown->settlement_id)->toBe($settlement->id)->and($unknown->year)->toBeNull();

    $this->post(route('archive.materials.store', $settlement), revisionMaterialPayload($settlement, ['year' => 1816]))
        ->assertSessionHasNoErrors();
    $known = RevisionMaterial::query()->orderByDesc('id')->firstOrFail();
    expect($known->year)->toBe(1816);

    $this->get(route('archive.materials.show', $unknown))->assertInertia(fn (Assert $page) => $page
        ->component('archive/Material')
        ->where('material.year', null)
        ->missing('material.revision_number')
        ->where('material.settlement_id', $settlement->id)
        ->where('settlement.id', $settlement->id)
        ->where('parish.id', $parish->id));
    $this->get(route('archive.materials.index', $settlement))->assertInertia(fn (Assert $page) => $page
        ->component('archive/Materials')->where('materials.total', 2));
});

test('known and unknown revision years are unique within each settlement', function () {
    $settlement = Settlement::factory()->create();
    $other = Settlement::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.materials.store', $settlement), ['year' => 1816])->assertSessionHasNoErrors();
    $this->post(route('archive.materials.store', $settlement), ['year' => 1816])
        ->assertSessionHasErrors(['year' => 'Рэвізская казка гэтага населенага пункта за гэты год ужо існуе.']);
    $this->post(route('archive.materials.store', $other), ['year' => 1816])->assertSessionHasNoErrors();
    $this->post(route('archive.materials.store', $settlement), ['year' => 1817])->assertSessionHasNoErrors();
    $this->post(route('archive.materials.store', $settlement), ['year' => null])->assertSessionHasNoErrors();
    $this->post(route('archive.materials.store', $other), ['year' => null])->assertSessionHasNoErrors();

    $this->assertDatabaseCount('revision_materials', 5);
});

test('a second unknown year material is rejected for every empty year input', function (array $payload) {
    $material = RevisionMaterial::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.materials.store', $material->settlement_id), $payload)
        ->assertSessionHasErrors(['year' => 'Рэвізская казка гэтага населенага пункта без пазначанага года ўжо існуе.']);

    $this->assertDatabaseCount('revision_materials', 1);
    $this->assertModelExists($material);
})->with([
    'omitted year' => [[]],
    'null year' => [['year' => null]],
    'empty year' => [['year' => '']],
]);

test('revision year edits exclude the current material but cannot acquire an occupied year', function () {
    $existing = RevisionMaterial::factory()->create(['year' => 1816]);
    $material = RevisionMaterial::factory()->create(['settlement_id' => $existing->settlement_id]);
    $record = ArchiveRecord::factory()->create(['metric_book_id' => null, 'revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold']);
    $this->actingAs(User::factory()->create());

    $this->patch(route('archive.materials.update', $material), ['year' => 1816])
        ->assertSessionHasErrors(['year' => 'Рэвізская казка гэтага населенага пункта за гэты год ужо існуе.']);

    expect($material->fresh())->year->toBeNull();
    expect($record->fresh()->revision_material_id)->toBe($material->id);
    $this->patch(route('archive.materials.update', $existing), ['year' => 1816])->assertSessionHasNoErrors();
    expect($existing->fresh())->year->toBe(1816);
    $this->patch(route('archive.materials.update', $existing), ['year' => null])
        ->assertSessionHasErrors(['year' => 'Рэвізская казка гэтага населенага пункта без пазначанага года ўжо існуе.']);
    expect($existing->fresh())->year->toBe(1816);

    $this->patch(route('archive.materials.update', $material), ['year' => 1817])->assertSessionHasNoErrors();
    $this->patch(route('archive.materials.update', $existing), ['year' => null])->assertSessionHasNoErrors();
    expect($existing->fresh())->year->toBeNull();
    expect($record->fresh()->revision_material_id)->toBe($material->id);
});

test('year edits can retain the current year while an unknown year material exists', function (?int $year, array $payload) {
    $material = RevisionMaterial::factory()->create(['year' => $year]);
    if ($year !== null) {
        RevisionMaterial::factory()->create(['settlement_id' => $material->settlement_id]);
    }
    $this->actingAs(User::factory()->create());

    $this->patch(route('archive.materials.update', $material), [...$payload])->assertSessionHasNoErrors();

    expect($material->fresh())->year->toBe($year);
})->with([
    'retain unknown year implicitly' => [null, []],
    'retain unknown year explicitly' => [null, ['year' => null]],
    'retain known year implicitly' => [1816, []],
]);

test('the database rejects competing materials for one settlement and known or unknown year', function (?int $year) {
    $material = RevisionMaterial::factory()->create(['year' => $year]);

    expect(fn () => DB::transaction(fn () => RevisionMaterial::factory()->create([
        'settlement_id' => $material->settlement_id, 'year' => $year,
    ])))->toThrow(UniqueConstraintViolationException::class);

    $this->assertDatabaseCount('revision_materials', 1);
})->with([1816, null]);

test('the revision material repository reports a reference conflict on delete', function () {
    $material = RevisionMaterial::factory()->create();
    ArchiveRecord::factory()->create(['metric_book_id' => null, 'revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold']);

    expect(fn () => DB::transaction(fn () => app(RevisionMaterialRepository::class)->delete($material->id)))
        ->toThrow(ArchiveSourceInUse::class);

    $this->assertModelExists($material);
});

test('a year conflict appearing after validation returns a visible error without changing the material', function (bool $editing, ?int $year) {
    $settlement = Settlement::factory()->create();
    $initialYear = $year === null ? 1817 : null;
    $material = $editing ? RevisionMaterial::factory()->create(['settlement_id' => $settlement->id, 'year' => $initialYear]) : null;
    $event = 'eloquent.'.($editing ? 'updating' : 'creating').': '.RevisionMaterial::class;
    app('events')->listen($event, function () use ($event, $settlement, $year): void {
        app('events')->forget($event);
        RevisionMaterial::factory()->create(['settlement_id' => $settlement->id, 'year' => $year]);
    });
    $this->actingAs(User::factory()->create());

    try {
        $response = $material === null
            ? $this->post(route('archive.materials.store', $settlement), ['year' => $year])
            : $this->patch(route('archive.materials.update', $material), ['year' => $year]);
        $response->assertSessionHasErrors(['year' => $year === null
            ? 'Рэвізская казка гэтага населенага пункта без пазначанага года ўжо існуе.'
            : 'Рэвізская казка гэтага населенага пункта за гэты год ужо існуе.']);
    } finally {
        app('events')->forget($event);
    }

    $this->assertDatabaseCount('revision_materials', $editing ? 1 : 0);
    if ($material !== null) {
        expect($material->fresh())->year->toBe($initialYear);
    }
})->with([false, true])->with([1816, null]);

test('revision material metadata can be completed later without version tokens', function () {
    $settlement = Settlement::factory()->create();
    $material = RevisionMaterial::factory()->create(['settlement_id' => $settlement->id]);
    $this->actingAs(User::factory()->create());

    $this->patch(route('archive.materials.update', $material), ['year' => 1817])
        ->assertSessionHasNoErrors();
    expect($material->fresh()->year)->toBe(1817)->and($material->fresh()->settlement_id)->toBe($settlement->id);

    $this->patch(route('archive.materials.update', $material), revisionMaterialPayload($settlement, ['year' => 1818]))
        ->assertSessionHasNoErrors();
    expect($material->fresh()->year)->toBe(1818);

    $other = Settlement::factory()->create();
    $this->patch(route('archive.materials.update', $material), revisionMaterialPayload($other))
        ->assertSessionHasErrors('settlement_id');
    expect($material->fresh()->settlement_id)->toBe($settlement->id);
});

test('revision material creation is scoped to the selected settlement and rejects invalid metadata', function () {
    $selected = Settlement::factory()->create();
    $other = Settlement::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.materials.store', $selected), revisionMaterialPayload($other))->assertNotFound();
    $this->post(route('archive.materials.store', $selected), ['year' => 0])->assertSessionHasErrors('year');
    $this->post(route('archive.materials.store', $selected), ['year' => 10000])->assertSessionHasErrors('year');
    $this->assertDatabaseEmpty('revision_materials');
});

test('material lists stay inside the selected settlement and show unknown years without merging them', function () {
    $settlement = Settlement::factory()->create();
    $other = Settlement::factory()->create();
    $unknown = RevisionMaterial::factory()->create(['settlement_id' => $settlement->id, 'year' => null]);
    $known = RevisionMaterial::factory()->create(['settlement_id' => $settlement->id, 'year' => 1819]);
    RevisionMaterial::factory()->create(['settlement_id' => $other->id, 'year' => 1819]);
    ArchiveRecord::factory()->create([
        'metric_book_id' => null,
        'revision_material_id' => $unknown->id,
        'record_kind' => 'RevisionHousehold',
    ]);
    ArchiveRecord::factory()->create([
        'metric_book_id' => null,
        'revision_material_id' => $unknown->id,
        'record_kind' => 'RevisionHousehold',
        'deleted_at' => now(),
    ]);
    $this->actingAs(User::factory()->create());

    $response = $this->get(route('archive.materials.index', $settlement))->assertInertia(fn (Assert $page) => $page
        ->where('materials.total', 2)->where('materials.data.1.id', $unknown->id)->where('materials.data.1.year', null)->where('materials.data.1.records_count', 1));
    expect(collect($response->inertiaProps('materials.data'))->pluck('settlement_id')->unique()->all())->toBe([$settlement->id]);
    expect(collect($response->inertiaProps('materials.data'))->pluck('id')->all())->toEqualCanonicalizing([$unknown->id, $known->id]);

    $this->get(route('archive.materials.show', $unknown))->assertInertia(fn (Assert $page) => $page
        ->where('material.records_count', 1)->missing('material.total_records_count')->has('households.data', 1));
});

test('material year search stays in the selected settlement and accepts year fragments', function () {
    $settlement = Settlement::factory()->create();
    $other = Settlement::factory()->create();
    $known = RevisionMaterial::factory()->create(['settlement_id' => $settlement->id, 'year' => 1816]);
    RevisionMaterial::factory()->create(['settlement_id' => $settlement->id, 'year' => 1900]);
    RevisionMaterial::factory()->create(['settlement_id' => $settlement->id, 'year' => null]);
    RevisionMaterial::factory()->create(['settlement_id' => $other->id, 'year' => 1816]);
    $this->actingAs(User::factory()->create());

    $this->get(route('archive.materials.index', [$settlement, 'q' => '1816']))
        ->assertInertia(fn (Assert $page) => $page->where('materials.total', 1)->where('materials.data.0.id', $known->id));
    $this->get(route('archive.materials.index', [$settlement, 'q' => '18']))
        ->assertInertia(fn (Assert $page) => $page->where('materials.total', 1)->where('materials.data.0.id', $known->id));
    $this->get(route('archive.materials.index', [$settlement, 'q' => '']))
        ->assertInertia(fn (Assert $page) => $page->where('materials.total', 3));
});

test('material year search rejects nonnumeric or overlong queries', function (mixed $query) {
    $settlement = Settlement::factory()->create();
    $material = RevisionMaterial::factory()->create(['settlement_id' => $settlement->id, 'year' => 1816]);
    $this->actingAs(User::factory()->create());

    $this->get(route('archive.materials.index', [$settlement, 'q' => $query]))->assertSessionHasErrors('q');

    expect($material->fresh()->year)->toBe(1816);
})->with([
    'former revision label' => ['7-ая'],
    'percent wildcard' => ['100%'],
    'underscore wildcard' => ['A_B'],
    'overlong year' => ['12345'],
    'array query' => [['1816']],
]);

test('revision reading surfaces expose catalogue choices only on partial requests', function () {
    $parish = Parish::factory()->create();
    Parish::factory()->create();
    $settlement = Settlement::factory()->create(['parish_id' => $parish->id]);
    $material = RevisionMaterial::factory()->create(['settlement_id' => $settlement->id]);
    RevisionMaterial::factory()->create(['settlement_id' => $settlement->id, 'year' => 1816]);
    $household = ArchiveRecord::factory()->create([
        'metric_book_id' => null,
        'revision_material_id' => $material->id,
        'record_kind' => 'RevisionHousehold',
    ]);
    $this->actingAs(User::factory()->create());

    $this->get(route('archive.settlements.show', $settlement))
        ->assertInertia(fn (Assert $page) => $page->missing('parishes'));
    $this->get(route('archive.settlements.show', $settlement), ['X-Inertia-Partial-Component' => 'archive/Settlement', 'X-Inertia-Partial-Data' => 'parishes'])
        ->assertInertia(fn (Assert $page) => $page->has('parishes', 2));

    $this->get(route('archive.materials.show', $material))
        ->assertInertia(fn (Assert $page) => $page->missing('materials'));
    $this->get(route('archive.materials.show', $material), ['X-Inertia-Partial-Component' => 'archive/Material', 'X-Inertia-Partial-Data' => 'materials'])
        ->assertInertia(fn (Assert $page) => $page->has('materials', 2));

    $this->get(route('archive.households.show', [$material, $household]))
        ->assertInertia(fn (Assert $page) => $page->missing('materials'));
    $this->get(route('archive.households.show', [$material, $household]), ['X-Inertia-Partial-Component' => 'archive/Record', 'X-Inertia-Partial-Data' => 'materials'])
        ->assertInertia(fn (Assert $page) => $page->has('materials', 2));
});

test('an empty revision material can be deleted without removing its settlement or other materials', function () {
    $material = RevisionMaterial::factory()->create();
    $other = RevisionMaterial::factory()->create(['settlement_id' => $material->settlement_id, 'year' => 1816]);

    $this->actingAs(User::factory()->create())->delete(route('archive.materials.destroy', $material))
        ->assertSessionHasNoErrors()->assertRedirect(route('archive.materials.index', $material->settlement_id));

    $this->assertModelMissing($material);
    $this->assertModelExists($material->settlement);
    $this->assertModelExists($other);
});

test('a revision material containing households cannot be deleted even while search finds no rows', function () {
    $material = RevisionMaterial::factory()->create();
    $record = ArchiveRecord::factory()->create(['metric_book_id' => null, 'revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold', 'household_number' => '17']);
    $this->actingAs(User::factory()->create());

    $this->get(route('archive.materials.show', ['material' => $material, 'q' => 'Няма супадзенняў']))
        ->assertInertia(fn (Assert $page) => $page->where('households.total', 0)->where('material.records_count', 1));
    $this->from(route('archive.materials.show', $material))->delete(route('archive.materials.destroy', $material))
        ->assertSessionHasErrors(['general' => 'У рэвізскай казцы ёсць двары. Яе нельга выдаліць.']);

    $this->assertModelExists($material);
    $this->assertModelExists($record);
});

test('a revision material becomes deletable after its last household is permanently removed', function () {
    $material = RevisionMaterial::factory()->create();
    $record = ArchiveRecord::factory()->create(['metric_book_id' => null, 'revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold']);
    $this->actingAs(User::factory()->create());

    $this->delete(route('archive.households.destroy', [$material, $record]), ['confirmed' => true])->assertSessionHasNoErrors();
    $this->delete(route('archive.materials.destroy', $material))->assertSessionHasNoErrors()->assertRedirect(route('archive.materials.index', $material->settlement_id));

    $this->assertDatabaseMissing('archive_records', ['id' => $record->id]);
    $this->assertModelMissing($material);
    $this->assertModelExists($material->settlement);
});
