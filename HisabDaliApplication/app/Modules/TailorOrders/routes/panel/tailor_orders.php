<?php

// M62.02, M62.03 Orders of a tailor (/panel/tailor_orders). Added by hand (batch 37). Loaded by routes/panel.php inside its group. Only while M62 is on for the business.

use App\Modules\TailorOrders\Controllers\TailorOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('tailor_orders')->name('tailor_orders.')->middleware(['module:M62', 'permission:commerce.tailoring.order.view'])->whereUuid('tailorOrder')->group(function () {
    Route::get('/', [TailorOrderController::class, 'index'])->name('index');
    Route::get('/report', [TailorOrderController::class, 'report'])->name('report');
    Route::get('/{tailorOrder}', [TailorOrderController::class, 'show'])->name('show');
    Route::get('/{tailorOrder}/memo', [TailorOrderController::class, 'memo'])->name('memo');

    Route::middleware('permission:commerce.tailoring.order.create')->group(function () {
        Route::get('/create', [TailorOrderController::class, 'create'])->name('create');
        Route::post('/', [TailorOrderController::class, 'store'])->name('store');
        Route::post('/{tailorOrder}/pay', [TailorOrderController::class, 'pay'])->name('pay');
    });

    Route::middleware('permission:commerce.tailoring.order.manage')->group(function () {
        Route::get('/{tailorOrder}/edit', [TailorOrderController::class, 'edit'])->name('edit');
        Route::put('/{tailorOrder}', [TailorOrderController::class, 'update'])->name('update');
        Route::get('/{tailorOrder}/cancel', [TailorOrderController::class, 'cancelForm'])->name('cancel');
        Route::post('/{tailorOrder}/cancel', [TailorOrderController::class, 'cancel'])->name('cancel.save');
        Route::post('/{tailorOrder}/settle', [TailorOrderController::class, 'settle'])->name('settle');
    });
});
