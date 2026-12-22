<?php

// M15.14 Vehicles and big machines for buyers: the seller's number, a time to come and see it. Added by hand (batch 17). Loaded by
// routes/site.php (Modules::routeFiles('site')). The page itself is shop.show. A visitor without an account opens their own visit
// with the key in their link.

use App\Modules\BigListings\Controllers\BuyerBigController;
use App\Modules\BigListings\Support\BigSettings;
use Illuminate\Support\Facades\Route;

$send = 'throttle:'.(int) BigSettings::get('send_per_minute').',1,big-listings';

Route::prefix('shop')->name('shop.')->controller(BuyerBigController::class)->group(function () use ($send) {
    Route::get('/products/{slug}/login', 'login')->where('slug', '[a-z0-9-]+')->name('big.login');
    Route::post('/products/{slug}/call', 'call')->where('slug', '[a-z0-9-]+')->name('big.call')->middleware($send);
    Route::post('/products/{slug}/viewing', 'ask')->where('slug', '[a-z0-9-]+')->name('big.viewing')->middleware($send);
    Route::get('/viewings', 'index')->name('viewings.index')->middleware('auth');
    Route::get('/viewings/{viewing}/{key?}', 'show')->whereUuid('viewing')->where('key', '[A-Za-z0-9]{40}')->name('viewings.show');
    Route::post('/viewings/{viewing}', 'step')->whereUuid('viewing')->name('viewings.step')->middleware($send);
});
