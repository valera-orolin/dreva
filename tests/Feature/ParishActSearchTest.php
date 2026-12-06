<?php

use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\Parish;
use App\Models\RevisionMaterial;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('parish act search reads both text fields across years regardless of book year filter', function (string $variant) {
    $parish = Parish::factory()->create();
    $first = MetricBook::factory()->create(['parish_id' => $parish->id, 'year' => 1815]);
    $second = MetricBook::factory()->create(['parish_id' => $parish->id, 'year' => 1900]);
    $birth = ArchiveRecord::factory()->create(['metric_book_id' => $first->id, 'texts' => [$variant => 'Сям’я Кавальскіх']]);
    $marriage = ArchiveRecord::factory()->create(['metric_book_id' => $second->id, 'record_kind' => 'Marriage', 'texts' => [$variant => 'Кавальскіх: шлюб']]);
    ArchiveRecord::factory()->create(['texts' => ['translation' => 'Кавальскіх у іншай парафіі']]);
    ArchiveRecord::factory()->create(['metric_book_id' => $first->id, 'texts' => ['translation' => 'Кавальскіх: выдалены акт'], 'deleted_at' => now()]);
    ArchiveRecord::factory()->create(['metric_book_id' => null, 'revision_material_id' => RevisionMaterial::factory(), 'record_kind' => 'RevisionHousehold', 'texts' => ['translation' => 'Кавальскіх: двор']]);
    ArchiveRecord::factory()->create(['metric_book_id' => $first->id, 'texts' => ['transcription' => 'Няма супадзення ў гэтым акце']]);

    $this->actingAs(User::factory()->create())->get(route('archive.parishes.books', ['parish' => $parish, 'q' => '1815', 'act_q' => '  КАВАЛЬСКІХ  ']))
        ->assertInertia(fn (Assert $page) => $page->component('archive/Books')
            ->where('search', '1815')->where('actSearch', 'КАВАЛЬСКІХ')
            ->where('books.total', 1)->where('books.data.0.id', $first->id)
            ->where('acts.total', 2)->has('acts.data', 2)
            ->where('acts.data.0.id', $birth->id)->where('acts.data.0.book.year', 1815)
            ->where('acts.data.1.id', $marriage->id)->where('acts.data.1.book.year', 1900));
})->with(['transcription', 'translation']);

test('parish act search treats SQL pattern characters literally', function (string $literal, string $decoy) {
    $book = MetricBook::factory()->create();
    $match = ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'texts' => ['translation' => $literal]]);
    ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'texts' => ['transcription' => $decoy]]);

    $this->actingAs(User::factory()->create())->get(route('archive.parishes.books', ['parish' => $book->parish_id, 'act_q' => $literal]))
        ->assertInertia(fn (Assert $page) => $page->where('acts.total', 1)->where('acts.data.0.id', $match->id));
})->with([
    'percent' => ['Каваль%скія', 'Кавальскія'],
    'underscore' => ['Каваль_скія', 'Кавальскія'],
    'backslash' => ['Каваль\\скія', 'Кавальскія'],
]);

test('books and parish act results paginate independently and retain both queries', function () {
    $parish = Parish::factory()->create();
    $books = MetricBook::factory()->count(13)->sequence(fn ($sequence) => ['year' => 1800 + $sequence->index])->create(['parish_id' => $parish->id]);
    ArchiveRecord::factory()->count(21)->create(['metric_book_id' => $books->first()->id, 'texts' => ['translation' => 'Кавальскі']]);

    $this->actingAs(User::factory()->create())->get(route('archive.parishes.books', ['parish' => $parish, 'q' => '18', 'act_q' => 'Кавальскі', 'page' => 2, 'acts_page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->where('books.current_page', 2)->has('books.data', 1)
            ->where('acts.current_page', 2)->has('acts.data', 1)->where('acts.total', 21)
            ->where('books.prev_page_url', function (string $url): bool {
                parse_str(parse_url($url, PHP_URL_QUERY), $query);

                return $query['q'] === '18' && $query['act_q'] === 'Кавальскі' && $query['acts_page'] === '2' && $query['page'] === '1';
            })
            ->where('acts.prev_page_url', function (string $url): bool {
                parse_str(parse_url($url, PHP_URL_QUERY), $query);

                return $query['q'] === '18' && $query['act_q'] === 'Кавальскі' && $query['acts_page'] === '1' && $query['page'] === '2';
            }));
});

test('blank parish act search hides results and invalid queries are rejected', function () {
    $book = MetricBook::factory()->create();
    ArchiveRecord::factory()->create(['metric_book_id' => $book->id]);
    $this->actingAs(User::factory()->create());

    $this->get(route('archive.parishes.books', ['parish' => $book->parish_id, 'act_q' => '   ']))
        ->assertInertia(fn (Assert $page) => $page->where('actSearch', '')->where('acts', null)->where('books.total', 1));
    $this->get(route('archive.parishes.books', ['parish' => $book->parish_id, 'act_q' => ['invalid']]))->assertSessionHasErrors('act_q');
    $this->get(route('archive.parishes.books', ['parish' => $book->parish_id, 'act_q' => str_repeat('a', 256)]))->assertSessionHasErrors('act_q');
});

test('parish act search can show no matches without hiding the books', function () {
    $book = MetricBook::factory()->create();
    ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'texts' => ['transcription' => 'Іншая сям’я']]);

    $this->actingAs(User::factory()->create())->get(route('archive.parishes.books', ['parish' => $book->parish_id, 'act_q' => 'Кавальскі']))
        ->assertInertia(fn (Assert $page) => $page->where('acts.total', 0)->has('acts.data', 0)->where('books.total', 1));
});

test('parish act text search requires a verified signed in researcher', function () {
    $parish = Parish::factory()->create();
    $url = route('archive.parishes.books', ['parish' => $parish, 'act_q' => 'Прыватны тэкст']);

    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->create())->get($url)->assertRedirect(route('verification.notice'));
});
