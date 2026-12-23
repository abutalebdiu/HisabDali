<?php

// M33.05 Cost, depreciation and value of assets in the books (/panel/depreciation). Added by hand (batch 25). Loaded by
// routes/panel.php inside its group.

use App\Modules\Depreciation\Controllers\BookController;
use App\Modules\Depreciation\Controllers\DepreciationController;
use App\Modules\Depreciation\Controllers\DisposalController;
use App\Modules\Depreciation\Controllers\RunController;
use Illuminate\Support\Facades\Route;

Route::prefix('depreciation')->name('depreciation.')->middleware(['module:M33', 'permission:core.asset.depreciation.view'])->group(function () {
    Route::get('/', [DepreciationController::class, 'index'])->name('index');
    Route::get('/runs', [RunController::class, 'index'])->name('runs.index');
    Route::get('/runs/{run}', [RunController::class, 'show'])->name('runs.show')->whereUuid('run');
    Route::get('/books/{book}', [BookController::class, 'show'])->name('books.show')->whereUuid('book');
    Route::get('/disposals/{disposal}', [DisposalController::class, 'show'])->name('disposals.show')->whereUuid('disposal');

    Route::middleware('permission:core.asset.depreciation.manage')->group(function () {
        Route::get('/settings', [DepreciationController::class, 'settings'])->name('settings');
        Route::put('/settings', [DepreciationController::class, 'save'])->name('settings.save');
        Route::get('/assets/{asset}/create', [BookController::class, 'create'])->name('books.create')->whereUuid('asset');
        Route::post('/assets/{asset}', [BookController::class, 'store'])->name('books.store')->whereUuid('asset');
        Route::get('/books/{book}/terms', [BookController::class, 'terms'])->name('books.terms')->whereUuid('book');
        Route::post('/books/{book}/terms', [BookController::class, 'change'])->name('books.change')->whereUuid('book');
        Route::post('/books/{book}/terms/drop', [BookController::class, 'drop'])->name('books.drop')->whereUuid('book');
        Route::post('/books/{book}/cancel', [BookController::class, 'cancel'])->name('books.cancel')->whereUuid('book');
    });

    Route::middleware('permission:core.asset.depreciation.post')->group(function () {
        Route::get('/runs/create', [RunController::class, 'create'])->name('runs.create');
        Route::post('/runs', [RunController::class, 'store'])->name('runs.store');
        Route::post('/runs/{run}/undo', [RunController::class, 'undo'])->name('runs.undo')->whereUuid('run');
        Route::get('/books/{book}/dispose', [DisposalController::class, 'create'])->name('disposals.create')->whereUuid('book');
        Route::post('/books/{book}/dispose', [DisposalController::class, 'store'])->name('disposals.store')->whereUuid('book');
        Route::post('/disposals/{disposal}/undo', [DisposalController::class, 'undo'])->name('disposals.undo')->whereUuid('disposal');
    });
});
