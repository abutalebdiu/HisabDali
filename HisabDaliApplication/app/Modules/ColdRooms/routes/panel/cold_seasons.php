<?php

// M61.02, M61.03 Seasons of the cold storage and the rent of a sack. Loaded by routes/panel.php inside its group:
// URL /panel/cold_seasons. Added by hand (batch 37).

use App\Modules\ColdRooms\Controllers\ColdSeasonController;
use Illuminate\Support\Facades\Route;

Route::prefix('cold_seasons')->name('cold_seasons.')->controller(ColdSeasonController::class)->middleware('module:M61')->group(function () {
    Route::middleware('permission:agri.rice_mill.storage.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{season}', 'show')->name('show')->whereUuid('season');
    });

    Route::middleware('permission:agri.rice_mill.storage.manage')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::put('/settings', 'settings')->name('settings');
        Route::put('/{season}', 'update')->name('update')->whereUuid('season');
        Route::delete('/{season}', 'destroy')->name('destroy')->whereUuid('season');
        Route::post('/{season}/rates', 'storeRate')->name('rates.store')->whereUuid('season');
        Route::delete('/{season}/rates/{rate}', 'destroyRate')->name('rates.destroy')->whereUuid(['season', 'rate']);
    });
});
