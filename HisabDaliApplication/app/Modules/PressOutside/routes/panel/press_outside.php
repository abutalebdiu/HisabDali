<?php

// M46.05 Printing work done outside (/panel/press_outside, names panel.press_outside.*). Added by hand (batch 29). Loaded by
// routes/panel.php inside its group. Only while M46 is on for the business. Prices, bills and dues: service.press.outside.bill.

use App\Modules\PressOutside\Controllers\PressOutsideBillController;
use App\Modules\PressOutside\Controllers\PressOutsideController;
use Illuminate\Support\Facades\Route;

Route::prefix('press_outside')->name('press_outside.')->middleware(['module:M46', 'permission:service.press.outside.view'])->whereUuid(['work', 'row', 'bill'])->group(function () {
    Route::get('/', [PressOutsideController::class, 'index'])->name('index');
    Route::get('/report', [PressOutsideBillController::class, 'report'])->name('report');

    Route::middleware('permission:service.press.outside.create')->controller(PressOutsideController::class)->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/{work}/back', 'back')->name('back');
        Route::post('/{work}/back/undo', 'undoBack')->name('back.undo');
        Route::post('/{work}/close', 'close')->name('close');
        Route::post('/{work}/cancel', 'cancel')->name('cancel');
    });

    Route::middleware('permission:service.press.outside.bill')->group(function () {
        Route::post('/rows/{row}/price', [PressOutsideController::class, 'price'])->name('price');
        Route::get('/suppliers', [PressOutsideBillController::class, 'suppliers'])->name('suppliers');
        Route::get('/bills/create', [PressOutsideBillController::class, 'create'])->name('bills.create');
        Route::post('/bills', [PressOutsideBillController::class, 'store'])->name('bills.store');
        Route::get('/bills/{bill}', [PressOutsideBillController::class, 'show'])->name('bills.show');
        Route::post('/bills/{bill}/undo', [PressOutsideBillController::class, 'undo'])->name('bills.undo');
    });

    Route::get('/{work}', [PressOutsideController::class, 'show'])->name('show');
    Route::get('/{work}/print', [PressOutsideController::class, 'print'])->name('print');
});
