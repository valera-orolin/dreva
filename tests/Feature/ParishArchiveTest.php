<?php

use App\Models\MetricBook;
use App\Models\Parish;
use App\Models\Settlement;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('same name parishes retain distinct identities and optional names can be corrected', function () {
    $this->actingAs(User::factory()->create());
    $data = ['name_be' => 'Тэставая парафія', 'alternative_names' => [['name' => 'Test parish', 'language' => 'en']], 'confessions' => [['confession' => 'Каталіцызм', 'from_year' => null]], 'note' => 'Заўвага'];
    $this->post(route('archive.parishes.store'), $data)->assertSessionHasNoErrors();
    $this->post(route('archive.parishes.store'), $data)->assertSessionHasNoErrors();
    $parishes = Parish::orderBy('id')->get();
    expect($parishes)->toHaveCount(2);
    expect($parishes[0]->id)->not->toBe($parishes[1]->id);

    $this->patch(route('archive.parishes.update', $parishes[0]), [...$data, 'name_be' => 'Выпраўленая парафія'])->assertSessionHasNoErrors();
    expect($parishes[0]->fresh()->name_be)->toBe('Выпраўленая парафія');
    expect($parishes[0]->fresh()->alternative_names)->toBe($data['alternative_names']);
    expect($parishes[1]->fresh()->name_be)->toBe('Тэставая парафія');
});

test('blank parish names fail visibly without creating dictionary entries', function () {
    $this->actingAs(User::factory()->create())->post(route('archive.parishes.store'), ['name_be' => '  '])->assertSessionHasErrors('name_be');
    $this->assertDatabaseEmpty('parishes');
});

test('unused parishes can be removed', function () {
    $parish = Parish::factory()->create();
    $this->actingAs(User::factory()->create())->delete(route('archive.parishes.destroy', $parish))->assertSessionHasNoErrors();
    $this->assertModelMissing($parish);
});

test('parishes referenced by books cannot be removed', function () {
    $book = MetricBook::factory()->create();
    $this->actingAs(User::factory()->create())->delete(route('archive.parishes.destroy', $book->parish_id))->assertSessionHasErrors('general');
    $this->assertDatabaseHas('parishes', ['id' => $book->parish_id]);
    $this->assertModelExists($book);
});

test('parishes referenced by settlements cannot be removed', function () {
    $settlement = Settlement::factory()->create();
    $this->actingAs(User::factory()->create())->delete(route('archive.parishes.destroy', $settlement->parish_id))->assertSessionHasErrors('general');
    $this->assertDatabaseHas('parishes', ['id' => $settlement->parish_id]);
    $this->assertModelExists($settlement);
});

test('dictionary browsing is paginated with a stable identity order', function () {
    Parish::factory()->count(26)->create(['name_be' => 'Аднолькавая тэставая назва']);
    $this->actingAs(User::factory()->create());
    $first = $this->get(route('archive.parishes.index'))->assertInertia(fn (Assert $page) => $page->component('archive/Parishes')->where('parishes.total', 26));
    $ids = collect($first->inertiaProps('parishes.data'))->pluck('id');
    expect($ids->all())->toBe($ids->sort()->values()->all());
    $next = $this->get(route('archive.parishes.index', ['page' => 2]));
    expect($next->inertiaProps('parishes.data'))->not->toBeEmpty();
    expect($ids->intersect(collect($next->inertiaProps('parishes.data'))->pluck('id')))->toBeEmpty();
});

test('directory searches the entire dataset and preserves query pagination', function () {
    Parish::factory()->count(13)->create(['name_be' => 'Пачатак']);
    $primary = Parish::factory()->create(['name_be' => 'Шуканая парафія']);
    $alternative = Parish::factory()->create(['name_be' => 'Яшчэ адна', 'alternative_names' => [['name' => 'Шуканая гістарычная назва', 'language' => 'be']]]);
    $this->actingAs(User::factory()->create());

    $response = $this->get(route('archive.parishes.index', ['q' => 'Шуканая']))->assertInertia(fn (Assert $page) => $page->where('parishes.total', 2)->where('search', 'Шуканая'));
    expect(collect($response->inertiaProps('parishes.data'))->pluck('id')->sort()->values()->all())->toBe([$primary->id, $alternative->id]);
    $this->get(route('archive.parishes.index', ['q' => 'Пачатак']))->assertInertia(fn (Assert $page) => $page->has('parishes.data', 12)->where('parishes.last_page', 2));
    expect($this->get(route('archive.parishes.index', ['q' => 'Пачатак']))->inertiaProps('parishes.next_page_url'))->toContain('q=')->toContain('page=2');
});

test('directory distinguishes same name parishes through searchable metadata and literal search characters', function () {
    $orthodox = Parish::factory()->create(['name_be' => 'Аднолькавая', 'confessions' => [['confession' => 'Праваслаўная', 'from_year' => null]], 'note' => 'Паўночны раён 100%']);
    Parish::factory()->create(['name_be' => 'Аднолькавая', 'confessions' => [['confession' => 'Каталіцкая', 'from_year' => null]], 'note' => 'Паўднёвы раён']);
    $this->actingAs(User::factory()->create());

    foreach (['Праваслаўная', 'Паўночны', '100%'] as $query) {
        $this->get(route('archive.parishes.index', ['q' => $query]))->assertInertia(fn (Assert $page) => $page->where('parishes.total', 1)->where('parishes.data.0.id', $orthodox->id));
    }
    $this->get(route('archive.parishes.index', ['q' => 'Несупадзенне']))->assertInertia(fn (Assert $page) => $page->has('parishes.data', 0));
    $this->get(route('archive.parishes.index', ['q' => ['invalid']]))->assertSessionHasErrors('q');
});
