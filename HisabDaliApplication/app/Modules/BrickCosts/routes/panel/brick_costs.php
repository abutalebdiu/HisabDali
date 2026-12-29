<?php

// M72.02 Coal, soil, transport and other costs of a brick kiln (/panel/brick_costs, panel.brick_costs.*). Written by hand (batch 42):
// a cost is an ordinary expense voucher, there is no table to make pages for. Loaded by routes/panel.php inside its group.

use App\Modules\BrickCosts\Controllers\BrickCostController;
use Illuminate\Support\Facades\Route;

Route::prefix('brick_costs')->name('brick_costs.')->middleware('module:M72')->controller(BrickCostController::class)->whereUuid('cost')->group(function () {
    Route::middleware('permission:commerce.brick.cost.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/report', 'report')->name('report');
        Route::get('/print', 'paper')->name('print');
        Route::get('/export', 'export')->name('export')->middleware('permission:core.report.report.export');
        Route::get('/{cost}/receipt', 'photo')->name('photo');
    });
    Route::middleware('permission:commerce.brick.cost.record')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/use', 'use')->name('use');
        Route::post('/use', 'storeUse')->name('use.store');
        Route::post('/{cost}/undo', 'undo')->name('undo');
    });
});
