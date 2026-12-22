<?php

// M20.04 Messages of buyers to the shop. Added by hand (batch 17). Loaded by routes/panel.php inside its group: URL
// /panel/shop_chats, route names panel.shop_chats.*; needs M15 on. Reading and answering are two rights.

use App\Modules\ShopChats\Controllers\SellerChatController;
use App\Modules\ShopChats\Support\ChatSettings;
use Illuminate\Support\Facades\Route;

$send = ['permission:commerce.seller.chat.reply', 'throttle:'.(int) ChatSettings::get('send_per_minute').',1,shop_chats'];

Route::prefix('shop_chats')->name('shop_chats.')->middleware(['module:M15', 'permission:commerce.seller.chat.view'])->controller(SellerChatController::class)
    ->whereUuid(['chat', 'photo', 'sellerOrder'])->group(function () use ($send) {
        Route::get('/', 'index')->name('index');
        Route::get('/order/{sellerOrder}', 'create')->name('create')->middleware('permission:commerce.seller.order.view');
        Route::post('/order/{sellerOrder}', 'store')->name('store')->middleware(['permission:commerce.seller.order.view', ...$send]);
        Route::get('/{chat}', 'show')->name('show');
        Route::post('/{chat}', 'write')->name('write')->middleware($send);
        Route::get('/{chat}/fresh', 'fresh')->name('fresh')->middleware('throttle:'.(int) ChatSettings::get('poll_per_minute').',1,shop_chats_look');
        Route::post('/{chat}/block', 'block')->name('block')->middleware($send);
        Route::post('/{chat}/report', 'report')->name('report')->middleware($send);
        Route::get('/{chat}/photos/{photo}', 'photo')->name('photo');
    });
