<?php

// M61.01 Buying paddy (/panel/paddy_buys, panel.paddy_buys.*). Loaded by routes/panel.php inside its group. Only while M61 is on.
// The list is for who sees the mill, buying and taking back have the common keys of purchases. Added by hand (batch 37).

use App\Modules\PaddyBuys\Controllers\PaddyBuyController;
use Illuminate\Support\Facades\Route;

Route::prefix('paddy_buys')->name('paddy_buys.')->middleware(['module:M61', 'permission:agri.rice_mill.mill.view'])->controller(PaddyBuyController::class)->whereUuid('buy')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/print', 'paper')->name('print');
    Route::get('/export', 'export')->name('export')->middleware('permission:core.report.report.export');

    Route::middleware('permission:core.purchase.purchase.create')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
    });

    Route::get('/{buy}', 'show')->name('show');
    Route::get('/{buy}/slip', 'slip')->name('slip');
    Route::post('/{buy}/undo', 'undo')->name('undo')->middleware('permission:core.purchase.purchase.reverse');
});
