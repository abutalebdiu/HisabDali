<?php

// M63.01 IMEI and serial numbers (/panel/serials). Written by hand (batch 38). Loaded by routes/panel.php inside its group. Only while M63 is on for the business.

use App\Modules\Serials\Controllers\SerialController;
use App\Modules\Serials\Controllers\SerialPaperController;
use Illuminate\Support\Facades\Route;

Route::prefix('serials')->name('serials.')->middleware(['module:M63'])->whereUuid(['unit', 'purchase', 'sale', 'item', 'line'])->group(function () {
    Route::middleware('permission:core.inventory.item.view')->group(function () {
        Route::get('/', [SerialController::class, 'index'])->name('index');
        Route::get('/{unit}', [SerialController::class, 'show'])->name('show');
    });
    Route::get('/count', [SerialController::class, 'count'])->name('count')->middleware('permission:core.inventory.stock.view');

    Route::middleware('permission:commerce.phone_shop.serial.manage')->group(function () {
        Route::get('/purchase/{purchase}', [SerialPaperController::class, 'purchase'])->name('purchase');
        Route::post('/purchase/{purchase}/{item}', [SerialPaperController::class, 'savePurchase'])->name('purchase.save');
        Route::get('/opening/{item}', [SerialPaperController::class, 'opening'])->name('opening');
        Route::post('/opening/{item}', [SerialPaperController::class, 'saveOpening'])->name('opening.save');
        Route::get('/sale/{sale}', [SerialPaperController::class, 'sale'])->name('sale');
        Route::post('/sale/{sale}/{line}', [SerialPaperController::class, 'saveSale'])->name('sale.save');
        Route::post('/sale/{sale}/{line}/back', [SerialPaperController::class, 'saveBack'])->name('sale.back');
        Route::put('/{unit}', [SerialController::class, 'update'])->name('update');
        Route::delete('/{unit}', [SerialController::class, 'destroy'])->name('destroy');
    });

    // Off the stock and back again: a paper of the stock is written.
    Route::middleware(['permission:commerce.phone_shop.serial.manage', 'permission:core.inventory.stock.adjust'])->group(function () {
        Route::post('/{unit}/gone', [SerialController::class, 'gone'])->name('gone');
        Route::post('/{unit}/found', [SerialController::class, 'found'])->name('found');
    });
});
