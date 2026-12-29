<?php

// M68.03 Advance, dues, bill and calling off of events (/panel/event_money). Added by hand (batch 40). Loaded by routes/panel.php inside its group. Only while M68 is on for the business.

use App\Modules\EventMoney\Controllers\EventMoneyController;
use Illuminate\Support\Facades\Route;

Route::prefix('event_money')->name('event_money.')->middleware(['module:M68', 'permission:service.events.money.view'])->whereUuid('eventBooking')->group(function () {
    Route::get('/', [EventMoneyController::class, 'index'])->name('index');
    Route::get('/report', [EventMoneyController::class, 'report'])->name('report');
    Route::post('/{eventBooking}/pay', [EventMoneyController::class, 'pay'])->name('pay')->middleware('permission:service.events.money.take');

    Route::middleware('permission:service.events.money.manage')->group(function () {
        Route::get('/rules', [EventMoneyController::class, 'rules'])->name('rules');
        Route::put('/rules', [EventMoneyController::class, 'saveRules'])->name('rules.save');
        Route::get('/{eventBooking}/bill', [EventMoneyController::class, 'billForm'])->name('bill');
        Route::post('/{eventBooking}/bill', [EventMoneyController::class, 'bill'])->name('bill.save');
        Route::post('/{eventBooking}/unbill', [EventMoneyController::class, 'unbill'])->name('unbill');
        Route::get('/{eventBooking}/cancel', [EventMoneyController::class, 'cancelForm'])->name('cancel');
        Route::post('/{eventBooking}/cancel', [EventMoneyController::class, 'cancel'])->name('cancel.save');
        Route::post('/{eventBooking}/settle', [EventMoneyController::class, 'settle'])->name('settle');
    });
});
