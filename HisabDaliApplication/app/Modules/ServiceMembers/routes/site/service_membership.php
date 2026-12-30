<?php

// M81.16 The own membership of services. Added by hand (batch 48). Loaded by routes/site.php (Modules::routeFiles('site')): URL
// /account/service_membership. The payment company sends the browser back to shop.pay.back.

use App\Modules\OnlinePayments\Support\OnlinePaymentSettings;
use App\Modules\ServiceMembers\Controllers\MembershipController;
use Illuminate\Support\Facades\Route;

Route::controller(MembershipController::class)->prefix('account/service_membership')->name('account.service_membership')->middleware('auth')->whereUuid('membership')->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store')->name('.store')->middleware('throttle:10,1,service-membership');
    Route::get('/{membership}', 'show')->name('.show');
    Route::get('/{membership}/receipt', 'receipt')->name('.receipt');
    Route::post('/{membership}/pay', 'pay')->name('.pay')->middleware('throttle:10,1,service-membership');
    Route::post('/{membership}/cancel', 'cancel')->name('.cancel')->middleware('throttle:10,1,service-membership');
    Route::post('/{membership}/online', 'online')->name('.online')->middleware('throttle:'.(int) OnlinePaymentSettings::get('tries_per_minute').',1,service-membership-online');
});
