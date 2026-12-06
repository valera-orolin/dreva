<?php

use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use App\Models\RevisionMaterial;
use App\Models\User;

beforeEach(function () {
    $this->withoutVite();
});

dataset('sequential archive flows', [
    'metric acts' => [MetricBook::class, 'metric_book_id', 'records', 'books', 'BirthBaptism', [
        ['event' => 'Birth', 'year' => 1810, 'month' => null, 'day' => null],
        ['event' => 'Baptism', 'year' => null, 'month' => 7, 'day' => 12],
    ]],
    'revision households' => [RevisionMaterial::class, 'revision_material_id', 'households', 'materials', 'RevisionHousehold', []],
]);

test('continuation returns to the open form and carries only saved common fields across successive sources', function (string $model, string $parentKey, string $recordsRoute, string $parentsRoute, string $kind, array $dates) {
    $parent = $model::factory()->create();
    $other = $model::factory()->create();
    $origin = route("archive.$parentsRoute.show", $parent);
    $this->actingAs(User::factory()->create());
    $payload = [
        $parentKey => $parent->id, 'record_kind' => $kind, 'dates' => $dates,
        'texts' => ['transcription' => 'Першы тэкст', 'translation' => 'Першы пераклад'],
        'citation' => 'НГАБ, арк. 12', 'note' => 'Асабістая заўвага', 'save_and_continue' => true,
    ];

    $this->from($origin)->post(route("archive.$recordsRoute.store", $parent), $payload)
        ->assertSessionHasNoErrors()->assertRedirect($origin)
        ->assertInertiaFlash('nextArchiveRecord', [
            'metric_book_id' => $parentKey === 'metric_book_id' ? $parent->id : null,
            'revision_material_id' => $parentKey === 'revision_material_id' ? $parent->id : null,
            'record_kind' => $kind, 'dates' => $dates, 'citation' => 'НГАБ, арк. 12',
        ]);
    $first = ArchiveRecord::query()->sole();
    $original = $first->getAttributes();

    $this->from($origin)->post(route("archive.$recordsRoute.store", $other), [
        ...$payload, $parentKey => $other->id, 'dates' => [], 'citation' => '',
        'texts' => ['translation' => 'Другі тэкст'], 'note' => '',
    ])->assertSessionHasNoErrors()->assertRedirect($origin)
        ->assertInertiaFlash('nextArchiveRecord', [
            'metric_book_id' => $parentKey === 'metric_book_id' ? $other->id : null,
            'revision_material_id' => $parentKey === 'revision_material_id' ? $other->id : null,
            'record_kind' => $kind, 'dates' => [], 'citation' => null,
        ]);

    $this->assertDatabaseCount('archive_records', 2);
    expect($first->fresh()->getAttributes())->toBe($original);
    $second = ArchiveRecord::query()->latest('id')->firstOrFail();
    expect($second->texts)->toBe(['translation' => 'Другі тэкст']);
    expect($second->note)->toBeNull();
})->with('sequential archive flows');

test('continuation retains input on invalid text and requires explicit duplicate confirmation', function (string $model, string $parentKey, string $recordsRoute, string $parentsRoute, string $kind, array $dates) {
    $parent = $model::factory()->create();
    $origin = route("archive.$parentsRoute.show", $parent);
    $this->actingAs(User::factory()->create());
    $payload = [
        $parentKey => $parent->id, 'record_kind' => $kind, 'dates' => $dates,
        'texts' => ['transcription' => 'Аднолькавы тэкст'], 'save_and_continue' => true,
    ];
    $endpoint = route("archive.$recordsRoute.store", $parent);
    $this->from($origin)->post($endpoint, $payload)->assertSessionHasNoErrors();
    $this->get($origin);

    $this->from($origin)->post($endpoint, [...$payload, 'texts' => ['transcription' => '']])
        ->assertRedirect($origin)->assertSessionHasErrors('texts')
        ->assertInertiaFlashMissing('nextArchiveRecord');
    $this->assertDatabaseCount('archive_records', 1);

    $this->from($origin)->post($endpoint, $payload)
        ->assertRedirect($origin)->assertSessionHasErrors('duplicate')
        ->assertSessionHasInput('texts.transcription', 'Аднолькавы тэкст')
        ->assertInertiaFlashMissing('nextArchiveRecord');
    $this->assertDatabaseCount('archive_records', 1);

    $this->from($origin)->post($endpoint, [...$payload, 'confirm_duplicate' => true])
        ->assertSessionHasNoErrors()->assertRedirect($origin)
        ->assertInertiaFlash('nextArchiveRecord.record_kind', $kind);
    $this->assertDatabaseCount('archive_records', 2);
})->with('sequential archive flows');

test('failed continuation rolls back the record without returning next-record defaults', function (string $model, string $parentKey, string $recordsRoute, string $parentsRoute, string $kind, array $dates) {
    $parent = $model::factory()->create();
    $origin = route("archive.$parentsRoute.show", $parent);
    $this->actingAs(User::factory()->create());
    $event = 'eloquent.saved: '.ArchiveRecord::class;
    app('events')->listen($event, function (): never {
        throw new RuntimeException('Injected sequential save failure');
    });

    try {
        $this->from($origin)->post(route("archive.$recordsRoute.store", $parent), [
            $parentKey => $parent->id, 'record_kind' => $kind, 'dates' => $dates,
            'texts' => ['transcription' => 'Незахаваны тэкст'], 'save_and_continue' => true,
        ])->assertRedirect($origin)->assertSessionHasErrors('general')
            ->assertSessionHasInput('texts.transcription', 'Незахаваны тэкст')
            ->assertInertiaFlashMissing('nextArchiveRecord');
    } finally {
        app('events')->forget($event);
    }

    $this->assertDatabaseEmpty('archive_records');
})->with('sequential archive flows');
