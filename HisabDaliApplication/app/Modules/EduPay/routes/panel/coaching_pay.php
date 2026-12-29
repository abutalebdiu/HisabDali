<?php

// M74.04 Pay of the teachers of a coaching centre (/panel/coaching_pay, names panel.coaching_pay.*): rates, a month reckoned, money given.
// The pages of the rates come from "php artisan hisab:crud edu_pay_rates". Loaded by routes/panel.php inside its group, only while M74 is on.
// Whoever writes pay sees it: both keys. Added by hand (batch 44).

use App\Modules\EduPay\Controllers\EduPayController;
use App\Modules\EduPay\Controllers\EduPayGiveController;
use App\Modules\EduPay\Controllers\EduPayRateController;
use App\Modules\EduPay\Controllers\EduPayReportController;
use App\Modules\EduPay\Controllers\EduPaySlipController;
use Illuminate\Support\Facades\Route;

Route::prefix('coaching_pay')->name('coaching_pay.')->middleware(['module:M74', 'permission:education.coaching.pay.view'])->whereUuid(['teacher', 'slip', 'payment', 'rate'])->group(function () {
    Route::get('/', [EduPayController::class, 'index'])->name('index');
    Route::get('/teachers/{teacher}', [EduPayController::class, 'teacher'])->name('teacher');
    Route::get('/month', [EduPaySlipController::class, 'month'])->name('month');
    Route::get('/slips/{slip}', [EduPaySlipController::class, 'show'])->name('slip');
    Route::get('/payments', [EduPayGiveController::class, 'index'])->name('payments');
    Route::get('/payments/{payment}', [EduPayGiveController::class, 'show'])->name('payment');
    Route::get('/rates', [EduPayRateController::class, 'index'])->name('rates.index');
    Route::get('/report', [EduPayReportController::class, 'report'])->name('report');

    Route::middleware('permission:education.coaching.pay.manage')->group(function () {
        Route::post('/month', [EduPaySlipController::class, 'store'])->name('month.store');
        Route::post('/slips/{slip}/undo', [EduPaySlipController::class, 'undo'])->name('slip.undo');
        Route::get('/give', [EduPayGiveController::class, 'create'])->name('give');
        Route::post('/give', [EduPayGiveController::class, 'store'])->name('give.store');
        Route::post('/payments/{payment}/undo', [EduPayGiveController::class, 'undo'])->name('payment.undo');
        Route::get('/rates/create', [EduPayRateController::class, 'create'])->name('rates.create');
        Route::post('/rates', [EduPayRateController::class, 'store'])->name('rates.store');
        Route::get('/rates/{rate}/edit', [EduPayRateController::class, 'edit'])->name('rates.edit');
        Route::put('/rates/{rate}', [EduPayRateController::class, 'update'])->name('rates.update');
        Route::delete('/rates/{rate}', [EduPayRateController::class, 'destroy'])->name('rates.destroy');
    });
});
