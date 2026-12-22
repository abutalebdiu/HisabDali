<?php

// M80.10, M80.11 Lifting one's own ad, and the orders of it. Added by hand (batch 20). Loaded by routes/site.php (Modules::routeFiles('site')):
// URL /account/ads/{ad}/boost and /account/ad_orders. The payment company sends the browser back to shop.pay.back.

use App\Modules\AdBoosts\Controllers\BoostController;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\OnlinePayments\Support\OnlinePaymentSettings;
use Illuminate\Support\Facades\Route;

$send = 'throttle:'.(int) AdSettings::get('send_per_minute').',1,ads-write';

Route::controller(BoostController::class)->prefix('account')->name('account.')->middleware('auth')->whereUuid(['ad', 'order'])->group(function () use ($send) {
    Route::get('/ads/{ad}/boost', 'show')->name('ads.boost');
    Route::post('/ads/{ad}/boost', 'store')->name('ads.boost.store')->middleware($send);
    Route::get('/ad_orders', 'index')->name('ad_orders.index');
    Route::get('/ad_orders/{order}', 'order')->name('ad_orders.show');
    Route::get('/ad_orders/{order}/receipt', 'receipt')->name('ad_orders.receipt');
    Route::post('/ad_orders/{order}/pay', 'pay')->name('ad_orders.pay')->middleware($send);
    Route::post('/ad_orders/{order}/cancel', 'cancel')->name('ad_orders.cancel')->middleware($send);
    Route::post('/ad_orders/{order}/online', 'online')->name('ad_orders.online')->middleware('throttle:'.(int) OnlinePaymentSettings::get('tries_per_minute').',1,ad-orders-online');
});
