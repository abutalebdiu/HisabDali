<?php

// M18.04 The seller's money paid online. Added by hand (batch 15). Loaded by routes/panel.php inside its group:
// URL /panel/seller/online_money, route names panel.online_money.*; needs module M15 on.

use App\Modules\OnlinePayments\Controllers\SellerMoneyController;
use Illuminate\Support\Facades\Route;

Route::prefix('seller/online_money')->name('online_money.')->middleware(['module:M15', 'permission:commerce.seller.dues.view'])->controller(SellerMoneyController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/{hold}/write', 'write')->whereUuid('hold')->name('write')->middleware('permission:core.ledger.expense.create');
});
