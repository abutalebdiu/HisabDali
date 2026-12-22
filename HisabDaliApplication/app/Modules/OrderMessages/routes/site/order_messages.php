<?php

// M22.04 What a buyer wants to hear about their orders. Added by hand (batch 15). Loaded by routes/site.php
// (Modules::routeFiles('site')): /account/order_messages for a signed-in buyer, and the SMS of one order for whoever placed it.

use App\Modules\OrderMessages\Controllers\BuyerMessageController;
use Illuminate\Support\Facades\Route;

Route::controller(BuyerMessageController::class)->group(function () {
    Route::prefix('account')->name('account.')->middleware('auth')->group(function () {
        // /account/messages is the page of messages about ads since batch 20 (AdChats); the route names here stayed.
        Route::get('/order_messages', 'edit')->name('messages.edit');
        Route::put('/order_messages', 'update')->name('messages.update')->middleware('throttle:30,1');
    });

    Route::post('/shop/orders/{number}/sms', 'sms')->name('shop.order.sms')->where('number', 'HD-[0-9]{6}-[0-9]{4,8}')->middleware('throttle:30,1');
});
