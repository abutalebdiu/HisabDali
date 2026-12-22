<?php

// M17.08 The buyer's yes or no to another weight or price. Added by hand (batch 14). Loaded by routes/site.php
// (Modules::routeFiles('site')); nobody has to sign in, OrderAccess decides whose order it is.

use App\Modules\OrderChanges\Controllers\BuyerAnswerController;
use Illuminate\Support\Facades\Route;

Route::post('/shop/orders/{number}/{part}/change', BuyerAnswerController::class)->name('shop.order.change')
    ->where(['number' => 'HD-[0-9]{6}-[0-9]{4,8}', 'part' => 'SO-[0-9]{2}-[0-9]{6,10}'])->middleware('throttle:30,1');
