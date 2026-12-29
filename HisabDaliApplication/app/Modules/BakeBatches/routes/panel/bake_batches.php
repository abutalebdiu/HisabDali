<?php

// M67.02 What a bakery makes (/panel/bake_batches, panel.bake_batches.*): the morning page, what was really used, the list, one
// batch, taking back. Loaded by routes/panel.php inside its group. Only while M67 is on. Added by hand (batch 40).

use App\Modules\BakeBatches\Controllers\BakeBatchController;
use Illuminate\Support\Facades\Route;

Route::prefix('bake_batches')->name('bake_batches.')->middleware(['module:M67', 'permission:commerce.bakery.batch.view'])->controller(BakeBatchController::class)->whereUuid('batch')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/list', 'list')->name('list');
    Route::get('/print', 'paper')->name('print');
    Route::get('/export', 'export')->name('export')->middleware('permission:core.report.report.export');

    Route::middleware('permission:commerce.bakery.batch.record')->group(function () {
        Route::get('/review', 'review')->name('review');
        Route::post('/', 'store')->name('store');
    });

    Route::get('/{batch}', 'show')->name('show');
    Route::post('/{batch}/undo', 'undo')->name('undo')->middleware('permission:commerce.bakery.batch.manage');
});
