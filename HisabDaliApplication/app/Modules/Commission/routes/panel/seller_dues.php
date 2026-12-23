<?php

// M18.05, M18.09, M18.12 What the seller owes HisabDali. Added by hand (batch 14). Loaded by routes/panel.php inside its group:
// URL /panel/seller/dues, route names panel.seller_dues.*; needs M15 on, or M81 (batch 23: a provider of services owes in the same ledger). DuesDoor asks
// for the module and the permission of either.

use App\Modules\Commission\Controllers\SellerDuesController;
use App\Modules\Commission\Middleware\DuesDoor;
use Illuminate\Support\Facades\Route;

Route::prefix('seller/dues')->name('seller_dues.')->controller(SellerDuesController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware(DuesDoor::class.':view');
    Route::get('/invoices/{commissionInvoice}', 'print')->whereUuid('commissionInvoice')->name('invoice')->middleware(DuesDoor::class.':view');
    Route::post('/', 'pay')->name('pay')->middleware(DuesDoor::class.':pay');
    Route::post('/payments/{sellerPayment}/expense', 'expense')->whereUuid('sellerPayment')->name('expense')->middleware([DuesDoor::class.':view', 'permission:core.ledger.expense.create']);
});
