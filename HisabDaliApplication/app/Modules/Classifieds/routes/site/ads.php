<?php

// M80.02, M80.03 Posting an ad, its pictures and "my ads". Added by hand (batch 19). Loaded by routes/site.php (Modules::routeFiles('site')).
// GET and POST /ads/post, /ads/rules and GET /account/ads stand in routes/site.php, before /ads/{slug}. Writing needs a login with a proved
// mobile; whose ad it is says Ads::mine(). A picture is asked for without a login too: it is shown to others only while the ad is live.

use App\Modules\Classifieds\Controllers\MyAdController;
use App\Modules\Classifieds\Controllers\PostAdController;
use App\Modules\Classifieds\Support\AdSettings;
use Illuminate\Support\Facades\Route;

$send = 'throttle:'.(int) AdSettings::get('send_per_minute').',1,ads-write';

Route::prefix('ads/post/{ad}')->name('ads.')->controller(PostAdController::class)->whereUuid('ad')->middleware(['auth', 'mobile.proved'])->group(function () use ($send) {
    Route::get('/', 'edit')->name('edit');
    Route::post('/', 'save')->name('save')->middleware($send);
    Route::get('/look', 'look')->name('look');
    Route::post('/send', 'send')->name('send')->middleware($send);
});

Route::get('/ads/photos/{photo}/{size}', [PostAdController::class, 'photo'])->name('ads.photo')->whereUuid('photo')->whereIn('size', ['big', 'small']);

Route::prefix('account/ads/{ad}')->name('account.ads.')->controller(MyAdController::class)->whereUuid('ad')->middleware('auth')->group(function () use ($send) {
    Route::get('/', 'show')->name('show');
    Route::middleware($send)->group(function () {
        Route::post('/change', 'change')->name('change');
        Route::post('/close', 'close')->name('close');
        // Batch 20 (M80.09).
        Route::post('/sold', 'sold')->name('sold');
        Route::post('/renew', 'renew')->name('renew');
        Route::post('/again', 'again')->name('again')->middleware('mobile.proved');
        Route::post('/income', 'income')->name('income');
        Route::delete('/', 'destroy')->name('destroy');
    });
});
