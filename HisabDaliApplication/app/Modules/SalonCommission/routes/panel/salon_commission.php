<?php

// M42.04 Commission of the staff of a salon. Added by hand (batch 26). Loaded by routes/panel.php inside its group:
// /panel/salon_commission (months, one person, rules, money given) for the office and /panel/my_commission for a staff
// member's own login. Only while M42 is on for the business.

use App\Modules\SalonCommission\Controllers\CommissionController;
use App\Modules\SalonCommission\Controllers\CommissionPaymentController;
use App\Modules\SalonCommission\Controllers\CommissionRuleController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M42')->group(function () {
    Route::prefix('salon_commission')->name('salon_commission.')->middleware('permission:service.salon.commission.view')->group(function () {
        Route::get('/', [CommissionController::class, 'index'])->name('index');
        // The report "commission of one person": the month, where the person is chosen.
        Route::get('/person', [CommissionController::class, 'index'])->name('person');
        Route::get('/rules', [CommissionRuleController::class, 'index'])->name('rules');
        Route::get('/payments', [CommissionPaymentController::class, 'index'])->name('payments');
        Route::get('/{salon_staff}', [CommissionController::class, 'show'])->name('show')->whereUuid('salon_staff');

        Route::middleware('permission:service.salon.commission.manage')->group(function () {
            Route::post('/close', [CommissionController::class, 'close'])->name('close');
            Route::post('/months/{month}/open', [CommissionController::class, 'open'])->name('open')->whereUuid('month');
            Route::post('/{salon_staff}/changes', [CommissionController::class, 'change'])->name('changes.store')->whereUuid('salon_staff');
            Route::delete('/changes/{change}', [CommissionController::class, 'unchange'])->name('changes.destroy')->whereUuid('change');
            Route::post('/rules', [CommissionRuleController::class, 'store'])->name('rules.store');
            Route::post('/rules/{rule}/take_back', [CommissionRuleController::class, 'takeBack'])->name('rules.take_back')->whereUuid('rule');
        });

        Route::middleware('permission:service.salon.commission.pay')->group(function () {
            Route::post('/payments', [CommissionPaymentController::class, 'store'])->name('payments.store');
            Route::post('/payments/{payment}/undo', [CommissionPaymentController::class, 'undo'])->name('payments.undo')->whereUuid('payment');
        });
    });

    Route::get('my_commission', [CommissionController::class, 'mine'])->name('my_commission.index');
});
