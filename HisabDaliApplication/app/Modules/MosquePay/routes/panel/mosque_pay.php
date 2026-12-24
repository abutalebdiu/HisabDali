<?php

// M48.03 Pay of the khatib, imam, muazzin and khadem (/panel/mosque_pay, names panel.mosque_pay.*). Loaded by routes/panel.php inside
// its group. Only while M48 is on; while M79 is on the services refuse everything but giving what is still owed. Added by hand (batch 30).

use App\Modules\MosquePay\Controllers\PayMoneyController;
use App\Modules\MosquePay\Controllers\PayReportController;
use App\Modules\MosquePay\Controllers\PaySheetController;
use App\Modules\MosquePay\Controllers\PayStaffController;
use Illuminate\Support\Facades\Route;

Route::prefix('mosque_pay')->name('mosque_pay.')->middleware('module:M48')->group(function () {
    Route::middleware('permission:community.mosque.pay.view')->group(function () {
        Route::get('/', [PayStaffController::class, 'index'])->name('index');
        Route::get('/people/{staff}', [PayStaffController::class, 'show'])->name('person')->whereUuid('staff');
        Route::get('/month', [PaySheetController::class, 'show'])->name('sheet');
        Route::get('/month/print', [PaySheetController::class, 'paper'])->name('sheet.print');
        Route::get('/payments', [PayMoneyController::class, 'index'])->name('payments');
        Route::get('/payments/{run}', [PayMoneyController::class, 'show'])->name('payment')->whereUuid('run');
        Route::get('/slips/{payment}', [PayMoneyController::class, 'slip'])->name('slip')->whereUuid('payment');
        Route::get('/report', [PayReportController::class, 'report'])->name('report');
    });

    // Whoever writes pay sees it: both keys.
    Route::middleware(['permission:community.mosque.pay.view', 'permission:community.mosque.pay.manage'])->group(function () {
        Route::post('/people', [PayStaffController::class, 'store'])->name('person.store');
        Route::put('/people/{staff}', [PayStaffController::class, 'update'])->name('person.update')->whereUuid('staff');
        Route::post('/people/{staff}/rate', [PayStaffController::class, 'rate'])->name('person.rate')->whereUuid('staff');
        Route::post('/people/{staff}/leave', [PayStaffController::class, 'leave'])->name('person.leave')->whereUuid('staff');
        Route::post('/people/{staff}/back', [PayStaffController::class, 'back'])->name('person.back')->whereUuid('staff');
        Route::post('/month', [PaySheetController::class, 'store'])->name('sheet.store');
        Route::post('/wages/{wage}/undo', [PaySheetController::class, 'undo'])->name('wage.undo')->whereUuid('wage');
        Route::get('/pay', [PayMoneyController::class, 'create'])->name('pay');
        Route::post('/pay', [PayMoneyController::class, 'store'])->name('pay.store');
        Route::post('/slips/{payment}/undo', [PayMoneyController::class, 'undo'])->name('slip.undo')->whereUuid('payment');
        Route::post('/payments/{run}/undo', [PayMoneyController::class, 'undoAll'])->name('payment.undo')->whereUuid('run');
    });
});
