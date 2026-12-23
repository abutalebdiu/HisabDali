<?php

// M20.01 Complaints of buyers. Added by hand (batch 15). Loaded by routes/site.php (Modules::routeFiles('site')). A visitor
// without an account may complain about their own order; OrderAccess and ComplaintAccess decide whose it is.

use App\Modules\Complaints\Controllers\BuyerComplaintController;
use App\Modules\Complaints\Support\ComplaintSettings;
use Illuminate\Support\Facades\Route;

$send = 'throttle:'.(int) ComplaintSettings::get('send_per_minute').',1,complaints';

Route::controller(BuyerComplaintController::class)->group(function () use ($send) {
    Route::post('/shop/orders/{number}/{part}/complaint', 'storeForOrder')->name('shop.order.complaint')->middleware($send)
        ->where(['number' => 'HD-[0-9]{6}-[0-9]{4,8}', 'part' => 'SO-[0-9]{2}-[0-9]{6,10}']);

    // Batch 23 (M81.15): about a service that was booked; its own page stands in ServiceBookings.
    Route::post('/services/bookings/{number}/complaint', 'storeForService')->name('services.booking.complaint')->middleware(['auth', $send])->where(['number' => 'SB-[0-9]{6}-[0-9]{4,6}']);

    Route::middleware('auth')->group(function () use ($send) {
        Route::get('/account/complaints', 'index')->name('complaints.index');
        Route::post('/account/complaints', 'store')->name('complaints.store')->middleware($send);
    });

    Route::prefix('complaints/{complaint}')->name('complaints.')->where(['complaint' => 'CT-[0-9]{2}-[0-9]{6,10}'])->group(function () use ($send) {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'write')->name('write')->middleware($send);
        Route::post('/help', 'askHelp')->name('help')->middleware($send);
        Route::post('/solved', 'solve')->name('solve')->middleware($send);
        Route::post('/reopen', 'reopen')->name('reopen')->middleware($send);
        Route::get('/photos/{photo}', 'photo')->name('photo')->whereUuid('photo');
    });
});
