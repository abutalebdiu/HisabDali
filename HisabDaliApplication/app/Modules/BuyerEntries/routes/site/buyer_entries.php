<?php

// M17.06 A part of an online order in the buyer's own books. Added by hand (batch 13). Loaded by routes/site.php; signed in,
// own orders only (OrderAccess). The form and the button are in buyer_entries::partials.part on the order page.

use App\Modules\BuyerEntries\Controllers\BuyerEntryController;
use Illuminate\Support\Facades\Route;

Route::controller(BuyerEntryController::class)->prefix('account/orders/{number}/{part}/books')->name('account.order_books.')
    ->middleware(['auth', 'throttle:20,1'])->where(['number' => '[A-Za-z0-9-]{4,30}', 'part' => '[A-Za-z0-9-]{4,30}'])->group(function () {
        Route::post('/', 'store')->name('store');
        Route::post('/retry', 'retry')->name('retry');
    });
