<?php

// M18.11 The seller's payouts. Added by hand (batch 16). Loaded by routes/panel.php inside its group:
// URL /panel/seller/payouts, route names panel.seller_payouts.*; needs module M15 on.

use App\Modules\SellerPayouts\Controllers\SellerPayoutController;
use Illuminate\Support\Facades\Route;

Route::prefix('seller/payouts')->name('seller_payouts.')->middleware(['module:M15', 'permission:commerce.seller.dues.view'])->controller(SellerPayoutController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{number}', 'show')->where('number', 'PO-[0-9]{2}-[0-9]{6,9}')->name('show');
    Route::post('/account', 'account')->name('account')->middleware(['permission:commerce.seller.payout.update', 'throttle:10,1']);
});
