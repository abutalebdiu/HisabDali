<?php

// M72.03 Money given ahead at a brick kiln, what was agreed for a season, and settling (/panel/brick_dadons, /panel/brick_deals). Loaded by
// routes/panel.php inside its group. Only while M72 is on. What somebody earned is on the pages of settling: they need the key of wages too.
// Added by hand (batch 42).

use App\Modules\BrickDadons\Controllers\BrickDadonController;
use App\Modules\BrickDadons\Controllers\BrickDealController;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:M72', 'permission:commerce.brick.dadon.view'])->whereUuid(['party', 'settling', 'brickDadon', 'brickDeal', 'brickSardar', 'operation'])->group(function () {
    Route::prefix('brick_dadons')->name('brick_dadons.')->group(function () {
        Route::get('/', [BrickDadonController::class, 'index'])->name('index');
        Route::get('/report', [BrickDadonController::class, 'report'])->name('report');
        Route::get('/{party}', [BrickDadonController::class, 'person'])->name('person');

        Route::middleware('permission:commerce.brick.wage.view')->group(function () {
            Route::get('/settlings/{settling}', [BrickDadonController::class, 'settling'])->name('settling');
            Route::get('/settlings/{settling}/print', [BrickDadonController::class, 'printSettling'])->name('settling.print');
        });

        Route::middleware('permission:commerce.brick.dadon.manage')->group(function () {
            Route::get('/give', [BrickDadonController::class, 'create'])->name('give');
            Route::post('/', [BrickDadonController::class, 'store'])->name('store');
            Route::post('/rows/{brickDadon}/undo', [BrickDadonController::class, 'undo'])->name('undo');

            Route::middleware('permission:commerce.brick.wage.view')->group(function () {
                Route::get('/{party}/settle', [BrickDadonController::class, 'settle'])->name('settle');
                Route::post('/{party}/settle', [BrickDadonController::class, 'storeSettle'])->name('settle.store');
                Route::post('/settlings/{settling}/undo', [BrickDadonController::class, 'undoSettling'])->name('settling.undo');
            });
        });
    });

    Route::prefix('brick_deals')->name('brick_deals.')->group(function () {
        Route::get('/paper/{brickSardar}/{operation}', [BrickDealController::class, 'paper'])->name('paper');

        Route::middleware('permission:commerce.brick.dadon.manage')->group(function () {
            Route::get('/create', [BrickDealController::class, 'create'])->name('create');
            Route::post('/', [BrickDealController::class, 'store'])->name('store');
            Route::get('/{brickDeal}/edit', [BrickDealController::class, 'edit'])->name('edit');
            Route::put('/{brickDeal}', [BrickDealController::class, 'update'])->name('update');
            Route::delete('/{brickDeal}', [BrickDealController::class, 'destroy'])->name('destroy');
        });
    });
});
