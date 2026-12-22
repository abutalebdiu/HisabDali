<?php

// M17.01 to M17.04 The bag, the checkout and the buyer's order. Added by hand (batch 13). Loaded by routes/site.php
// (Modules::routeFiles('site')): URLs /shop/cart, /shop/checkout and /shop/orders/{number}, route names shop.*.
// Nobody has to sign in; whose order it is is decided by OrderAccess.

use App\Modules\ShopOrders\Controllers\CartController;
use App\Modules\ShopOrders\Controllers\CheckoutController;
use App\Modules\ShopOrders\Controllers\OrderController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('shop')->name('shop.')->group(function () {
    Route::controller(CartController::class)->group(function () {
        Route::get('/cart', 'show')->name('cart');
        Route::post('/cart', 'add')->name('cart.add')->middleware('throttle:120,1,shop-cart');
        Route::post('/cart/update', 'update')->name('cart.update')->middleware('throttle:120,1,shop-cart');
    });

    Route::controller(CheckoutController::class)->group(function () {
        Route::get('/checkout', 'show')->name('checkout');
        Route::post('/checkout', 'store')->name('checkout.store')->middleware('throttle:'.(int) config('hisabdali.shop_orders.place_per_minute').',1');
        Route::post('/checkout/quote', 'quote')->name('checkout.quote')->middleware('throttle:'.(int) config('hisabdali.shop_orders.quote_per_minute').',1');
    });

    Route::controller(OrderController::class)->prefix('orders/{number}')->where(['number' => 'HD-[0-9]{6}-[0-9]{4,8}', 'part' => 'SO-[0-9]{2}-[0-9]{6,10}'])->group(function () {
        Route::get('/', 'show')->name('order');
        Route::post('/{part}/cancel', 'cancel')->name('order.cancel')->middleware('throttle:20,1,shop-orders');
        Route::post('/{part}/got', 'got')->name('order.got')->middleware('throttle:20,1,shop-orders');
        Route::post('/{part}/return', 'askReturn')->name('order.return')->middleware('throttle:20,1,shop-orders');
        Route::post('/{part}/return/withdraw', 'withdrawReturn')->name('order.return.withdraw')->middleware('throttle:20,1,shop-orders');
    });

    // The old address of "where is my order"; still in banners, links and bookmarks.
    Route::get('/track', fn (Request $request) => redirect()->route('shop.order_status', array_filter(['number' => mb_substr((string) $request->query('number'), 0, 30)])))->name('track');
});
