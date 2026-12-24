<?php

// M49.03 Loans of an association to its members (/panel/coop_loans). Added by hand (batch 30). Loaded by routes/panel.php inside its group.
// Only while M49 is on. Whether anything may be lent at all is asked by the services (LoanGate), whatever stands here.

use App\Modules\CoopLoans\Controllers\CoopLoanController;
use App\Modules\CoopLoans\Controllers\CoopLoanMoneyController;
use Illuminate\Support\Facades\Route;

Route::prefix('coop_loans')->name('coop_loans.')->middleware(['module:M49', 'permission:community.association.loan.view'])->group(function () {
    Route::get('/', [CoopLoanController::class, 'index'])->name('index');
    Route::get('/report', [CoopLoanMoneyController::class, 'report'])->name('report');
    Route::get('/{loan}', [CoopLoanController::class, 'show'])->whereUuid('loan')->name('show');
    Route::get('/{loan}/print', [CoopLoanController::class, 'print'])->whereUuid('loan')->name('print');

    Route::middleware('permission:community.association.loan.record')->group(function () {
        Route::get('/create', [CoopLoanController::class, 'create'])->name('create');
        Route::post('/', [CoopLoanController::class, 'store'])->name('store');
        Route::get('/{loan}/edit', [CoopLoanController::class, 'edit'])->whereUuid('loan')->name('edit');
        Route::put('/{loan}', [CoopLoanController::class, 'update'])->whereUuid('loan')->name('update');
        Route::post('/{loan}/withdraw', [CoopLoanController::class, 'withdraw'])->whereUuid('loan')->name('withdraw');
        Route::get('/sheet', [CoopLoanMoneyController::class, 'sheet'])->name('sheet');
        Route::post('/sheet', [CoopLoanMoneyController::class, 'saveSheet'])->name('sheet.save');
        Route::post('/{loan}/take', [CoopLoanMoneyController::class, 'take'])->whereUuid('loan')->name('take');
    });

    Route::middleware('permission:community.association.loan.approve')->group(function () {
        Route::post('/{loan}/approve', [CoopLoanController::class, 'approve'])->whereUuid('loan')->name('approve');
        Route::post('/{loan}/refuse', [CoopLoanController::class, 'refuse'])->whereUuid('loan')->name('refuse');
    });

    Route::middleware('permission:community.association.loan.manage')->group(function () {
        Route::get('/settings', [CoopLoanController::class, 'settings'])->name('settings');
        Route::put('/settings', [CoopLoanController::class, 'saveSettings'])->name('settings.save');
        Route::post('/{loan}/pay', [CoopLoanMoneyController::class, 'pay'])->whereUuid('loan')->name('pay');
        Route::post('/{loan}/close', [CoopLoanMoneyController::class, 'close'])->whereUuid('loan')->name('close');
        Route::post('/{loan}/let', [CoopLoanMoneyController::class, 'let'])->whereUuid('loan')->name('let');
        Route::post('/{loan}/undo', [CoopLoanMoneyController::class, 'undo'])->whereUuid('loan')->name('undo');
    });
});
