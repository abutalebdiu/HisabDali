<?php

// M61.02 Sacks of farmers in the cold storage. Loaded by routes/panel.php inside its group: URL /panel/cold_lots. Added by hand (batch 37).

use App\Modules\ColdLots\Controllers\ColdLotController;
use Illuminate\Support\Facades\Route;

Route::prefix('cold_lots')->name('cold_lots.')->controller(ColdLotController::class)->middleware('module:M61')->group(function () {
    Route::middleware('permission:agri.rice_mill.storage.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/farmers/{party}', 'farmer')->name('farmer')->whereUuid('party');
        Route::get('/{lot}', 'show')->name('show')->whereUuid('lot');
        Route::get('/{lot}/slip', 'slip')->name('slip')->whereUuid('lot');
    });

    Route::middleware('permission:agri.rice_mill.storage.record')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/{lot}/slip', 'again')->name('again')->whereUuid('lot');
        Route::post('/{lot}/move', 'move')->name('move')->whereUuid('lot');
        Route::post('/{lot}/count', 'count')->name('count')->whereUuid('lot');
    });

    Route::middleware('permission:agri.rice_mill.storage.manage')->group(function () {
        Route::get('/{lot}/edit', 'edit')->name('edit')->whereUuid('lot');
        Route::put('/{lot}', 'update')->name('update')->whereUuid('lot');
        Route::delete('/{lot}', 'destroy')->name('destroy')->whereUuid('lot');
    });
});
