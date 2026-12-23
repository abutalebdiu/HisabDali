<?php

// M18.11 The seller's payouts. Added by hand (batch 16). Loaded by routes/panel.php inside its group:
// URL /panel/seller/payouts, route names panel.seller_payouts.*; needs M15 on, or M81 (batch 23; DuesDoor).

use App\Modules\Commission\Middleware\DuesDoor;
use App\Modules\SellerPayouts\Controllers\SellerPayoutController;
use Illuminate\Support\Facades\Route;

Route::prefix('seller/payouts')->name('seller_payouts.')->controller(SellerPayoutController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware(DuesDoor::class.':view');
    Route::get('/{number}', 'show')->where('number', 'PO-[0-9]{2}-[0-9]{6,9}')->name('show')->middleware(DuesDoor::class.':view');
    Route::post('/account', 'account')->name('account')->middleware([DuesDoor::class.':view', DuesDoor::class.':payout', 'throttle:10,1']);
});
