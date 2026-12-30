<?php

// M81.16 Yearly contracts, for the buyer: the page of a package and the request, and one's own contracts. Added by hand (batch 48). Loaded by routes/site.php.

use App\Modules\ServicePlans\Controllers\BuyerContractController;
use Illuminate\Support\Facades\Route;

Route::controller(BuyerContractController::class)->group(function () {
    Route::get('/services/plans/{plan}', 'plan')->name('services.plan')->whereUuid('plan');
    Route::post('/services/plans/{plan}', 'ask')->name('services.plan.ask')->whereUuid('plan')->middleware(['auth', 'mobile.proved', 'throttle:10,1,services']);

    Route::middleware('auth')->prefix('account/service_contracts')->name('account.service_contracts.')->where(['number' => 'SC-[0-9]{6}-[0-9]{4,6}'])->whereUuid('payment')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{number}', 'show')->name('show');
        Route::get('/{number}/print', 'print')->name('print');
        Route::get('/{number}/payments/{payment}', 'receipt')->name('receipt');
        Route::get('/{number}/visit', 'visit')->name('visit');
        Route::get('/{number}/renew', 'renewal')->name('renewal');

        Route::middleware(['mobile.proved', 'throttle:10,1,services'])->group(function () {
            Route::post('/{number}/take_back', 'takeBack')->name('take_back');
            Route::post('/{number}/visit', 'book')->name('book');
            Route::post('/{number}/end', 'end')->name('end');
            Route::post('/{number}/agree', 'agree')->name('agree');
            Route::post('/{number}/renew', 'renew')->name('renew');
        });
    });
});
