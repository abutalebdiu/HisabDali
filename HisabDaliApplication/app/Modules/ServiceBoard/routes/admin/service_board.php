<?php

// M81.15 The board of bookings of services. Added by hand (batch 23). Loaded by routes/admin.php inside its group: URL /admin/service_board,
// route names admin.service_board.*.

use App\Modules\ServiceBoard\Controllers\ServiceBoardController;
use Illuminate\Support\Facades\Route;

Route::prefix('service_board')->name('service_board.')->controller(ServiceBoardController::class)->where(['number' => 'SB-[0-9]{6}-[0-9]{4,6}'])->group(function () {
    Route::middleware('permission:admin.service_booking.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{number}', 'show')->name('show');
    });
    Route::middleware('permission:admin.service_booking.act')->group(function () {
        Route::post('/{number}/look', 'look')->name('look');
        Route::post('/{number}/note', 'note')->name('note');
        Route::post('/{number}/cancel', 'cancel')->name('cancel');
        Route::post('/{number}/open', 'open')->name('open');
        Route::post('/{number}/prolong', 'prolong')->name('prolong');
    });
});
