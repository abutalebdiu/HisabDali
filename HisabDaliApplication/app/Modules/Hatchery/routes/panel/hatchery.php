<?php

// M85.05 The hatchery (/panel/hatchery, panel.hatchery.*): brood fish, rounds, spawn and fry, their sales, and the report by month.
// Loaded by routes/panel.php inside its group. Only while M85 is on. The pages of brood fish started from "php artisan hisab:crud
// hatch_broods"; the rest is written by hand (batch 47).

use App\Modules\Hatchery\Controllers\HatchBroodController;
use App\Modules\Hatchery\Controllers\HatchCostController;
use App\Modules\Hatchery\Controllers\HatcheryController;
use App\Modules\Hatchery\Controllers\HatchLotController;
use App\Modules\Hatchery\Controllers\HatchRunController;
use App\Modules\Hatchery\Controllers\HatchSaleController;
use Illuminate\Support\Facades\Route;

Route::prefix('hatchery')->name('hatchery.')->middleware(['module:M85', 'permission:agri.fishery.hatchery.view'])->group(function () {
    $record = 'permission:agri.fishery.hatchery.record';
    $sell = 'permission:agri.fishery.hatchery.sell';
    $manage = 'permission:agri.fishery.hatchery.manage';

    Route::controller(HatcheryController::class)->group(function () use ($manage) {
        Route::get('/', 'index')->name('index');
        Route::get('/report', 'report')->name('report');
        Route::get('/print/{what}', 'paper')->name('print')->whereIn('what', ['rounds', 'report', 'sales']);
        Route::get('/export/{what}', 'export')->name('export')->whereIn('what', ['rounds', 'report', 'sales'])->middleware('permission:core.report.report.export');
        Route::put('/have', 'have')->name('have')->middleware($manage);
    });

    Route::prefix('broods')->name('broods.')->controller(HatchBroodController::class)->whereUuid(['brood', 'move'])->group(function () use ($record, $manage) {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create')->middleware($record);
        Route::post('/', 'store')->name('store')->middleware($record);
        Route::get('/{brood}', 'show')->name('show');
        Route::get('/{brood}/edit', 'edit')->name('edit')->middleware($record);
        Route::put('/{brood}', 'update')->name('update')->middleware($record);
        Route::post('/{brood}/moves', 'move')->name('move')->middleware($record);
        Route::put('/{brood}/away', 'away')->name('away')->middleware($record);
        Route::post('/moves/{move}/undo', 'undo')->name('undo')->middleware($manage);
    });

    Route::prefix('rounds')->name('rounds.')->controller(HatchRunController::class)->whereUuid('round')->group(function () use ($record, $manage) {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create')->middleware($record);
        Route::post('/', 'store')->name('store')->middleware($record);
        Route::get('/{round}', 'show')->name('show');
        Route::get('/{round}/edit', 'edit')->name('edit')->middleware($record);
        Route::put('/{round}', 'update')->name('update')->middleware($record);
        Route::post('/{round}/finish', 'finish')->name('finish')->middleware($record);
        Route::post('/{round}/reopen', 'reopen')->name('reopen')->middleware($record);
        Route::post('/{round}/cancel', 'cancel')->name('cancel')->middleware($manage);
        Route::post('/{round}/lots', 'lot')->name('lot')->middleware($record);
    });

    Route::prefix('costs')->name('costs.')->controller(HatchCostController::class)->whereUuid(['cost', 'of'])->group(function () use ($record, $manage) {
        Route::get('/{on}/{of}/create', 'create')->name('create')->whereIn('on', ['round', 'brood'])->middleware($record);
        Route::post('/{on}/{of}', 'store')->name('store')->whereIn('on', ['round', 'brood'])->middleware($record);
        Route::post('/{cost}/undo', 'undo')->name('undo')->middleware($manage);
    });

    Route::prefix('lots')->name('lots.')->controller(HatchLotController::class)->whereUuid(['lot', 'move'])->group(function () use ($record, $manage) {
        Route::get('/{lot}', 'show')->name('show');
        Route::post('/{lot}/nurse', 'nurse')->name('nurse')->middleware($record);
        Route::post('/{lot}/counted', 'counted')->name('counted')->middleware($record);
        Route::post('/{lot}/moves', 'move')->name('move')->middleware($record);
        Route::post('/{lot}/undo', 'undo')->name('undo')->middleware($manage);
        Route::post('/moves/{move}/undo', 'undoMove')->name('undo_move')->middleware($manage);
    });

    // Money of buyers: for who may sell.
    Route::prefix('sales')->name('sales.')->controller(HatchSaleController::class)->whereUuid('sale')->middleware($sell)->group(function () use ($manage) {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{sale}', 'show')->name('show');
        Route::get('/{sale}/receipt', 'receipt')->name('receipt');
        Route::post('/{sale}/undo', 'undo')->name('undo')->middleware($manage);
    });
});
