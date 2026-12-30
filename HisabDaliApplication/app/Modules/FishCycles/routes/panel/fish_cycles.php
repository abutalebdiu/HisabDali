<?php

// M85.02 The cycles of a fish farm (/panel/fish_cycles). Loaded by routes/panel.php inside its group. Only while M85 is on. Written by hand (batch 47).
// The keys are those of the records of animals (M30.02); {cycle} is the id of the batch, so that a cycle begun on the pages of animals opens here too.

use App\Modules\FishCycles\Controllers\FishCycleController;
use Illuminate\Support\Facades\Route;

Route::prefix('fish_cycles')->name('fish_cycles.')->controller(FishCycleController::class)->middleware(['module:M85', 'permission:agri.livestock.unit.view'])->whereUuid(['cycle', 'stocking', 'move'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::middleware('permission:agri.livestock.unit.manage')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{cycle}/edit', 'edit')->name('edit');
        Route::put('/{cycle}', 'update')->name('update');
        Route::get('/{cycle}/more', 'more')->name('more');
        Route::post('/{cycle}/more', 'stock')->name('stock');
        Route::post('/{cycle}/more/{stocking}/back', 'unstock')->name('unstock');
        Route::get('/{cycle}/move', 'moving')->name('moving');
        Route::post('/{cycle}/move', 'move')->name('move');
        Route::post('/{cycle}/move/{move}/back', 'unmove')->name('unmove');
        Route::get('/{cycle}/finish', 'finish')->name('finish');
        Route::post('/{cycle}/finish', 'close')->name('close');
        Route::post('/{cycle}/reopen', 'reopen')->name('reopen');
        Route::post('/{cycle}/cancel', 'cancel')->name('cancel');
    });
    Route::get('/{cycle}', 'show')->name('show');
});
