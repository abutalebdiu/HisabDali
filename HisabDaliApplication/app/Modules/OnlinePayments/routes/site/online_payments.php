<?php

// M18.03 The buyer pays an order online. Added by hand (batch 15). Loaded by routes/site.php: URLs /shop/orders/{number}/pay and
// /shop/pay/…, route names shop.order.pay and shop.pay.*. back and notify are called by the payment company, or by a browser it
// sends back: no session, no cookie, no CSRF field (see PayController).

use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\SetLocale;
use App\Modules\OnlinePayments\Controllers\PayController;
use App\Modules\OnlinePayments\Support\OnlinePaymentSettings;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::prefix('shop')->name('shop.')->controller(PayController::class)->group(function () {
    Route::post('/orders/{number}/pay', 'pay')->where('number', 'HD-[0-9]{6}-[0-9]{4,8}')->name('order.pay')->middleware('throttle:'.(int) OnlinePaymentSettings::get('tries_per_minute').',1');

    Route::prefix('pay')->name('pay.')->group(function () {
        Route::get('/{payment}/test', 'test')->whereUuid('payment')->name('test');
        Route::post('/{payment}/test', 'testSay')->whereUuid('payment')->name('test.say')->middleware('throttle:30,1,pay-test');

        Route::withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, SetLocale::class, RequirePasswordChange::class])
            ->middleware('throttle:60,1')->group(function () {
                Route::match(['get', 'post'], '/{payment}/back', 'back')->whereUuid('payment')->name('back');
                Route::post('/{gateway}/notify', 'notify')->whereIn('gateway', ['bkash', 'nagad', 'card', 'test'])->name('notify');
            });
    });
});
