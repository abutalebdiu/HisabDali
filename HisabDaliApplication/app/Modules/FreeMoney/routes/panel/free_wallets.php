<?php

// M47.03 Marketplaces and wallets of a freelancer: balances, money taken out, fees and rates (/panel/free_wallets). Added by hand (batch 29).
// Loaded by routes/panel.php inside its group. Only while M47 is on for the business.

use App\Modules\FreeMoney\Controllers\FreeRateController;
use App\Modules\FreeMoney\Controllers\FreeWalletController;
use App\Modules\FreeMoney\Controllers\FreeWithdrawalController;
use Illuminate\Support\Facades\Route;

Route::prefix('free_wallets')->name('free_wallets.')->middleware(['module:M47', 'permission:service.freelance.wallet.view'])->group(function () {
    Route::get('/', [FreeWalletController::class, 'index'])->name('index');
    Route::get('/fees', [FreeWalletController::class, 'fees'])->name('fees');
    Route::get('/rates', [FreeRateController::class, 'index'])->name('rates');
    Route::get('/withdrawals', [FreeWithdrawalController::class, 'index'])->name('withdrawals');
    Route::get('/withdrawals/{withdrawal}', [FreeWithdrawalController::class, 'show'])->name('withdrawals.show')->whereUuid('withdrawal');
    Route::get('/{wallet}', [FreeWalletController::class, 'show'])->name('show')->whereUuid('wallet');

    Route::middleware('permission:service.freelance.money.manage')->group(function () {
        Route::controller(FreeWalletController::class)->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{wallet}/edit', 'edit')->name('edit')->whereUuid('wallet');
            Route::put('/{wallet}', 'update')->name('update')->whereUuid('wallet');
            Route::post('/{wallet}/state', 'state')->name('state')->whereUuid('wallet');
            // A fee, something bought, a count, or what stood there at the start.
            Route::get('/{wallet}/write/{kind}', 'write')->name('write')->whereUuid('wallet')->whereIn('kind', ['fee', 'bought', 'correction', 'opening']);
            Route::post('/{wallet}/write/{kind}', 'book')->name('book')->whereUuid('wallet')->whereIn('kind', ['fee', 'bought', 'correction', 'opening']);
            Route::post('/moves/{move}/reverse', 'reverse')->name('moves.reverse')->whereUuid('move');
        });
        Route::controller(FreeWithdrawalController::class)->group(function () {
            Route::get('/{wallet}/withdraw', 'create')->name('withdraw')->whereUuid('wallet');
            Route::post('/{wallet}/withdraw', 'store')->name('withdraw.store')->whereUuid('wallet');
            Route::post('/withdrawals/{withdrawal}/arrive', 'arrive')->name('withdrawals.arrive')->whereUuid('withdrawal');
            Route::put('/withdrawals/{withdrawal}/papers', 'papers')->name('withdrawals.papers')->whereUuid('withdrawal');
            Route::post('/withdrawals/{withdrawal}/cancel', 'cancel')->name('withdrawals.cancel')->whereUuid('withdrawal');
        });
        Route::post('/rates', [FreeRateController::class, 'store'])->name('rates.store');
        Route::delete('/rates/{rate}', [FreeRateController::class, 'destroy'])->name('rates.destroy')->whereUuid('rate');
    });
});
