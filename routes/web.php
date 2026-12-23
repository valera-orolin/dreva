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
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::prefix('archive')->name('archive.')->group(function (): void {
        Route::resource('surnames', SurnameController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
        Route::prefix('parishes/{parish}/surnames')->name('parish-surnames.')->scopeBindings()->controller(ParishSurnameController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('/attach', 'attach')->name('attach');
            Route::get('/export', 'export')->name('export');
            Route::get('/{surname}', 'show')->name('show');
            Route::patch('/{surname}', 'update')->name('update');
            Route::delete('/{surname}', 'destroy')->name('destroy');
        });
        Route::resource('parishes', ParishController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
        Route::get('parishes/{parish}/books', [ParishController::class, 'books'])->name('parishes.books');
        Route::post('books/{book}/import', [MetricBookController::class, 'importRecords'])->name('books.import');
        Route::post('books/{book}/import/preview', [MetricBookController::class, 'previewImport'])->name('books.import-preview');
        Route::get('parishes/{parish}/settlements', [SettlementController::class, 'index'])->name('settlements.index');
        Route::get('parishes/{parish}/settlements/export', [SettlementController::class, 'export'])->name('settlements.export');
        Route::post('parishes/{parish}/settlements', [SettlementController::class, 'store'])->name('settlements.store');
        Route::get('settlements/{settlement}', [SettlementController::class, 'show'])->name('settlements.show');
        Route::patch('settlements/{settlement}', [SettlementController::class, 'update'])->name('settlements.update');
        Route::delete('settlements/{settlement}', [SettlementController::class, 'destroy'])->name('settlements.destroy');
        Route::get('settlements/{settlement}/materials', [RevisionMaterialController::class, 'index'])->name('materials.index');
        Route::post('settlements/{settlement}/materials', [RevisionMaterialController::class, 'store'])->name('materials.store');
        Route::get('materials/{material}', [RevisionMaterialController::class, 'show'])->name('materials.show');
        Route::patch('materials/{material}', [RevisionMaterialController::class, 'update'])->name('materials.update');
        Route::delete('materials/{material}', [RevisionMaterialController::class, 'destroy'])->name('materials.destroy');
        Route::post('materials/{material}/households', [HouseholdController::class, 'store'])->name('households.store');
        Route::get('materials/{material}/households/{record}', [HouseholdController::class, 'show'])->name('households.show');
        Route::patch('materials/{material}/households/{record}', [HouseholdController::class, 'update'])->name('households.update');
        Route::delete('materials/{material}/households/{record}', [HouseholdController::class, 'destroy'])->name('households.destroy');
        Route::post('books', [MetricBookController::class, 'store'])->name('books.store');
        Route::get('books/{book}', [MetricBookController::class, 'show'])->name('books.show');
        Route::patch('books/{book}', [MetricBookController::class, 'update'])->name('books.update');
        Route::delete('books/{book}', [MetricBookController::class, 'destroy'])->name('books.destroy');
        Route::post('books/{book}/records', [ArchiveRecordController::class, 'store'])->name('records.store');
        Route::get('books/{book}/records/{record}', [ArchiveRecordController::class, 'show'])->name('records.show');
        Route::patch('books/{book}/records/{record}', [ArchiveRecordController::class, 'update'])->name('records.update');
        Route::delete('books/{book}/records/{record}', [ArchiveRecordController::class, 'destroy'])->name('records.destroy');
    });
});

require __DIR__.'/settings.php';
