<?php

// M15.08 Where a buyer's order is. Added by hand (batch 12). Loaded by routes/site.php (Modules::routeFiles('site')):
// URL /shop/order-status, route names shop.order_status and shop.order_status.show. Few tries a minute, so numbers
// and mobiles cannot be guessed.

use App\Modules\SellerOrders\Controllers\OrderStatusController;
use App\Modules\SellerOrders\Support\SellerOrderSettings;
use Illuminate\Support\Facades\Route;

Route::prefix('shop/order-status')->name('shop.')->controller(OrderStatusController::class)->group(function () {
    Route::get('/', 'form')->name('order_status');
    Route::post('/', 'show')->name('order_status.show')->middleware('throttle:'.(int) SellerOrderSettings::get('status_per_minute').',1');
});
