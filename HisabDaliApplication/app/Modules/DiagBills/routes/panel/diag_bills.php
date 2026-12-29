<?php

// M77.02 Bills of a diagnostic centre: the day, a new bill, one bill with its money, what is owed, paper, settings. Written by hand (batch 45):
// vouchers and states, no list-and-form page. Names panel.diag_bills.*. Only while M77 is on.

use App\Modules\DiagBills\Controllers\DiagBillController;
use App\Modules\DiagBills\Controllers\DiagBillStepController;
use App\Modules\EduStudents\Middleware\SealsNames; // a name typed on the form of a bill never stands readable in the session
use Illuminate\Support\Facades\Route;

Route::prefix('diag_bills')->name('diag_bills.')->middleware(['module:M77', 'permission:health.diagnostic.bill.view', SealsNames::class])->group(function () {
    Route::get('/', [DiagBillController::class, 'index'])->name('index');
    Route::get('/owed', [DiagBillController::class, 'owed'])->name('owed');
    Route::get('/{bill}', [DiagBillController::class, 'show'])->name('show')->whereUuid('bill');
    Route::get('/{bill}/print', [DiagBillController::class, 'paper'])->name('print')->whereUuid('bill');

    Route::middleware('permission:health.diagnostic.bill.record')->group(function () {
        Route::get('/create', [DiagBillController::class, 'create'])->name('create');
        Route::post('/', [DiagBillController::class, 'store'])->name('store');
        Route::post('/{bill}/take', [DiagBillStepController::class, 'take'])->name('take')->whereUuid('bill');
        Route::post('/{bill}/less', [DiagBillStepController::class, 'less'])->name('less')->whereUuid('bill');
    });

    Route::middleware('permission:health.diagnostic.bill.manage')->group(function () {
        Route::post('/{bill}/lines/{line}/drop', [DiagBillStepController::class, 'drop'])->name('drop')->whereUuid(['bill', 'line']);
        Route::post('/{bill}/cancel', [DiagBillStepController::class, 'cancel'])->name('cancel')->whereUuid('bill');
        Route::post('/{bill}/back', [DiagBillStepController::class, 'back'])->name('back')->whereUuid('bill');
        Route::post('/{bill}/money/{money}/undo', [DiagBillStepController::class, 'undo'])->name('undo')->whereUuid(['bill', 'money']);
        Route::get('/settings', [DiagBillController::class, 'settings'])->name('settings');
        Route::put('/settings', [DiagBillController::class, 'keep'])->name('settings.keep');
    });
});
