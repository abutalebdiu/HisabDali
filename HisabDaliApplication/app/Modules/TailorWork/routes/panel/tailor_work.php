<?php

// M62.03 The work of a tailor (/panel/tailor_work, for who sews: no price, no mobile) and deliveries (/panel/tailor_deliveries). Added by
// hand (batch 37). Loaded by routes/panel.php inside its group. Only while M62 is on for the business.

use App\Modules\TailorWork\Controllers\TailorDeliveryController;
use App\Modules\TailorWork\Controllers\TailorWorkController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M62')->whereUuid(['tailorOrder', 'tailorPiece', 'tailorBill'])->group(function () {
    Route::prefix('tailor_work')->name('tailor_work.')->middleware('permission:commerce.tailoring.work.manage')->group(function () {
        Route::get('/', [TailorWorkController::class, 'index'])->name('index');
        Route::get('/{tailorOrder}', [TailorWorkController::class, 'show'])->name('show');
        Route::get('/{tailorOrder}/slip', [TailorWorkController::class, 'slip'])->name('slip')->middleware('permission:commerce.tailoring.measure.view');
        Route::post('/{tailorOrder}/step', [TailorWorkController::class, 'step'])->name('step');
        Route::post('/{tailorOrder}/worker', [TailorWorkController::class, 'worker'])->name('worker');
        Route::post('/piece/{tailorPiece}/back', [TailorWorkController::class, 'back'])->name('back');
        Route::post('/piece/{tailorPiece}/trial', [TailorWorkController::class, 'trial'])->name('trial');
    });

    Route::prefix('tailor_deliveries')->name('tailor_deliveries.')->middleware('permission:commerce.tailoring.order.view')->group(function () {
        Route::get('/', [TailorDeliveryController::class, 'index'])->name('index');
        Route::get('/receipt/{tailorBill}', [TailorDeliveryController::class, 'receipt'])->name('receipt');
        Route::get('/{tailorOrder}', [TailorDeliveryController::class, 'give'])->name('give')->middleware('permission:commerce.tailoring.order.create');
        Route::post('/{tailorOrder}', [TailorDeliveryController::class, 'store'])->name('store')->middleware('permission:commerce.tailoring.order.create');
        Route::post('/piece/{tailorPiece}/fitting', [TailorDeliveryController::class, 'fitting'])->name('fitting')->middleware('permission:commerce.tailoring.order.create');
        Route::post('/undo/{tailorBill}', [TailorDeliveryController::class, 'undo'])->name('undo')->middleware('permission:commerce.tailoring.order.manage');
    });
});
