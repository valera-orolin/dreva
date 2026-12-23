<?php

use App\Models\ArchiveRecord;
use App\Models\Parish;
use App\Models\RevisionMaterial;
use App\Models\Settlement;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

/** @return array<string, mixed> */
function settlementPayload(Parish $parish, array $overrides = []): array
{
    return array_replace([
        'parish_id' => $parish->id,
        'name_be' => 'Тэставы населены пункт',
        'alternative_names' => [['name' => 'Test settlement', 'language' => 'en']],
        'settlement_type' => 'вёска',
        'note' => 'Тэстовая заўвага',
    ], $overrides);
}

test('settlements follow the Belarusian alphabet across pages and search results regardless of letter case', function (string $search) {
    $parish = Parish::factory()->create();
    $names = [
        'Альхоўка', 'баравікі', 'Вішнева', 'Гарадзішча', 'Дуброва',
        'Ельня', 'Ёдкі', 'Жукі', 'Залессе', 'Іўе', 'Казлы', 'Ліпнікі',
        'Масты', 'Навасёлкі', 'Орля', 'Пескі', 'Рудня', 'Сасноўка',
        'Турэц', 'Узда', 'Ўзгоркі', 'Фалькі', 'Ходары',
    ];
    foreach (array_reverse($names) as $name) {
        Settlement::factory()->create(['parish_id' => $parish->id, 'name_be' => $name, 'note' => 'алфавіт']);
    }
    Settlement::factory()->create(['name_be' => 'ААА', 'note' => 'алфавіт']);
    $this->actingAs(User::factory()->create());

    $this->get(route('archive.settlements.index', [$parish, 'q' => $search]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('settlements.total', 23)
            ->where('settlements.data', fn ($items) => collect($items)->pluck('name_be')->all() === array_slice($names, 0, 20)));
    $this->get(route('archive.settlements.index', [$parish, 'q' => $search, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('settlements.current_page', 2)
            ->where('settlements.data', fn ($items) => collect($items)->pluck('name_be')->all() === array_slice($names, 20)));
})->with(['complete list' => '', 'search results' => 'алфавіт']);

test('same name settlements retain distinct identities and selected parish context', function () {
    $parish = Parish::factory()->create();
    $other = Parish::factory()->create();
    Settlement::factory()->create(['parish_id' => $other->id, 'name_be' => 'Тэставы населены пункт']);
    $this->actingAs(User::factory()->create());

    $data = settlementPayload($parish, ['alternative_names' => [
        ['name' => 'Test settlement', 'language' => 'en'],
        ['name' => 'Гістарычная назва', 'language' => 'be'],
    ]]);
    $this->post(route('archive.settlements.store', $parish), $data)->assertSessionHasNoErrors();
    $this->post(route('archive.settlements.store', $parish), $data)->assertSessionHasNoErrors();

    $settlements = Settlement::query()->where('parish_id', $parish->id)->orderBy('id')->get();
    expect($settlements)->toHaveCount(2);
    expect($settlements[0]->id)->not->toBe($settlements[1]->id);
    expect($settlements[0]->alternative_names)->toBe($data['alternative_names']);
    expect($settlements[0]->settlement_type)->toBe('вёска');
    expect($settlements[0]->note)->toBe('Тэстовая заўвага');

    $response = $this->get(route('archive.settlements.index', $parish))
        ->assertInertia(fn (Assert $page) => $page->component('archive/Settlements')->where('settlements.total', 2));
    expect(collect($response->inertiaProps('settlements.data'))->pluck('id')->all())
        ->toBe([$settlements[0]->id, $settlements[1]->id]);
    $this->get(route('archive.settlements.show', $settlements[0]))
        ->assertInertia(fn (Assert $page) => $page->where('settlement.id', $settlements[0]->id)->where('parish.id', $parish->id));
});

test('settlements require a name and one selected parish', function () {
    $parish = Parish::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.settlements.store', $parish), settlementPayload($parish, ['name_be' => '   ']))->assertSessionHasErrors('name_be');
    $this->post(route('archive.settlements.store', $parish), settlementPayload($parish, ['parish_id' => 999999]))->assertSessionHasErrors('parish_id');
    $this->assertDatabaseEmpty('settlements');
});

test('wrong parish context cannot create a settlement through another parish route', function () {
    $selected = Parish::factory()->create();
    $other = Parish::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->post(route('archive.settlements.store', $selected), settlementPayload($other))->assertNotFound();
    $this->assertDatabaseEmpty('settlements');
});

test('a used settlement keeps its identity and materials when its parish changes only after impact confirmation', function () {
    $settlement = Settlement::factory()->create(['name_be' => 'Старая назва']);
    $newParish = Parish::factory()->create();
    $material = RevisionMaterial::factory()->create(['settlement_id' => $settlement->id]);
    ArchiveRecord::factory()->create(['metric_book_id' => null, 'revision_material_id' => $material->id, 'record_kind' => 'RevisionHousehold']);
    $this->actingAs(User::factory()->create());
    $payload = settlementPayload($newParish, ['name_be' => 'Новая назва']);

    $this->patch(route('archive.settlements.update', $settlement), $payload)->assertSessionHasErrors('confirm_impact');
    expect($settlement->fresh()->name_be)->toBe('Старая назва');
    expect($settlement->fresh()->parish_id)->toBe($settlement->parish_id);

    $this->patch(route('archive.settlements.update', $settlement), [...$payload, 'confirm_impact' => true])->assertSessionHasNoErrors();
    expect($settlement->fresh()->name_be)->toBe('Новая назва');
    expect($settlement->fresh()->parish_id)->toBe($newParish->id);
    expect($material->fresh()->settlement_id)->toBe($settlement->id);
    expect($material->fresh()->settlement->parish_id)->toBe($newParish->id);
});

test('a material-only settlement exposes its count and requires impact confirmation only when its parish changes', function () {
    $parish = Parish::factory()->create();
    $newParish = Parish::factory()->create();
    $settlement = Settlement::factory()->create(['parish_id' => $parish->id, 'name_be' => 'Старая назва']);
    $material = RevisionMaterial::factory()->create(['settlement_id' => $settlement->id]);
    $this->actingAs(User::factory()->create());

    $this->get(route('archive.settlements.show', $settlement))
        ->assertInertia(fn (Assert $page) => $page->where('settlement.materials_count', 1));

    $this->patch(route('archive.settlements.update', $settlement), settlementPayload($parish, ['name_be' => 'Новая назва']))
        ->assertSessionHasNoErrors();
    expect($settlement->fresh()->name_be)->toBe('Новая назва')
        ->and($settlement->fresh()->parish_id)->toBe($parish->id)
        ->and($material->fresh()->settlement_id)->toBe($settlement->id);

    $this->patch(route('archive.settlements.update', $settlement), settlementPayload($newParish, ['name_be' => 'Новая назва']))
        ->assertSessionHasErrors('confirm_impact');
    expect($settlement->fresh()->parish_id)->toBe($parish->id);

    $this->patch(route('archive.settlements.update', $settlement), [...settlementPayload($newParish, ['name_be' => 'Новая назва']), 'confirm_impact' => true])
        ->assertSessionHasNoErrors();
    expect($settlement->fresh()->parish_id)->toBe($newParish->id)
        ->and($material->fresh()->settlement->parish_id)->toBe($newParish->id);
});

test('settlement search stays in the selected parish and treats wildcard characters literally', function () {
    $parish = Parish::factory()->create();
    $other = Parish::factory()->create();
    $alternativeMatch = Settlement::factory()->create([
        'parish_id' => $parish->id,
        'name_be' => 'Шуканы пункт',
        'alternative_names' => [['name' => 'Гістарычная 100% назва', 'language' => 'be']],
    ]);
    Settlement::factory()->create(['parish_id' => $other->id, 'name_be' => 'Шуканы пункт']);
    $literalPercent = Settlement::factory()->create(['parish_id' => $parish->id, 'name_be' => '100% пункт']);
    $literalUnderscore = Settlement::factory()->create(['parish_id' => $parish->id, 'name_be' => 'A_B']);
    Settlement::factory()->create(['parish_id' => $parish->id, 'name_be' => 'AXB']);
    $this->actingAs(User::factory()->create());

    $this->get(route('archive.settlements.index', [$parish, 'q' => 'Шуканы']))
        ->assertInertia(fn (Assert $page) => $page->where('settlements.total', 1)->where('settlements.data.0.id', $alternativeMatch->id)->where('search', 'Шуканы'));

    $percent = $this->get(route('archive.settlements.index', [$parish, 'q' => '100%']))
        ->assertInertia(fn (Assert $page) => $page->where('settlements.total', 2));
    expect(collect($percent->inertiaProps('settlements.data'))->pluck('id')->sort()->values()->all())
        ->toBe(collect([$alternativeMatch->id, $literalPercent->id])->sort()->values()->all());

    $this->get(route('archive.settlements.index', [$parish, 'q' => 'A_B']))
        ->assertInertia(fn (Assert $page) => $page->where('settlements.total', 1)->where('settlements.data.0.id', $literalUnderscore->id));
});

test('unused settlements can be removed while referenced settlements and their deleted households remain protected', function () {
    $this->actingAs(User::factory()->create());
    $unused = Settlement::factory()->create();
    $this->delete(route('archive.settlements.destroy', $unused))->assertSessionHasNoErrors();
    $this->assertModelMissing($unused);

    $used = Settlement::factory()->create();
    $material = RevisionMaterial::factory()->create(['settlement_id' => $used->id]);
    $household = ArchiveRecord::factory()->create([
        'metric_book_id' => null,
        'revision_material_id' => $material->id,
        'record_kind' => 'RevisionHousehold',
        'deleted_at' => now(),
    ]);

    $this->delete(route('archive.settlements.destroy', $used))->assertSessionHasErrors('general');
    $this->assertModelExists($used);
    $this->assertModelExists($material);
    $this->assertSoftDeleted($household);
});

test('settlement export contains every primary name in the parish regardless of search and page', function () {
    $parish = Parish::factory()->create();
    Settlement::factory()->count(21)->for($parish)->sequence(fn ($sequence) => [
        'name_be' => sprintf('Вёска %02d', 21 - $sequence->index),
        'alternative_names' => [['name' => 'NOT_EXPORTED']],
        'settlement_type' => 'вёска',
        'note' => 'NOT_EXPORTED',
    ])->create();
    foreach (['Ясень', 'Ёдкі', 'баравікі', 'Альхоўка'] as $name) {
        Settlement::factory()->for($parish)->create(['name_be' => $name]);
    }
    Settlement::factory()->create(['name_be' => 'OTHER_PARISH']);
    $this->actingAs(User::factory()->create());

    $response = $this->get(route('archive.settlements.export', [$parish, 'q' => 'no match', 'page' => 999]));

    $response->assertDownload("parish-{$parish->id}-settlements.txt")
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    $names = ['Альхоўка', 'баравікі', ...array_map(fn (int $number): string => sprintf('Вёска %02d', $number), range(1, 21)), 'Ёдкі', 'Ясень'];
    expect($response->streamedContent())->toBe(implode("\n", $names)."\n");
});

test('empty settlement export has no header or blank rows and missing parish returns 404', function () {
    $parish = Parish::factory()->create();
    $this->actingAs(User::factory()->create());

    $response = $this->get(route('archive.settlements.export', $parish));

    $response->assertDownload("parish-{$parish->id}-settlements.txt");
    expect($response->streamedContent())->toBe('');
    $this->get(route('archive.settlements.export', 999999))->assertNotFound();
});
