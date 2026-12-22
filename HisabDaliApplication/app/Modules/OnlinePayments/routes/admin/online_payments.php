<?php

// M18.03, M18.04 Money paid online, for the admin. Added by hand (batch 15). Loaded by routes/admin.php inside its group:
// URLs /admin/online_payments and /admin/payment_gateways, route names admin.online_payments.* and admin.payment_gateways.*.

use App\Modules\OnlinePayments\Controllers\GatewayController;
use App\Modules\OnlinePayments\Controllers\OnlinePaymentController;
use Illuminate\Support\Facades\Route;

Route::prefix('online_payments')->name('online_payments.')->controller(OnlinePaymentController::class)->group(function () {
    Route::middleware('permission:admin.online_payment.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/holds', 'holds')->name('holds');
        Route::get('/refunds', 'refunds')->name('refunds');
        Route::get('/{number}', 'show')->where('number', 'HP-[0-9]{6}-[0-9]{4,8}')->name('show');
    });
    Route::middleware('permission:admin.online_payment.settle')->group(function () {
        Route::post('/{number}/decide', 'decide')->where('number', 'HP-[0-9]{6}-[0-9]{4,8}')->name('decide');
        Route::post('/{number}/ask', 'ask')->where('number', 'HP-[0-9]{6}-[0-9]{4,8}')->name('ask');
        Route::post('/holds/{hold}/release', 'release')->whereUuid('hold')->name('release');
        Route::post('/refunds/{refund}/done', 'refunded')->whereUuid('refund')->name('refunded');
        // M18.06 Through the company's server.
        Route::post('/refunds/{refund}/send', 'refundSend')->whereUuid('refund')->name('refund_send');
        Route::post('/refunds/{refund}/ask', 'refundAsk')->whereUuid('refund')->name('refund_ask');
        Route::post('/refunds/{refund}/not_sent', 'refundNotSent')->whereUuid('refund')->name('refund_not_sent');
    });
});

Route::prefix('payment_gateways')->name('payment_gateways.')->controller(GatewayController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.online_payment.view');
    Route::get('/{gateway}', 'edit')->name('edit')->middleware('permission:admin.payment_gateway.update');
    Route::put('/{gateway}', 'update')->name('update')->middleware('permission:admin.payment_gateway.update');
});
