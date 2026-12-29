<?php

// M67.05 Wages of the makers of a bakery (/panel/baker_wages, names panel.baker_wages.*). Loaded by routes/panel.php inside its group. Only
// while M67 is on. Whoever writes wages sees them: both keys. Added by hand (batch 40).

use App\Modules\BakerWages\Controllers\BakerWageController;
use App\Modules\BakerWages\Controllers\BakerWageReckonController;
use Illuminate\Support\Facades\Route;

Route::prefix('baker_wages')->name('baker_wages.')->middleware(['module:M67', 'permission:commerce.bakery.wage.view'])->whereUuid(['party', 'run', 'payment', 'bakeBatch'])->group(function () {
    Route::get('/', [BakerWageController::class, 'index'])->name('index');
    Route::get('/people/{party}', [BakerWageController::class, 'person'])->name('person');
    Route::get('/runs/{run}', [BakerWageReckonController::class, 'show'])->name('run');
    Route::get('/runs/{run}/slip', [BakerWageReckonController::class, 'slip'])->name('slip');
    Route::get('/report', [BakerWageController::class, 'report'])->name('report');

    Route::middleware('permission:commerce.bakery.wage.manage')->group(function () {
        Route::post('/people', [BakerWageController::class, 'add'])->name('add');
        Route::post('/people/{party}/here', [BakerWageController::class, 'here'])->name('here');
        Route::post('/since', [BakerWageController::class, 'since'])->name('since');
        Route::post('/give', [BakerWageController::class, 'give'])->name('give');
        Route::get('/batches/{bakeBatch}', [BakerWageController::class, 'batch'])->name('batch');
        Route::post('/batches/{bakeBatch}', [BakerWageController::class, 'divide'])->name('divide');
        Route::get('/reckon', [BakerWageReckonController::class, 'create'])->name('reckon');
        Route::post('/reckon', [BakerWageReckonController::class, 'store'])->name('reckon.store');
        Route::post('/runs/{run}/undo', [BakerWageReckonController::class, 'undo'])->name('undo');
        Route::get('/pay', [BakerWageReckonController::class, 'pay'])->name('pay');
        Route::post('/pay', [BakerWageReckonController::class, 'give'])->name('pay.store');
        Route::post('/payments/{payment}/undo', [BakerWageReckonController::class, 'undoPayment'])->name('payment.undo');
    });
});
