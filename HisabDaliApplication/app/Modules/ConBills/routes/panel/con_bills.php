<?php

// M45.05 Running bills, money of clients, retention, securities and deductions of a contractor (/panel/con_bills). Added by hand (batch 28).
// Loaded by routes/panel.php inside its group. Only while M45 is on for the business.

use App\Modules\ConBills\Controllers\ConBillController;
use App\Modules\ConBills\Controllers\ConBillReportController;
use App\Modules\ConBills\Controllers\ConMoneyController;
use App\Modules\ConBills\Controllers\ConSecurityController;
use Illuminate\Support\Facades\Route;

Route::prefix('con_bills')->name('con_bills.')->middleware(['module:M45', 'permission:service.contractor.bill.view'])->group(function () {
    Route::get('/', [ConBillController::class, 'index'])->name('index');
    Route::get('/project/{project}', [ConBillController::class, 'project'])->name('project')->whereUuid('project');
    Route::get('/report', [ConBillReportController::class, 'bills'])->name('report');
    Route::get('/dues', [ConBillReportController::class, 'dues'])->name('dues');
    Route::get('/deductions', [ConBillReportController::class, 'deductions'])->name('deductions');
    Route::get('/securities', [ConSecurityController::class, 'index'])->name('securities');
    Route::get('/securities/{security}', [ConSecurityController::class, 'show'])->name('securities.show')->whereUuid('security');
    Route::get('/money/{entry}', [ConMoneyController::class, 'show'])->name('money.show')->whereUuid('entry');
    Route::get('/money/{entry}/print', [ConMoneyController::class, 'print'])->name('money.print')->whereUuid('entry');
    Route::get('/{bill}', [ConBillController::class, 'show'])->name('show')->whereUuid('bill');
    Route::get('/{bill}/print', [ConBillController::class, 'print'])->name('print')->whereUuid('bill');

    Route::middleware('permission:service.contractor.bill.create')->controller(ConBillController::class)->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        // More rows for pieces of work; nothing is saved.
        Route::match(['post', 'put'], '/more', 'more')->name('more');
        Route::get('/{bill}/edit', 'edit')->name('edit')->whereUuid('bill');
        Route::put('/{bill}', 'update')->name('update')->whereUuid('bill');
        Route::post('/{bill}/send', 'send')->name('send')->whereUuid('bill');
        Route::post('/{bill}/certify', 'certify')->name('certify')->whereUuid('bill');
        Route::post('/{bill}/cancel', 'cancel')->name('cancel')->whereUuid('bill');
    });

    Route::middleware('permission:service.contractor.money.receive')->controller(ConMoneyController::class)->group(function () {
        Route::get('/money/create', 'create')->name('money.create');
        Route::post('/money', 'store')->name('money.store');
        Route::post('/deductions/{deduction}/paper', 'paper')->name('deductions.paper')->whereUuid('deduction');
    });

    Route::middleware('permission:service.contractor.money.manage')->group(function () {
        Route::post('/{bill}/reverse', [ConBillController::class, 'reverse'])->name('reverse')->whereUuid('bill');
        Route::post('/money/{entry}/reverse', [ConMoneyController::class, 'reverse'])->name('money.reverse')->whereUuid('entry');
        Route::post('/project/{project}/lose', [ConMoneyController::class, 'lose'])->name('lose')->whereUuid('project');
        Route::post('/project/{project}/give_back', [ConMoneyController::class, 'giveBack'])->name('give_back')->whereUuid('project');
        Route::get('/securities/create', [ConSecurityController::class, 'create'])->name('securities.create');
        Route::post('/securities', [ConSecurityController::class, 'store'])->name('securities.store');
        Route::put('/securities/{security}', [ConSecurityController::class, 'update'])->name('securities.update')->whereUuid('security');
        Route::post('/securities/{security}/close', [ConSecurityController::class, 'close'])->name('securities.close')->whereUuid('security');
        Route::post('/securities/{security}/reverse', [ConSecurityController::class, 'reverse'])->name('securities.reverse')->whereUuid('security');
        Route::get('/deductions/settle', [ConBillReportController::class, 'settleForm'])->name('deductions.settle_form');
        Route::post('/deductions/settle', [ConBillReportController::class, 'settle'])->name('deductions.settle');
        Route::put('/settings', [ConBillController::class, 'settings'])->name('settings.save');
    });
});
