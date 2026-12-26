<?php

use App\Actions\ManageMetricBook;
use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\Parish;
use App\Models\User;
use App\Repositories\ArchiveSourceInUse;
use App\Repositories\MetricBookRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->withoutVite();
});

test('annual books require a real parish and calendar year', function () {
    $this->actingAs(User::factory()->create())->post(route('archive.books.store'), [])->assertSessionHasErrors(['parish_id', 'year']);
    $this->post(route('archive.books.store'), ['parish_id' => 999999, 'year' => 1815])->assertSessionHasErrors('parish_id');
    $this->assertDatabaseEmpty('metric_books');
});

test('annual books share parish and year only when the pair is distinct', function () {
    $parish = Parish::factory()->create();
    $other = Parish::factory()->create();
    $this->actingAs(User::factory()->create());
    $this->post(route('archive.books.store'), ['parish_id' => $parish->id, 'year' => 1815])->assertSessionHasNoErrors();
    $book = MetricBook::sole();
    $this->post(route('archive.books.store'), ['parish_id' => $parish->id, 'year' => 1815])->assertSessionHasErrors('existing_book');
    expect(session('errors')->get('existing_book')[0])->toBe(route('archive.books.show', $book));
    $this->post(route('archive.books.store'), ['parish_id' => $parish->id, 'year' => 1816])->assertSessionHasNoErrors();
    $this->post(route('archive.books.store'), ['parish_id' => $other->id, 'year' => 1815])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('metric_books', 3);
});

test('database uniqueness rejects a competing write after application validation', function () {
    $book = MetricBook::factory()->create();
    expect(fn () => DB::transaction(fn () => MetricBook::factory()->create(['parish_id' => $book->parish_id, 'year' => $book->year])))
        ->toThrow(UniqueConstraintViolationException::class);
    $this->assertDatabaseCount('metric_books', 1);
});

test('a database year conflict identifies the existing metric book', function () {
    $book = MetricBook::factory()->create();
    $data = ['parish_id' => $book->parish_id, 'year' => $book->year];

    expect(fn () => app(ManageMetricBook::class)->create($data))
        ->toThrow(function (ValidationException $exception) use ($book): void {
            expect($exception->errors())->toBe([
                'year' => ['Кніга гэтай парафіі за гэты год ужо існуе.'],
                'existing_book' => [route('archive.books.show', $book)],
            ]);
        });

    $this->assertDatabaseCount('metric_books', 1);
});

test('the metric book repository reports a reference conflict on delete', function () {
    $record = ArchiveRecord::factory()->create();

    expect(fn () => DB::transaction(fn () => app(MetricBookRepository::class)->delete($record->metric_book_id)))
        ->toThrow(ArchiveSourceInUse::class);

    $this->assertDatabaseHas('metric_books', ['id' => $record->metric_book_id]);
});

test('book grouping changes require impact confirmation and accept repeated current state edits', function () {
    $book = MetricBook::factory()->create(['year' => 1815]);
    $record = ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'dates' => [['event' => 'Unspecified', 'year' => null, 'month' => 6, 'day' => null]]]);
    $parish = Parish::factory()->create();
    $this->actingAs(User::factory()->create());
    $payload = ['parish_id' => $parish->id, 'year' => 1816];
    $this->patch(route('archive.books.update', $book), $payload)->assertSessionHasErrors('confirm_impact');
    expect($book->fresh()->year)->toBe(1815);
    $this->patch(route('archive.books.update', $book), [...$payload, 'confirm_impact' => true])->assertSessionHasNoErrors();
    expect($book->fresh()->year)->toBe(1816);
    expect($book->fresh()->parish_id)->toBe($parish->id);
    expect($record->fresh()->dates)->toEqual([['event' => 'Unspecified', 'year' => null, 'month' => 6, 'day' => null]]);
    $this->patch(route('archive.books.update', $book), [...$payload, 'year' => 1817, 'confirm_impact' => true])->assertSessionHasNoErrors();
    expect($book->fresh()->year)->toBe(1817);
});

test('book edits cannot acquire an occupied parish year pair', function () {
    $parish = Parish::factory()->create();
    $book = MetricBook::factory()->create(['parish_id' => $parish->id, 'year' => 1815]);
    MetricBook::factory()->create(['parish_id' => $parish->id, 'year' => 1816]);
    $this->actingAs(User::factory()->create())->patch(route('archive.books.update', $book), ['parish_id' => $parish->id, 'year' => 1816])->assertSessionHasErrors('existing_book');
    expect($book->fresh()->year)->toBe(1815);
});

test('parish books are ordered by year and records can be filtered by manual type', function () {
    $parish = Parish::factory()->create();
    $later = MetricBook::factory()->create(['parish_id' => $parish->id, 'year' => 1816]);
    $earlier = MetricBook::factory()->create(['parish_id' => $parish->id, 'year' => 1815]);
    $marriage = ArchiveRecord::factory()->create(['metric_book_id' => $earlier->id, 'record_kind' => 'Marriage']);
    ArchiveRecord::factory()->create(['metric_book_id' => $earlier->id, 'record_kind' => 'DeathBurial']);
    $this->actingAs(User::factory()->create());
    $response = $this->get(route('archive.parishes.books', $parish));
    $years = collect($response->inertiaProps('books.data'))->pluck('year')->all();
    expect($years)->toBe([1815, 1816]);
    $this->get(route('archive.books.show', [$earlier, 'kind' => 'Marriage']))->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $marriage->id)->where('book.id', $earlier->id));
});

test('book save failures roll back grouping after the update statement', function () {
    $book = MetricBook::factory()->create(['year' => 1815]);
    $record = ArchiveRecord::factory()->create(['metric_book_id' => $book->id]);
    $this->actingAs(User::factory()->create());
    $event = 'eloquent.updated: '.MetricBook::class;
    app('events')->listen($event, function (): never {
        throw new RuntimeException('Injected book save failure');
    });
    try {
        $this->patch(route('archive.books.update', $book), ['parish_id' => $book->parish_id, 'year' => 1816, 'confirm_impact' => true])->assertSessionHasErrors('general');
    } finally {
        app('events')->forget($event);
    }
    expect($book->fresh()->year)->toBe(1815);
    expect($record->fresh()->metric_book_id)->toBe($book->id);
});

test('record browsing paginates without repeating identities and preserves the type filter', function () {
    $book = MetricBook::factory()->create();
    $records = ArchiveRecord::factory()->count(21)->create(['metric_book_id' => $book->id, 'record_kind' => 'Marriage']);
    ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'record_kind' => 'BirthBaptism']);
    $this->actingAs(User::factory()->create());
    $first = $this->get(route('archive.books.show', [$book, 'kind' => 'Marriage']));
    $first->assertInertia(fn (Assert $page) => $page->has('records.data', 20)->where('records.total', 21));
    expect(collect($first->inertiaProps('records.data'))->pluck('id')->all())->toBe($records->take(20)->pluck('id')->all());
    $second = $this->get(route('archive.books.show', [$book, 'kind' => 'Marriage', 'page' => 2]));
    $second->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $records->last()->id));
    expect($second->inertiaProps('records.prev_page_url'))->toContain('kind=Marriage');
});

test('simultaneous PostgreSQL book inserts produce one winner and one unique conflict', function () {
    $config = config('database.connections.pgsql');
    $parts = ['host' => $config['host'], 'port' => $config['port'], 'dbname' => $config['database'], 'user' => $config['username'], 'password' => $config['password']];
    $connectionString = implode(' ', array_map(fn (string $key, mixed $value): string => $key."='".str_replace(['\\', "'"], ['\\\\', "\\'"], (string) $value)."'", array_keys($parts), array_values($parts)));
    $winner = pg_connect($connectionString, PGSQL_CONNECT_FORCE_NEW);
    $contender = pg_connect($connectionString, PGSQL_CONNECT_FORCE_NEW);
    $parish = null;
    try {
        $name = Parish::factory()->make()->name_be;
        $parish = (int) pg_fetch_result(pg_query_params($winner, 'INSERT INTO parishes(name_be, created_at, updated_at) VALUES ($1, NOW(), NOW()) RETURNING id', [$name]), 0, 0);
        pg_query($winner, 'BEGIN');
        pg_query_params($winner, 'INSERT INTO metric_books(parish_id, year, created_at, updated_at) VALUES ($1, 1815, NOW(), NOW())', [$parish]);
        $pid = pg_get_pid($contender);
        pg_send_query_params($contender, 'INSERT INTO metric_books(parish_id, year, created_at, updated_at) VALUES ($1, 1815, NOW(), NOW())', [$parish]);
        $deadline = microtime(true) + 3;
        do {
            pg_query($winner, 'SELECT pg_stat_clear_snapshot()');
            $waiting = pg_fetch_result(pg_query_params($winner, 'SELECT count(*) FROM pg_stat_activity WHERE pid = $1 AND wait_event_type = $2', [$pid, 'Lock']), 0, 0);
            if ((int) $waiting === 1) {
                break;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        expect((int) $waiting)->toBe(1);
        pg_query($winner, 'COMMIT');
        $result = pg_get_result($contender);
        expect(pg_result_error_field($result, PGSQL_DIAG_SQLSTATE))->toBe('23505');
        $count = pg_fetch_result(pg_query_params($winner, 'SELECT count(*) FROM metric_books WHERE parish_id = $1 AND year = 1815', [$parish]), 0, 0);
        expect((int) $count)->toBe(1);
    } finally {
        if (pg_transaction_status($winner) !== PGSQL_TRANSACTION_IDLE) {
            pg_query($winner, 'ROLLBACK');
        }
        if ($parish !== null) {
            pg_query_params($winner, 'DELETE FROM metric_books WHERE parish_id = $1', [$parish]);
            pg_query_params($winner, 'DELETE FROM parishes WHERE id = $1', [$parish]);
        }
        pg_close($contender);
        pg_close($winner);
    }
});

test('overlapping application updates both save a complete current book grouping', function () {
    $connectionName = 'archive_book_overlap';
    $config = config('database.connections.pgsql');
    config(['database.connections.'.$connectionName => $config]);
    $coordinator = DB::connection($connectionName);
    $parish = Parish::factory()->connection($connectionName)->create();
    $book = MetricBook::factory()->connection($connectionName)->create(['parish_id' => $parish->id, 'year' => 1815]);
    $user = User::factory()->connection($connectionName)->create();
    $workers = [];
    $workerCode = <<<'WORKER'
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\DB::select("SELECT set_config('application_name', ?, false)", [$argv[6]]);
Illuminate\Support\Facades\Auth::setUser(App\Models\User::findOrFail((int) $argv[3]));
$request = Illuminate\Http\Request::create('/archive/books/'.$argv[2], 'PATCH', [
    'parish_id' => (int) $argv[4], 'year' => (int) $argv[5],
], server: ['HTTP_ACCEPT' => 'application/json']);
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$response = $kernel->handle($request);
$body = json_decode($response->getContent(), true);
echo json_encode(['status' => $response->getStatusCode(), 'errors' => $body['errors'] ?? [], 'year' => (int) $argv[5]], JSON_THROW_ON_ERROR);
$kernel->terminate($request, $response);
WORKER;
    $applicationNames = ['archive-book-overlap-'.$book->id.'-a', 'archive-book-overlap-'.$book->id.'-b'];
    try {
        $coordinator->beginTransaction();
        $coordinator->table('metric_books')->where('id', $book->id)->lockForUpdate()->first();
        foreach ([1816, 1817] as $index => $year) {
            $worker = new Process([
                PHP_BINARY, '-r', $workerCode, base_path(), (string) $book->id, (string) $user->id,
                (string) $parish->id, (string) $year, $applicationNames[$index],
            ], base_path(), [
                'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql',
                'DB_HOST' => $config['host'], 'DB_PORT' => (string) $config['port'],
                'DB_DATABASE' => $config['database'], 'DB_USERNAME' => $config['username'], 'DB_PASSWORD' => $config['password'],
                'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync',
            ], timeout: 10);
            $worker->start();
            $workers[] = $worker;
        }
        $deadline = microtime(true) + 5;
        do {
            $coordinator->select('SELECT pg_stat_clear_snapshot()');
            $waiting = (int) $coordinator->selectOne('SELECT count(*) AS waiting FROM pg_stat_activity WHERE application_name IN (?, ?) AND wait_event_type = ?', [...$applicationNames, 'Lock'])->waiting;
            if ($waiting === 2) {
                break;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        expect($waiting)->toBe(2);
        $coordinator->commit();
        $results = [];
        foreach ($workers as $worker) {
            $worker->wait();
            expect($worker->isSuccessful())->toBeTrue($worker->getErrorOutput());
            $results[] = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        }
        expect(array_column($results, 'status'))->toEqualCanonicalizing([302, 302]);
        $saved = $book->fresh();
        expect($saved->year)->toBeIn([1816, 1817]);
        expect($saved->parish_id)->toBe($parish->id);
    } finally {
        if ($coordinator->transactionLevel() > 0) {
            $coordinator->rollBack();
        }
        foreach ($workers as $worker) {
            if ($worker->isRunning()) {
                $worker->stop();
            }
        }
        $coordinator->table('metric_books')->where('id', $book->id)->delete();
        $coordinator->table('parishes')->where('id', $parish->id)->delete();
        $coordinator->table('users')->where('id', $user->id)->delete();
        DB::purge($connectionName);
    }
});

test('sixty annual books paginate once each and year search stays inside the selected parish', function () {
    $parish = Parish::factory()->create();
    $other = Parish::factory()->create();
    foreach (range(1840, 1899) as $year) {
        MetricBook::factory()->create(['parish_id' => $parish->id, 'year' => $year]);
    }
    MetricBook::factory()->create(['parish_id' => $other->id, 'year' => 1899]);
    $this->actingAs(User::factory()->create());

    $years = [];
    foreach (range(1, 5) as $number) {
        $response = $this->get(route('archive.parishes.books', [$parish, 'page' => $number]))->assertInertia(fn (Assert $page) => $page->component('archive/Books')->where('books.total', 60)->where('books.last_page', 5)->has('books.data', 12)->missing('parishes'));
        $years = [...$years, ...collect($response->inertiaProps('books.data'))->pluck('year')->all()];
        expect(collect($response->inertiaProps('books.data'))->pluck('parish_id')->unique()->all())->toBe([$parish->id]);
    }
    expect($years)->toBe(range(1840, 1899));
    $this->get(route('archive.parishes.books', [$parish, 'q' => '1899']))->assertInertia(fn (Assert $page) => $page->where('books.total', 1)->where('books.data.0.year', 1899)->where('books.data.0.parish_id', $parish->id));
    $this->get(route('archive.parishes.books', [$other, 'q' => '1840']))->assertInertia(fn (Assert $page) => $page->has('books.data', 0));
    $this->get(route('archive.parishes.books', [$parish, 'q' => 'bad']))->assertSessionHasErrors('q');
});

test('reading screens omit catalogue choices until an explicit partial request', function () {
    $book = MetricBook::factory()->create();
    $record = ArchiveRecord::factory()->create(['metric_book_id' => $book->id]);
    $this->actingAs(User::factory()->create());

    $this->get(route('archive.parishes.show', $book->parish_id))->assertInertia(fn (Assert $page) => $page->where('parish.books_count', 1)->missing('books')->missing('parishes'));
    $this->get(route('archive.books.show', $book))->assertInertia(fn (Assert $page) => $page->missing('books')->missing('parishes'));
    $this->get(route('archive.records.show', [$book, $record]))->assertInertia(fn (Assert $page) => $page->missing('books'));
    $this->get(route('archive.records.show', [$book, $record]), ['X-Inertia-Partial-Component' => 'archive/Record', 'X-Inertia-Partial-Data' => 'books'])->assertInertia(fn (Assert $page) => $page->has('books', 1)->where('books.0.id', $book->id));
});

test('book grouping changes still require confirmation when its only record is soft deleted', function () {
    $book = MetricBook::factory()->create(['year' => 1815]);
    $record = ArchiveRecord::factory()->create(['metric_book_id' => $book->id, 'deleted_at' => now()]);
    $parish = Parish::factory()->create();
    $this->actingAs(User::factory()->create());
    $payload = ['parish_id' => $parish->id, 'year' => 1816];

    $this->get(route('archive.books.show', $book))->assertInertia(fn (Assert $page) => $page->where('book.records_count', 0)->where('book.total_records_count', 1));
    $this->patch(route('archive.books.update', $book), $payload)->assertSessionHasErrors('confirm_impact');
    $this->assertDatabaseHas('metric_books', ['id' => $book->id, 'parish_id' => $book->parish_id, 'year' => 1815]);

    $this->patch(route('archive.books.update', $book), [...$payload, 'confirm_impact' => true])->assertSessionHasNoErrors()->assertRedirect(route('archive.books.show', $book));
    $this->assertDatabaseHas('metric_books', ['id' => $book->id, 'parish_id' => $parish->id, 'year' => 1816]);
    $this->assertSoftDeleted($record);
    $this->assertDatabaseHas('archive_records', ['id' => $record->id, 'metric_book_id' => $book->id]);
});

test('an empty metric book can be deleted without affecting other books', function () {
    $book = MetricBook::factory()->create();
    $other = MetricBook::factory()->create();

    $this->actingAs(User::factory()->create())
        ->delete(route('archive.books.destroy', $book))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('archive.parishes.books', $book->parish_id));

    $this->assertModelMissing($book);
    $this->assertModelExists($other);
    $this->assertModelExists($book->parish);
});

test('a metric book containing active or removed records cannot be deleted', function (bool $removed) {
    $book = MetricBook::factory()->create();
    $record = ArchiveRecord::factory()->create(['metric_book_id' => $book->id]);
    if ($removed) {
        $record->delete();
    }

    $this->actingAs(User::factory()->create())
        ->from(route('archive.books.show', $book))
        ->delete(route('archive.books.destroy', $book))
        ->assertSessionHasErrors(['general' => 'У кнізе ёсць запісы. Яе нельга выдаліць.']);

    $this->assertModelExists($book);
    $this->assertDatabaseHas('archive_records', ['id' => $record->id, 'metric_book_id' => $book->id]);
    $this->get(route('archive.books.show', ['book' => $book, 'q' => 'нічога']))
        ->assertInertia(fn (Assert $page) => $page->where('book.total_records_count', 1));
})->with(['active record' => false, 'removed record' => true]);
