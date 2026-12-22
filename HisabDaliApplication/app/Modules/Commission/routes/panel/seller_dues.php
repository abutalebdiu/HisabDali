<?php

// M18.05, M18.09, M18.12 What the seller owes HisabDali. Added by hand (batch 14). Loaded by routes/panel.php inside its group:
// URL /panel/seller/dues, route names panel.seller_dues.*; needs module M15 on.

use App\Modules\Commission\Controllers\SellerDuesController;
use Illuminate\Support\Facades\Route;

Route::prefix('seller/dues')->name('seller_dues.')->middleware('module:M15')->controller(SellerDuesController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:commerce.seller.dues.view');
    Route::get('/invoices/{commissionInvoice}', 'print')->whereUuid('commissionInvoice')->name('invoice')->middleware('permission:commerce.seller.dues.view');
    Route::post('/', 'pay')->name('pay')->middleware('permission:commerce.seller.dues.pay');
    Route::post('/payments/{sellerPayment}/expense', 'expense')->whereUuid('sellerPayment')->name('expense')->middleware(['permission:commerce.seller.dues.view', 'permission:core.ledger.expense.create']);
});
