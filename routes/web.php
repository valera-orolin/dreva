<?php

use App\Http\Controllers\ArchiveRecordController;
use App\Http\Controllers\HouseholdController;
use App\Http\Controllers\MetricBookController;
use App\Http\Controllers\ParishController;
use App\Http\Controllers\ParishSurnameController;
use App\Http\Controllers\RevisionMaterialController;
use App\Http\Controllers\SettlementController;
use App\Http\Controllers\SurnameController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (): RedirectResponse => to_route('archive.parishes.index'))
    ->middleware(['auth', 'verified'])
    ->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::prefix('archive')->name('archive.')->group(function (): void {
        Route::resource('surnames', SurnameController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::get('surnames/{surname}', [SurnameController::class, 'show'])->name('surnames.show')->metadata(['archive_ids' => ['surname']]);
        Route::scopeBindings()->group(function (): void {
            Route::prefix('parishes/{parish}/surnames')->name('parish-surnames.')->controller(ParishSurnameController::class)->group(function (): void {
                Route::post('/attach', 'attach')->name('attach');
                Route::get('/export', 'export')->name('export')->metadata(['archive_ids' => ['parish']]);
                Route::patch('/{surname}', 'update')->name('update');
                Route::get('/', 'index')->name('index')->metadata(['archive_ids' => ['parish']]);
                Route::post('/', 'store')->name('store');
                Route::get('/{surname}', 'show')->name('show')->metadata(['archive_ids' => ['parish', 'surname']]);
                Route::delete('/{surname}', 'destroy')->name('destroy');
            });
        });
        Route::resource('parishes', ParishController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::get('parishes/{parish}', [ParishController::class, 'show'])->name('parishes.show')->metadata(['archive_ids' => ['parish']]);
        Route::get('parishes/{parish}/books', [ParishController::class, 'books'])->name('parishes.books')->metadata(['archive_ids' => ['parish']]);

        Route::get('parishes/{parish}/settlements/export', [SettlementController::class, 'export'])->name('settlements.export');
        Route::resource('parishes.settlements', SettlementController::class)
            ->only(['store', 'destroy'])
            ->shallow()
            ->names('settlements');
        Route::get('parishes/{parish}/settlements', [SettlementController::class, 'index'])->name('settlements.index')->metadata(['archive_ids' => ['parish']]);
        Route::get('settlements/{settlement}', [SettlementController::class, 'show'])->name('settlements.show')->metadata(['archive_ids' => ['settlement']]);
        Route::patch('settlements/{settlement}', [SettlementController::class, 'update'])->name('settlements.update');

        Route::resource('settlements.materials', RevisionMaterialController::class)
            ->only(['store', 'destroy'])
            ->shallow()
            ->names('materials');
        Route::get('settlements/{settlement}/materials', [RevisionMaterialController::class, 'index'])->name('materials.index')->metadata(['archive_ids' => ['settlement']]);
        Route::get('materials/{material}', [RevisionMaterialController::class, 'show'])->name('materials.show')->metadata(['archive_ids' => ['material']]);
        Route::patch('materials/{material}', [RevisionMaterialController::class, 'update'])->name('materials.update');

        Route::prefix('materials/{material}/households')->name('households.')->controller(HouseholdController::class)->group(function (): void {
            Route::post('/', 'store')->name('store');
            Route::get('/{record}', 'show')->name('show')->metadata(['archive_ids' => ['material', 'record']]);
            Route::delete('/{record}', 'destroy')->name('destroy')->metadata(['archive_ids' => ['record']]);
            Route::patch('/{record}', 'update')->name('update')->metadata(['archive_ids' => ['record']]);
        });

        Route::post('books/{book}/import', [MetricBookController::class, 'importRecords'])->name('books.import');
        Route::post('books/{book}/import/preview', [MetricBookController::class, 'previewImport'])->name('books.import-preview');
        Route::resource('books', MetricBookController::class)->only(['store', 'destroy']);
        Route::get('books/{book}', [MetricBookController::class, 'show'])->name('books.show')->metadata(['archive_ids' => ['book']]);
        Route::patch('books/{book}', [MetricBookController::class, 'update'])->name('books.update');

        Route::prefix('books/{book}/records')->name('records.')->controller(ArchiveRecordController::class)->group(function (): void {
            Route::post('/', 'store')->name('store');
            Route::get('/{record}', 'show')->name('show')->metadata(['archive_ids' => ['book', 'record']]);
            Route::delete('/{record}', 'destroy')->name('destroy')->metadata(['archive_ids' => ['record']]);
            Route::patch('/{record}', 'update')->name('update')->metadata(['archive_ids' => ['record']]);
        });
    });
});

require __DIR__.'/settings.php';
