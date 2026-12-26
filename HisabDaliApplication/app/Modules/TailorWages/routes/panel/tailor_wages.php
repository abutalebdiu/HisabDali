<?php

// M62.04 Wages of tailors by the piece (/panel/tailor_wages, names panel.tailor_wages.*). Loaded by routes/panel.php inside its group. Only
// while M62 is on. Whoever writes wages sees them: both keys. Added by hand (batch 38).

use App\Modules\TailorWages\Controllers\TailorWageController;
use App\Modules\TailorWages\Controllers\TailorWageReckonController;
use Illuminate\Support\Facades\Route;

Route::prefix('tailor_wages')->name('tailor_wages.')->middleware('module:M62')->whereUuid(['party', 'run', 'payment', 'tailorPiece'])->group(function () {
    // Who only sews: his own work, and his own sums when his login is tied to him.
    Route::get('/mine', [TailorWageController::class, 'mine'])->name('mine')->middleware('permission:commerce.tailoring.work.manage');

    Route::middleware('permission:commerce.tailoring.wage.view')->group(function () {
        Route::get('/', [TailorWageController::class, 'index'])->name('index');
        Route::get('/people/{party}', [TailorWageController::class, 'person'])->name('person');
        Route::get('/runs/{run}', [TailorWageReckonController::class, 'show'])->name('run');
        Route::get('/runs/{run}/slip', [TailorWageReckonController::class, 'slip'])->name('slip');
        Route::get('/report', [TailorWageController::class, 'report'])->name('report');

        Route::middleware('permission:commerce.tailoring.wage.manage')->group(function () {
            Route::post('/people', [TailorWageController::class, 'add'])->name('add');
            Route::post('/people/{party}/here', [TailorWageController::class, 'here'])->name('here');
            Route::post('/since', [TailorWageController::class, 'since'])->name('since');
            Route::post('/give', [TailorWageController::class, 'give'])->name('give');
            Route::get('/pieces/{tailorPiece}', [TailorWageController::class, 'piece'])->name('piece');
            Route::post('/pieces/{tailorPiece}', [TailorWageController::class, 'divide'])->name('divide');
            Route::get('/reckon', [TailorWageReckonController::class, 'create'])->name('reckon');
            Route::post('/reckon', [TailorWageReckonController::class, 'store'])->name('reckon.store');
            Route::post('/runs/{run}/undo', [TailorWageReckonController::class, 'undo'])->name('undo');
            Route::get('/pay', [TailorWageReckonController::class, 'pay'])->name('pay');
            Route::post('/pay', [TailorWageReckonController::class, 'give'])->name('pay.store');
            Route::post('/payments/{payment}/undo', [TailorWageReckonController::class, 'undoPayment'])->name('payment.undo');
        });
    });
});
