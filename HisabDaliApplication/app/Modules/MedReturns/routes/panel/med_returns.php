<?php

// M83.04 Medicine given back to companies or exchanged (/panel/med_returns, names panel.med_returns.*). Written by hand (batch 46): the pages
// are a process (given, waiting, answered). Loaded by routes/panel.php inside its group. Only while M83 is on.

use App\Modules\MedReturns\Controllers\MedReturnController;
use Illuminate\Support\Facades\Route;

Route::prefix('med_returns')->name('med_returns.')->controller(MedReturnController::class)->middleware(['module:M83', 'permission:commerce.pharmacy.return.view'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{medReturn}', 'show')->name('show')->whereUuid('medReturn');
    Route::get('/{medReturn}/paper', 'paper')->name('paper')->whereUuid('medReturn');

    Route::middleware('permission:commerce.pharmacy.return.record')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/{medReturn}/undo', 'undo')->name('undo')->whereUuid('medReturn');
        Route::get('/{medReturn}/answer', 'answer')->name('answer')->whereUuid('medReturn');
        Route::post('/{medReturn}/answer', 'saveAnswer')->name('answer.store')->whereUuid('medReturn');
        Route::post('/{medReturn}/answer/{answer}/undo', 'undoAnswer')->name('answer.undo')->whereUuid(['medReturn', 'answer']);
    });
});
