<?php

// M49.05 Sharing the profit of a year among the members of an association (/panel/coop_profit, names panel.coop_profit.*). Loaded by routes/panel.php inside its group. Only while M49 is on.
// {year} is the first day of the year of the books, 2026-07-01. Added by hand (batch 31).

use App\Modules\CoopProfit\Controllers\PayoutController;
use App\Modules\CoopProfit\Controllers\ProfitController;
use App\Modules\CoopProfit\Controllers\ProfitReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('coop_profit')->name('coop_profit.')->middleware('module:M49')->where(['year' => '\d{4}-\d{2}-\d{2}'])->whereUuid(['voucher'])->group(function () {
    Route::middleware('permission:community.association.profit.view')->group(function () {
        Route::get('/', [ProfitController::class, 'index'])->name('index');
        Route::get('/given', [PayoutController::class, 'given'])->name('given');
        Route::get('/given/{voucher}/receipt', [PayoutController::class, 'receipt'])->name('receipt');
        Route::get('/pay/print', [PayoutController::class, 'paper'])->name('pay.print');
        Route::get('/pay', [PayoutController::class, 'index'])->name('pay');
        Route::get('/report', [ProfitReportController::class, 'report'])->name('report');
        Route::get('/{year}', [ProfitController::class, 'show'])->name('show');
        Route::get('/{year}/parts', [ProfitController::class, 'parts'])->name('parts');
        Route::get('/{year}/print', [ProfitController::class, 'paper'])->name('print');
        Route::get('/{year}/excel', [ProfitController::class, 'excel'])->name('excel');
    });

    Route::middleware('permission:community.association.profit.manage')->group(function () {
        Route::post('/pay', [PayoutController::class, 'store'])->name('pay.store');
        Route::post('/fund', [PayoutController::class, 'fund'])->name('fund');
        Route::post('/given/{voucher}/undo', [PayoutController::class, 'undo'])->name('given.undo');
        Route::get('/{year}/keep', [ProfitController::class, 'keep'])->name('keep');
        Route::post('/{year}/keep', [ProfitController::class, 'storeKeep'])->name('keep.store');
        Route::get('/{year}/way', [ProfitController::class, 'way'])->name('way');
        Route::post('/{year}/way', [ProfitController::class, 'storeWay'])->name('way.store');
        Route::post('/{year}/parts', [ProfitController::class, 'change'])->name('change');
        Route::get('/{year}/book', [ProfitController::class, 'agree'])->name('agree');
        Route::post('/{year}/book', [ProfitController::class, 'book'])->name('book');
        Route::post('/{year}/undo', [ProfitController::class, 'undo'])->name('undo');
    });
});
