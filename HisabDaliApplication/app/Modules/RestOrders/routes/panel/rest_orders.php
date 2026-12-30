<?php

// M82.02 Tables and orders of a restaurant (/panel/rest_orders, names panel.rest_orders.*). Added by hand (batch 46). Loaded by routes/panel.php inside its
// group. Only while M82 is on. Bills are App\Modules\RestBills.

use App\Modules\RestOrders\Controllers\RestOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('rest_orders')->name('rest_orders.')->middleware(['module:M82', 'permission:service.restaurant.order.view'])->whereUuid(['restOrder', 'line'])->group(function () {
    Route::get('/', [RestOrderController::class, 'index'])->name('index');
    Route::get('/day', [RestOrderController::class, 'day'])->name('day');
    Route::get('/{restOrder}', [RestOrderController::class, 'show'])->name('show');

    Route::middleware('permission:service.restaurant.order.record')->group(function () {
        Route::get('/create', [RestOrderController::class, 'create'])->name('create');
        Route::post('/', [RestOrderController::class, 'store'])->name('store');
        Route::get('/{restOrder}/more', [RestOrderController::class, 'more'])->name('more');
        Route::post('/{restOrder}/more', [RestOrderController::class, 'add'])->name('add');
        Route::post('/{restOrder}/send', [RestOrderController::class, 'send'])->name('send');
        Route::post('/{restOrder}/details', [RestOrderController::class, 'details'])->name('details');
        Route::post('/{restOrder}/move', [RestOrderController::class, 'move'])->name('move');
        Route::post('/{restOrder}/join', [RestOrderController::class, 'join'])->name('join');
        Route::post('/{restOrder}/lines/{line}', [RestOrderController::class, 'change'])->name('lines.change');
    });

    Route::post('/{restOrder}/lines/{line}/cancel', [RestOrderController::class, 'cancelLine'])->middleware('permission:service.restaurant.order.cancel')->name('lines.cancel');
    Route::post('/{restOrder}/cancel', [RestOrderController::class, 'cancel'])->middleware('permission:service.restaurant.order.cancel,service.restaurant.order.record')->name('cancel');

    Route::middleware('permission:service.restaurant.menu.manage')->group(function () {
        Route::get('/settings', [RestOrderController::class, 'settings'])->name('settings');
        Route::post('/settings', [RestOrderController::class, 'saveSettings'])->name('settings.save');
    });
});
