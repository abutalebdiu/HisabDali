<?php

// M81.09 The bill of a service booking, for the provider. Added by hand (batch 23). Loaded by routes/panel.php inside its group: URL
// /panel/service_bookings/{number}/bill, route names panel.service_bills.*; needs M81 on.

use App\Modules\ServiceBills\Controllers\ProviderBillController;
use Illuminate\Support\Facades\Route;

Route::prefix('service_bookings/{number}/bill')->name('service_bills.')->middleware('module:M81')->controller(ProviderBillController::class)->where(['number' => 'SB-[0-9]{6}-[0-9]{4,6}'])->group(function () {
    Route::get('/', 'show')->name('show')->middleware('permission:commerce.service.booking.view');
    Route::middleware('permission:commerce.service.bill.take')->group(function () {
        Route::post('/take', 'take')->name('take');
        Route::post('/payments/{payment}/undo', 'undo')->name('undo')->whereUuid('payment');
    });
    Route::post('/let_off', 'letOff')->name('let_off')->middleware('permission:commerce.service.bill.let_off');
});
