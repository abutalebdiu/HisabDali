<?php

// M17.08 The real weight or price of an online order. Added by hand (batch 14). Loaded by routes/panel.php
// (Modules::routeFiles): URL /panel/seller_orders/{order}/change, route names panel.seller_orders.change*; needs module M15 on.

use App\Modules\OrderChanges\Controllers\OrderChangeController;
use Illuminate\Support\Facades\Route;

Route::prefix('seller_orders/{sellerOrder}/change')->name('seller_orders.change')->middleware(['module:M15', 'permission:commerce.seller.order.update'])
    ->whereUuid('sellerOrder')->controller(OrderChangeController::class)->group(function () {
        Route::post('/', 'store')->name('');
        Route::post('/withdraw', 'withdraw')->name('.withdraw');
    });
