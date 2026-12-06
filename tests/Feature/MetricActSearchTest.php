<?php

use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('act search matches either text field without case sensitivity and trims the query', function (string $variant) {
    $book = MetricBook::factory()->create();
    $match = ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'texts' => [$variant => 'Сям’я Кавальскіх у Дубку']]);
    ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'texts' => ['translation' => 'Няма супадзення ў гэтым акце']]);
    ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'texts' => ['transcription' => 'Іншая сям’я']]);

    $this->actingAs(User::factory()->create())->get(route('archive.books.show', ['book' => $book, 'q' => '  КАВАЛЬСКІХ  ']))
        ->assertInertia(fn (Assert $page) => $page->where('search', 'КАВАЛЬСКІХ')->has('records.data', 1)->where('records.data.0.id', $match->id));
})->with(['transcription', 'translation']);

test('act search treats SQL pattern characters literally', function (string $literal, string $decoy) {
    $book = MetricBook::factory()->create();
    $match = ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'texts' => ['translation' => 'Сям’я '.$literal.' у Дубку']]);
    ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'texts' => ['translation' => 'Сям’я '.$decoy.' у Дубку']]);

    $this->actingAs(User::factory()->create())->get(route('archive.books.show', ['book' => $book, 'q' => $literal]))
        ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $match->id));
})->with([
    'percent' => ['Каваль%скія', 'Кавальскія'],
    'underscore' => ['Каваль_скія', 'Кавальскія'],
    'backslash' => ['Каваль\\скія', 'Кавальскія'],
]);

test('act search stays in the selected book and kind and excludes deleted acts', function () {
    $book = MetricBook::factory()->create();
    $match = ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'record_kind' => 'Marriage', 'texts' => ['translation' => 'Кавальскі']]);
    ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'record_kind' => 'BirthBaptism', 'texts' => ['translation' => 'Кавальскі']]);
    ArchiveRecord::factory()->create(['record_kind' => 'Marriage', 'texts' => ['translation' => 'Кавальскі']]);
    ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'record_kind' => 'Marriage', 'texts' => ['translation' => 'Кавальскі'], 'deleted_at' => now()]);

    $this->actingAs(User::factory()->create())->get(route('archive.books.show', ['book' => $book, 'kind' => 'Marriage', 'q' => 'Кавальскі']))
        ->assertInertia(fn (Assert $page) => $page->where('kind', 'Marriage')->where('records.total', 1)->has('records.data', 1)->where('records.data.0.id', $match->id));
});

test('act search pagination keeps the query and type filter', function () {
    $book = MetricBook::factory()->create();
    ArchiveRecord::factory()->count(21)->create(['metric_book_id' => $book->id, 'record_kind' => 'Marriage', 'texts' => ['transcription' => 'Кавальскі']]);

    $this->actingAs(User::factory()->create())->get(route('archive.books.show', ['book' => $book, 'kind' => 'Marriage', 'q' => 'Кавальскі']))
        ->assertInertia(fn (Assert $page) => $page->where('records.total', 21)->has('records.data', 20)->where('records.next_page_url', function (string $url): bool {
            parse_str(parse_url($url, PHP_URL_QUERY), $query);

            return $query === ['kind' => 'Marriage', 'q' => 'Кавальскі', 'page' => '2'];
        }));
});

test('clearing act search returns all current acts and invalid queries are rejected', function () {
    $book = MetricBook::factory()->create();
    ArchiveRecord::factory()->count(2)->create(['metric_book_id' => $book->id]);

    $this->actingAs(User::factory()->create())->get(route('archive.books.show', ['book' => $book, 'q' => '   ']))
        ->assertInertia(fn (Assert $page) => $page->where('search', '')->where('records.total', 2));
    $this->get(route('archive.books.show', ['book' => $book, 'q' => ['invalid']]))->assertSessionHasErrors('q');
    $this->get(route('archive.books.show', ['book' => $book, 'q' => str_repeat('a', 256)]))->assertSessionHasErrors('q');
});
