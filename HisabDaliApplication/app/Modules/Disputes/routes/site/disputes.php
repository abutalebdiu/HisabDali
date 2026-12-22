<?php

// M20.02 Disputes, for the buyer. Added by hand (batch 16). Loaded by routes/site.php (Modules::routeFiles('site')). A visitor
// without an account may start one about their own order; OrderAccess and DisputeAccess decide whose it is.

use App\Modules\Disputes\Controllers\BuyerDisputeController;
use App\Modules\Disputes\Support\DisputeSettings;
use Illuminate\Support\Facades\Route;

$send = 'throttle:'.(int) DisputeSettings::get('send_per_minute').',1,disputes';

Route::controller(BuyerDisputeController::class)->group(function () use ($send) {
    Route::prefix('shop/orders/{number}/{part}/dispute')->name('shop.order.dispute')->where(['number' => 'HD-[0-9]{6}-[0-9]{4,8}', 'part' => 'SO-[0-9]{2}-[0-9]{6,10}'])->group(function () use ($send) {
        Route::get('/', 'create');
        Route::post('/', 'store')->name('.store')->middleware($send);
    });

    Route::prefix('disputes/{dispute}')->name('disputes.')->where(['dispute' => 'DS-[0-9]{2}-[0-9]{6,10}'])->group(function () use ($send) {
        Route::get('/', 'show')->name('show');
        Route::get('/photos/{photo}', 'photo')->name('photo')->whereUuid('photo');

        Route::middleware($send)->group(function () {
            Route::post('/', 'write')->name('write');
            Route::post('/withdraw', 'withdraw')->name('withdraw');
            Route::post('/agree', 'agree')->name('agree');
            Route::post('/appeal', 'appeal')->name('appeal');
            Route::post('/got', 'got')->name('got');
            Route::post('/not_come', 'notCome')->name('not_come');
        });
    });
});
