<?php

// M80.18 Safe deals of a person, as buyer and as seller. Added by hand (batch 48). Loaded by routes/site.php (Modules::routeFiles('site')).
// While they are shut every page here is 404, but for whoever has a deal: that is finished. No deal is bound to a route: whose it is says
// SafeDeals::mine().

use App\Modules\SafeDeals\Controllers\SafeDealController;
use App\Modules\SafeDeals\Middleware\SafeDealDoor;
use App\Modules\SafeDeals\Support\SafeDealSettings;
use Illuminate\Support\Facades\Route;

Route::prefix('account/safe_deals')->name('account.safe_deals.')->middleware([SafeDealDoor::class, 'auth'])->controller(SafeDealController::class)->group(function () {
    $press = 'throttle:'.(int) SafeDealSettings::get('press_per_minute').',1,safe_deals';

    Route::get('/', 'index')->name('index');
    Route::get('/account', 'account')->name('account');
    Route::get('/new/{ad}', 'create')->whereUuid('ad')->middleware('mobile.proved')->name('create');
    Route::get('/{number}', 'show')->name('show');
    Route::get('/{number}/photos/{photo}', 'photo')->whereUuid('photo')->name('photo');

    Route::middleware([$press, 'mobile.proved'])->group(function () {
        Route::post('/account', 'saveAccount')->name('account.save');
        Route::post('/new/{ad}', 'store')->whereUuid('ad')->name('store');
        Route::post('/{number}/agree', 'agree')->name('agree');
        Route::post('/{number}/pay', 'pay')->name('pay');
        Route::post('/{number}/hand', 'hand')->name('hand');
        Route::post('/{number}/code', 'code')->name('code');
        Route::post('/{number}/send', 'send')->name('send');
        Route::post('/{number}/got', 'got')->name('got');
        Route::post('/{number}/good', 'good')->name('good');
        Route::post('/{number}/off', 'off')->name('off');
        Route::post('/{number}/trouble', 'trouble')->name('trouble');
        Route::post('/{number}/answer', 'answer')->name('answer');
        Route::post('/{number}/offer', 'offer')->name('offer');
        Route::post('/{number}/take', 'take')->name('take');
        Route::post('/{number}/appeal', 'appeal')->name('appeal');
        Route::post('/{number}/returned', 'returned')->name('returned');
    });
});
