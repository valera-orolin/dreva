<?php

use App\Models\MetricBook;
use App\Models\Parish;
use App\Models\Settlement;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('parish confession periods retain optional years and returns to a denomination', function () {
    $parish = Parish::factory()->create(['confessions' => [['confession' => 'Ранейшая назва', 'from_year' => null]]]);
    $periods = [
        ['confession' => 'Уніяцтва', 'from_year' => 1700],
        ['confession' => 'Праваслаўе', 'from_year' => null],
        ['confession' => 'Уніяцтва', 'from_year' => 1905],
    ];

    $this->actingAs(User::factory()->create())
        ->patch(route('archive.parishes.update', $parish), ['name_be' => $parish->name_be, 'confessions' => $periods])
        ->assertSessionHasNoErrors();

    expect($parish->fresh()->confessions)->toEqual($periods);
    $this->get(route('archive.parishes.show', $parish))
        ->assertInertia(fn (Assert $page) => $page->where('parish.confessions', $periods));

    $this->patch(route('archive.parishes.update', $parish), ['name_be' => $parish->name_be, 'confessions' => []])
        ->assertSessionHasNoErrors();
    expect($parish->fresh()->confessions)->toBe([]);
});

test('invalid confession periods cannot change a parish', function (array $period, string $field) {
    $parish = Parish::factory()->create(['confessions' => [['confession' => 'Каталіцызм', 'from_year' => null]]]);

    $this->actingAs(User::factory()->create())
        ->patch(route('archive.parishes.update', $parish), ['name_be' => 'Не павінна захавацца', 'confessions' => [$period]])
        ->assertSessionHasErrors($field);

    expect($parish->fresh()->name_be)->toBe($parish->name_be);
    expect($parish->fresh()->confessions)->toEqual($parish->confessions);
})->with([
    'unknown denomination' => [['confession' => 'Невядомая', 'from_year' => null], 'confessions.0.confession'],
    'missing denomination' => [['from_year' => 1839], 'confessions.0.confession'],
    'year zero' => [['confession' => 'Праваслаўе', 'from_year' => 0], 'confessions.0.from_year'],
    'year too large' => [['confession' => 'Праваслаўе', 'from_year' => 10000], 'confessions.0.from_year'],
    'fractional year' => [['confession' => 'Праваслаўе', 'from_year' => 1839.5], 'confessions.0.from_year'],
]);

test('catalog counts both collections and searches the new confession periods', function () {
    $parish = Parish::factory()->create(['confessions' => [['confession' => 'Каталіцызм', 'from_year' => 1800]]]);
    MetricBook::factory()->count(2)->sequence(['year' => 1843], ['year' => 1844])->create(['parish_id' => $parish->id]);
    Settlement::factory()->create(['parish_id' => $parish->id]);
    Parish::factory()->create(['confessions' => [['confession' => 'Уніяцтва', 'from_year' => null]]]);

    $this->actingAs(User::factory()->create())->get(route('archive.parishes.index', ['q' => 'Каталіцызм']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('parishes.total', 1)
            ->where('parishes.data.0.id', $parish->id)
            ->where('parishes.data.0.books_count', 2)
            ->where('parishes.data.0.settlements_count', 1));
});

test('settlement type choices match the requested historical classifications', function () {
    $this->actingAs(User::factory()->create())->get(route('archive.parishes.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('archiveOptions.confessions', ['Праваслаўе', 'Каталіцызм', 'Уніяцтва'])
            ->where('archiveOptions.settlementTypes', fn ($options) => collect($options)->pluck('label')->all() === [
                'Горад', 'Мястэчка', 'Сяло', 'Вёска', 'Засценак', 'Ваколіца', 'Фальварак', 'Маёнтак', 'Слабада', 'Хутар', 'Выселак', 'Пасёлак', 'Урочышча', 'Калонія', 'Буда', 'Сядзіба', 'Іншае', 'Невядома',
            ]));
});

test('arbitrary settlement types are rejected without changing an existing settlement', function () {
    $settlement = Settlement::factory()->create(['settlement_type' => 'вёска']);

    $this->actingAs(User::factory()->create())
        ->patch(route('archive.settlements.update', $settlement), ['name_be' => 'Не захаваць', 'settlement_type' => 'самаробны тып'])
        ->assertSessionHasErrors('settlement_type');

    expect($settlement->fresh()->name_be)->toBe($settlement->name_be);
    expect($settlement->fresh()->settlement_type)->toBe('вёска');
});

test('legacy settlement types remain editable but cannot be introduced on new settlements', function () {
    $settlement = Settlement::factory()->create(['settlement_type' => 'пагост']);
    $this->actingAs(User::factory()->create());

    $this->patch(route('archive.settlements.update', $settlement), ['name_be' => $settlement->name_be, 'settlement_type' => 'пагост', 'note' => 'Удакладненая заўвага'])
        ->assertSessionHasNoErrors();
    expect($settlement->fresh()->settlement_type)->toBe('пагост');
    expect($settlement->fresh()->note)->toBe('Удакладненая заўвага');

    $this->post(route('archive.settlements.store', $settlement->parish_id), ['parish_id' => $settlement->parish_id, 'name_be' => 'Новы', 'settlement_type' => 'пагост'])
        ->assertSessionHasErrors('settlement_type');
    $this->assertDatabaseCount('settlements', 1);
});

test('legacy parishes can be found by the denomination displayed in the interface', function (string $legacy, string $displayed) {
    $parish = Parish::factory()->create(['confessions' => [['confession' => $displayed, 'from_year' => null]]]);

    $this->actingAs(User::factory()->create())->get(route('archive.parishes.index', ['q' => $displayed]))
        ->assertInertia(fn (Assert $page) => $page->where('parishes.total', 1)->where('parishes.data.0.id', $parish->id));
})->with([
    ['Рымска-каталіцкая', 'Каталіцызм'],
    ['Праваслаўная', 'Праваслаўе'],
    ['Уніяцкая', 'Уніяцтва'],
]);

test('explicitly cleared confessions do not match a preserved legacy value', function () {
    Parish::factory()->create(['confessions' => []]);

    $this->actingAs(User::factory()->create())->get(route('archive.parishes.index', ['q' => 'Каталіцызм']))
        ->assertInertia(fn (Assert $page) => $page->where('parishes.total', 0));
});

test('parish collection counts remain present across nested archive pages and filtered lists', function () {
    $parish = Parish::factory()->create();
    $books = MetricBook::factory()->count(2)->sequence(['year' => 1843], ['year' => 1844])->create(['parish_id' => $parish->id]);
    $settlement = Settlement::factory()->create(['parish_id' => $parish->id]);
    $this->actingAs(User::factory()->create());

    $this->get(route('archive.parishes.books', [$parish, 'q' => '1843']))
        ->assertInertia(fn (Assert $page) => $page->where('books.total', 1)->where('parish.books_count', 2)->where('parish.settlements_count', 1));
    $this->get(route('archive.settlements.index', $parish))
        ->assertInertia(fn (Assert $page) => $page->where('parish.books_count', 2)->where('parish.settlements_count', 1));
    $this->get(route('archive.books.show', $books[0]))
        ->assertInertia(fn (Assert $page) => $page->where('book.parish.books_count', 2)->where('book.parish.settlements_count', 1));
    $this->get(route('archive.settlements.show', $settlement))
        ->assertInertia(fn (Assert $page) => $page->where('parish.books_count', 2)->where('parish.settlements_count', 1));
});
