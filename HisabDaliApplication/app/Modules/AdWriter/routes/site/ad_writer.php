<?php

// M80.17 Help with writing ads and answers. Added by hand (batch 48). Loaded by routes/site.php (Modules::routeFiles('site')).
// "ছবি দেখে লিখে দাও" itself is a button of the form of an ad (ads.save, do=ai_write). Whose ad and whose talk it is says the controller.

use App\Modules\AdWriter\Controllers\AdWriterController;
use App\Modules\AdWriter\Support\AdWriterSettings;
use Illuminate\Support\Facades\Route;

Route::controller(AdWriterController::class)->middleware(['auth', 'throttle:'.(int) AdWriterSettings::get('per_minute').',1,ad_writer'])->whereUuid(['ad', 'chat'])->group(function () {
    Route::post('/ads/post/photos', 'start')->name('ads.photo_start')->middleware('mobile.proved');
    Route::post('/account/ads/{ad}/auto', 'auto')->name('account.ads.auto');
    Route::post('/account/messages/{chat}/draft', 'reply')->name('account.ad_chats.draft')->middleware('mobile.proved');
});
