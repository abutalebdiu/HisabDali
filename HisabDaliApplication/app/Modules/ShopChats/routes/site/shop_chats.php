<?php

// M20.04 The buyer's messages to shops. Added by hand (batch 17). Loaded by routes/site.php (Modules::routeFiles('site')): URL
// /account/chats, route names account.chats.*. A buyer signs in first; the "send a message" buttons open /account/chats/new.

use App\Modules\ShopChats\Controllers\BuyerChatController;
use App\Modules\ShopChats\Support\ChatSettings;
use Illuminate\Support\Facades\Route;

$send = 'throttle:'.(int) ChatSettings::get('send_per_minute').',1,shop_chats';

Route::prefix('account/chats')->name('account.chats.')->middleware('auth')->controller(BuyerChatController::class)->whereUuid(['chat', 'photo'])->group(function () use ($send) {
    Route::get('/', 'index')->name('index');
    Route::get('/new', 'create')->name('create');
    Route::post('/', 'store')->name('store')->middleware($send);
    Route::get('/{chat}', 'show')->name('show');
    Route::post('/{chat}', 'write')->name('write')->middleware($send);
    Route::get('/{chat}/fresh', 'fresh')->name('fresh')->middleware('throttle:'.(int) ChatSettings::get('poll_per_minute').',1,shop_chats_look');
    Route::post('/{chat}/block', 'block')->name('block')->middleware($send);
    Route::post('/{chat}/report', 'report')->name('report')->middleware($send);
    Route::get('/{chat}/photos/{photo}', 'photo')->name('photo');
});
