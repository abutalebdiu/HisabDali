<?php

// M80.06 Reported talks about personal ads. Added by hand (batch 20). Loaded by routes/admin.php inside its group: URL /admin/ad_chats,
// route names admin.ad_chats.*. The rights are those of reported talks with shops: the same people settle both.

use App\Modules\AdChats\Controllers\AdminAdChatController;
use Illuminate\Support\Facades\Route;

Route::prefix('ad_chats')->name('ad_chats.')->controller(AdminAdChatController::class)->whereUuid(['chat', 'report', 'photo'])->group(function () {
    Route::middleware('permission:admin.shop_chat.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{chat}', 'show')->name('show');
        Route::get('/{chat}/photos/{photo}', 'photo')->name('photo');
    });
    Route::middleware('permission:admin.shop_chat.decide')->group(function () {
        Route::post('/{chat}/reports/{report}', 'close')->name('close');
        Route::post('/{chat}/let_again', 'letAgain')->name('let_again');
    });
});
