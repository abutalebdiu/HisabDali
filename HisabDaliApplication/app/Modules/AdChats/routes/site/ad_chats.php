<?php

// M80.05, M80.06 Getting in touch about a personal ad. Added by hand (batch 20). Loaded by routes/site.php (Modules::routeFiles('site')).
// The buttons of an ad's page are /ads/{ad}/... and need a login with a proved mobile (GET /ads/{ad}/contact comes back to the ad after
// both); keeping an ad needs only a login. The talks stand at /account/messages, route names account.ad_chats.*: whose talk it is says
// AdChat::ofPerson(). No ad and no talk is bound to a route.

use App\Modules\AdChats\Controllers\AdCallController;
use App\Modules\AdChats\Controllers\AdChatController;
use App\Modules\AdChats\Controllers\AdContactController;
use App\Modules\AdChats\Controllers\SavedAdController;
use App\Modules\AdChats\Support\AdChatRules;
use Illuminate\Support\Facades\Route;

$press = 'throttle:'.(int) AdChatRules::get('press_per_minute').',1,ad_contact';
$send = 'throttle:'.(int) AdChatRules::get('send_per_minute').',1,ad_chats';

Route::prefix('ads/{ad}')->name('ads.')->controller(AdContactController::class)->whereUuid('ad')->middleware('auth')->group(function () use ($press) {
    Route::post('/keep', 'save')->name('keep')->middleware($press);
    Route::middleware('mobile.proved')->group(function () use ($press) {
        Route::get('/contact', 'go')->name('contact');
        Route::post('/number', 'number')->name('number')->middleware($press);
        Route::post('/whatsapp', 'whatsapp')->name('whatsapp')->middleware($press);
        Route::post('/offer', 'offer')->name('offer')->middleware($press);
        Route::post('/call', 'call')->name('call')->middleware($press);
        Route::delete('/call', 'callBack')->name('call.back')->middleware($press);
    });
});

Route::prefix('account')->name('account.')->middleware('auth')->whereUuid(['ad', 'chat', 'photo', 'call', 'block'])->group(function () use ($send) {
    Route::get('/saved_ads', [SavedAdController::class, 'index'])->name('saved_ads');

    Route::prefix('messages/calls')->name('ad_calls.')->controller(AdCallController::class)->group(function () use ($send) {
        Route::get('/', 'index')->name('index');
        Route::post('/{call}/done', 'done')->name('done')->middleware($send);
        Route::post('/{call}/block', 'block')->name('block')->middleware($send);
    });

    Route::prefix('messages')->name('ad_chats.')->controller(AdChatController::class)->group(function () use ($send) {
        Route::get('/', 'index')->name('index');
        Route::post('/blocks/{block}', 'unblock')->name('unblock')->middleware($send);
        Route::get('/new/{ad}', 'create')->name('create')->middleware('mobile.proved');
        Route::post('/new/{ad}', 'store')->name('store')->middleware(['mobile.proved', $send]);
        Route::get('/{chat}', 'show')->name('show');
        Route::post('/{chat}', 'write')->name('write')->middleware(['mobile.proved', $send]);
        Route::get('/{chat}/fresh', 'fresh')->name('fresh')->middleware('throttle:'.(int) AdChatRules::get('poll_per_minute').',1,ad_chats_look');
        Route::post('/{chat}/offer', 'answer')->name('answer')->middleware($send);
        Route::post('/{chat}/offer/agree', 'agree')->name('agree')->middleware($send);
        Route::post('/{chat}/offer/back', 'takeBack')->name('take_back')->middleware($send);
        Route::post('/{chat}/block', 'block')->name('block')->middleware($send);
        Route::post('/{chat}/report', 'report')->name('report')->middleware($send);
        Route::get('/{chat}/photos/{photo}', 'photo')->name('photo');
    });
});
