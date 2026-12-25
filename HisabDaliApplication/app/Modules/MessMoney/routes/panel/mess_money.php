<?php

// M54.03 to M54.06 Costs, money, rate and the end of a month of a mess. Added by hand (batch 33). Loaded by routes/panel.php inside its group.
// Only while M54 is on. A member with a login has "mine" alone, which shows the own account and nobody else's.

use App\Modules\MessMoney\Controllers\MessCashController;
use App\Modules\MessMoney\Controllers\MessCostController;
use App\Modules\MessMoney\Controllers\MessMonthController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M54')->group(function () {
    Route::controller(MessCostController::class)->prefix('mess_costs')->name('mess_costs.')->middleware('permission:home.mess.cost.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/print', 'paper')->name('print');
        Route::get('/export', 'export')->name('export');
        Route::get('/{cost}/photo', 'photo')->name('photo')->whereUuid('cost');

        Route::middleware('permission:home.mess.cost.record')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{cost}/edit', 'edit')->name('edit')->whereUuid('cost');
            Route::put('/{cost}', 'update')->name('update')->whereUuid('cost');
            Route::post('/{cost}/undo', 'undo')->name('undo')->whereUuid('cost');
        });
    });

    Route::controller(MessCashController::class)->prefix('mess_money')->name('mess_money.')->group(function () {
        Route::get('/mine', 'mine')->name('mine')->middleware('permission:home.mess.own.view');

        Route::middleware('permission:home.mess.cost.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{entry}/receipt', 'receipt')->name('receipt')->whereUuid('entry');
        });
        Route::middleware('permission:home.mess.cost.record')->group(function () {
            Route::get('/give', 'give')->name('give');
            Route::post('/give', 'saveGive')->name('give.store');
            Route::get('/{entry}/edit', 'edit')->name('edit')->whereUuid('entry');
            Route::put('/{entry}', 'update')->name('update')->whereUuid('entry');
            Route::post('/{entry}/undo', 'undo')->name('undo')->whereUuid('entry');
        });
        Route::middleware('permission:home.mess.account.manage')->group(function () {
            Route::get('/back', 'back')->name('back');
            Route::post('/back', 'saveBack')->name('back.store');
        });
    });

    Route::controller(MessMonthController::class)->group(function () {
        Route::middleware('permission:home.mess.account.view')->group(function () {
            Route::get('mess_rate', 'rate')->name('mess_rate.index');
            Route::get('mess_months', 'index')->name('mess_months.index');
            Route::get('mess_months/{month}', 'show')->name('mess_months.show')->where('month', '\d{4}-\d{2}');
            Route::get('mess_months/{month}/print', 'paper')->name('mess_months.print')->where('month', '\d{4}-\d{2}');
            Route::get('mess_months/{month}/export', 'export')->name('mess_months.export')->where('month', '\d{4}-\d{2}');
            Route::get('mess_months/{month}/members/{member}', 'member')->name('mess_months.member')->where('month', '\d{4}-\d{2}')->whereUuid('member');
        });
        Route::middleware('permission:home.mess.account.manage')->group(function () {
            Route::post('mess_months/{month}/close', 'close')->name('mess_months.close')->where('month', '\d{4}-\d{2}');
            Route::post('mess_months/{month}/open', 'open')->name('mess_months.open')->where('month', '\d{4}-\d{2}');
            Route::get('mess_months/{month}/sms', 'sms')->name('mess_months.sms')->where('month', '\d{4}-\d{2}');
            Route::post('mess_months/{month}/sms', 'sendSms')->name('mess_months.sms.send')->where('month', '\d{4}-\d{2}')->middleware('throttle:10,1');
            Route::get('mess_ways', 'ways')->name('mess_ways.edit');
            Route::put('mess_ways', 'saveWays')->name('mess_ways.update');
        });
    });
});
