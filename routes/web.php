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
        Route::resource('surnames', SurnameController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
        Route::scopeBindings()->group(function (): void {
            Route::prefix('parishes/{parish}/surnames')->name('parish-surnames.')->controller(ParishSurnameController::class)->group(function (): void {
                Route::post('/attach', 'attach')->name('attach');
                Route::get('/export', 'export')->name('export');
                Route::patch('/{surname}', 'update')->name('update');
            });
            Route::resource('parishes.surnames', ParishSurnameController::class)
                ->only(['index', 'store', 'show', 'destroy'])
                ->names('parish-surnames');
        });
        Route::resource('parishes', ParishController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
        Route::get('parishes/{parish}/books', [ParishController::class, 'books'])->name('parishes.books');

        Route::get('parishes/{parish}/settlements/export', [SettlementController::class, 'export'])->name('settlements.export');
        Route::resource('parishes.settlements', SettlementController::class)
            ->only(['index', 'store', 'show', 'destroy'])
            ->shallow()
            ->names('settlements');
        Route::patch('settlements/{settlement}', [SettlementController::class, 'update'])->name('settlements.update');

        Route::resource('settlements.materials', RevisionMaterialController::class)
            ->only(['index', 'store', 'show', 'destroy'])
            ->shallow()
            ->names('materials');
        Route::patch('materials/{material}', [RevisionMaterialController::class, 'update'])->name('materials.update');

        Route::resource('materials.households', HouseholdController::class)
            ->only(['store', 'show', 'destroy'])
            ->parameters(['households' => 'record'])
            ->names('households');
        Route::patch('materials/{material}/households/{record}', [HouseholdController::class, 'update'])->name('households.update');

        Route::post('books/{book}/import', [MetricBookController::class, 'importRecords'])->name('books.import');
        Route::post('books/{book}/import/preview', [MetricBookController::class, 'previewImport'])->name('books.import-preview');
        Route::resource('books', MetricBookController::class)->only(['store', 'show', 'destroy']);
        Route::patch('books/{book}', [MetricBookController::class, 'update'])->name('books.update');

        Route::resource('books.records', ArchiveRecordController::class)
            ->only(['store', 'show', 'destroy'])
            ->names('records');
        Route::patch('books/{book}/records/{record}', [ArchiveRecordController::class, 'update'])->name('records.update');
    });
});

require __DIR__.'/settings.php';
