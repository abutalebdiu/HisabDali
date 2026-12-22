<?php

// M19.02, M19.03 The buyer's own order: another code, the day they come. Added by hand (batch 14). Loaded by routes/site.php
// (Modules::routeFiles('site')): URLs under /shop/orders/{number}/{part}, route names shop.order.*.

use App\Modules\Delivery\Controllers\BuyerDoorController;
use App\Modules\Delivery\Support\DeliverySettings;
use Illuminate\Support\Facades\Route;

Route::controller(BuyerDoorController::class)->prefix('shop/orders/{number}/{part}')->name('shop.order.')
    ->where(['number' => 'HD-[0-9]{6}-[0-9]{4,8}', 'part' => 'SO-[0-9]{2}-[0-9]{6,10}'])->group(function () {
        Route::post('/code', 'newCode')->name('code')->middleware('throttle:'.(int) DeliverySettings::get('new_codes_per_hour').',60');
        Route::post('/day', 'day')->name('day')->middleware('throttle:30,1');
    });
