<?php

// M81.09 The buyer's bill of a service on paper. Added by hand (batch 23). Loaded by routes/site.php: URL /services/bookings/{number}/bill.

use App\Modules\ServiceBills\Controllers\BuyerBillController;
use Illuminate\Support\Facades\Route;

Route::get('services/bookings/{number}/bill', [BuyerBillController::class, 'show'])->name('services.booking.bill')->where('number', 'SB-[0-9]{6}-[0-9]{4,6}')->middleware('auth');
