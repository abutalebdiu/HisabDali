<?php

// M81.09 A buyer pays the bill of a service online. Added by hand (batch 23). Loaded by routes/site.php: URL /services/bookings/{number}/pay,
// route name services.booking.pay. The way back from the payment company is the shop's (shop.pay.back).

use App\Modules\OnlinePayments\Support\OnlinePaymentSettings;
use App\Modules\ServiceBills\Controllers\BillOnlineController;
use Illuminate\Support\Facades\Route;

Route::post('services/bookings/{number}/pay', [BillOnlineController::class, 'pay'])->name('services.booking.pay')->where('number', 'SB-[0-9]{6}-[0-9]{4,6}')
    ->middleware(['auth', 'throttle:'.(int) OnlinePaymentSettings::get('tries_per_minute').',1']);
