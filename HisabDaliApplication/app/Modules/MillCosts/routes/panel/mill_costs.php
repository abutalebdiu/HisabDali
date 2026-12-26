<?php

// M61.05 Costs of a rice mill and a cold storage. URL /panel/mill_costs, names panel.mill_costs.*. Loaded by routes/panel.php inside its
// group. Written by hand (batch 37): an entry is an ordinary expense and has no table of its own.

use App\Modules\MillCosts\Controllers\MillCostController;
use Illuminate\Support\Facades\Route;

Route::prefix('mill_costs')->name('mill_costs.')->controller(MillCostController::class)->middleware('module:M61')->whereUuid('cost')->group(function () {
    Route::middleware('permission:agri.rice_mill.cost.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{cost}/receipt', 'photo')->name('photo');
    });

    Route::middleware('permission:agri.rice_mill.cost.record')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/{cost}/again', 'again')->name('again');
        Route::post('/{cost}/undo', 'undo')->name('undo');
    });
});
