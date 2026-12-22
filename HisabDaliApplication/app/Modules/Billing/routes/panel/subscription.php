<?php

// M32.10 The owner's trial and fee page; batch 10: plan (M32.01), invoices and payments (M32.03). Added by hand.
// Loaded by routes/panel.php: URL /panel/subscription, route names panel.subscription.*. A limited business may still use
// every page here (App\Http\Middleware\OpenBusiness), so it can pay and work again.
// Keys core.billing.subscription.view and .update are owner only.

use App\Modules\Billing\Controllers\OwnerInvoiceController;
use App\Modules\Billing\Controllers\SubscriptionController;
use Illuminate\Support\Facades\Route;

Route::prefix('subscription')->name('subscription.')->group(function () {
    Route::controller(SubscriptionController::class)->group(function () {
        Route::get('/', 'show')->name('show')->middleware('permission:core.billing.subscription.view');
        Route::put('/plan', 'plan')->name('plan')->middleware('permission:core.billing.subscription.update');
        // Batch 11 (M32.06): in place of a form while limited; any member may see it.
        Route::get('/limited', 'limited')->name('limited');
        Route::post('/invoice', 'invoice')->name('invoice')->middleware('permission:core.billing.subscription.update');
    });

    Route::prefix('invoices')->name('invoices.')->controller(OwnerInvoiceController::class)->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:core.billing.subscription.view');
        Route::get('/{platformInvoice}', 'show')->whereUuid('platformInvoice')->name('show')->middleware('permission:core.billing.subscription.view');
        Route::get('/{platformInvoice}/print', 'print')->whereUuid('platformInvoice')->name('print')->middleware('permission:core.billing.subscription.view');
        Route::post('/{platformInvoice}/pay', 'pay')->whereUuid('platformInvoice')->name('pay')->middleware('permission:core.billing.subscription.update');
        Route::post('/{platformInvoice}/expense', 'expense')->whereUuid('platformInvoice')->name('expense')->middleware('permission:core.ledger.expense.create');
    });
});
