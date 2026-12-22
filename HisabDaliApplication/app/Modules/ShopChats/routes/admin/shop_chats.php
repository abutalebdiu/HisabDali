<?php

// M20.04 Reported talks of buyers and shops, and the rules of the chat. Added by hand (batch 17). Loaded by routes/admin.php inside
// its group: URL /admin/shop_chats, route names admin.shop_chats.*; the rules need admin.settings.update.

use App\Modules\ShopChats\Controllers\AdminChatController;
use Illuminate\Support\Facades\Route;

Route::prefix('shop_chats')->name('shop_chats.')->controller(AdminChatController::class)->whereUuid(['chat', 'report', 'photo'])->group(function () {
    Route::middleware('permission:admin.shop_chat.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/settings', 'settings')->name('settings');
        Route::get('/{chat}', 'show')->name('show');
        Route::get('/{chat}/photos/{photo}', 'photo')->name('photo');
    });
    Route::put('/settings', 'saveSettings')->name('settings.save')->middleware('permission:admin.settings.update');
    Route::middleware('permission:admin.shop_chat.decide')->group(function () {
        Route::post('/{chat}/reports/{report}', 'close')->name('close');
        Route::post('/{chat}/let_again', 'letAgain')->name('let_again');
    });
});
