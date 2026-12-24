<?php

// M50.02 Service charge of flats, money taken, single dues, bills and what is owed (/panel/flat_charges, names panel.flat_charges.*). Loaded by routes/panel.php inside its group. Only while M50 is on. Added by hand (batch 31).

use App\Modules\FlatCharges\Controllers\BillController;
use App\Modules\FlatCharges\Controllers\ChargeController;
use App\Modules\FlatCharges\Controllers\DuesController;
use App\Modules\FlatCharges\Controllers\LevyController;
use App\Modules\FlatCharges\Controllers\ReportController;
use App\Modules\FlatCharges\Controllers\TakeController;
use Illuminate\Support\Facades\Route;

Route::prefix('flat_charges')->name('flat_charges.')->middleware('module:M50')->whereUuid(['flat', 'receipt', 'levy'])->group(function () {
    Route::middleware('permission:community.building.charge.view')->group(function () {
        Route::get('/', [ChargeController::class, 'index'])->name('index');
        Route::get('/flat/{flat}', [ChargeController::class, 'flat'])->name('flat');
        Route::get('/receipts', [TakeController::class, 'receipts'])->name('receipts');
        Route::get('/receipts/{receipt}', [TakeController::class, 'receipt'])->name('receipt');
        Route::get('/receipts/{receipt}/print', [TakeController::class, 'slip'])->name('receipt.print');
        Route::get('/levies', [LevyController::class, 'index'])->name('levies');
        Route::get('/levies/{levy}', [LevyController::class, 'show'])->name('levy');
        Route::get('/dues', [DuesController::class, 'index'])->name('dues');
        Route::get('/dues/print', [DuesController::class, 'paper'])->name('dues.print');
        Route::get('/bills', [BillController::class, 'index'])->name('bills');
        Route::get('/bills/print', [BillController::class, 'paper'])->name('bills.print');
        Route::get('/report', [ReportController::class, 'report'])->name('report');
    });

    Route::middleware('permission:community.building.charge.record')->group(function () {
        Route::get('/take/{flat}', [TakeController::class, 'create'])->name('take');
        Route::post('/take/{flat}', [TakeController::class, 'store'])->name('take.store');
        Route::get('/sheet', [TakeController::class, 'sheet'])->name('sheet');
        Route::post('/sheet', [TakeController::class, 'storeSheet'])->name('sheet.store');
    });

    Route::middleware('permission:community.building.charge.manage')->group(function () {
        Route::post('/receipts/{receipt}/undo', [TakeController::class, 'undo'])->name('receipt.undo');
        Route::get('/rates', [ChargeController::class, 'rates'])->name('rates');
        Route::post('/rates', [ChargeController::class, 'storeRates'])->name('rates.store');
        Route::post('/flat/{flat}/opening', [ChargeController::class, 'opening'])->name('opening');
        Route::post('/flat/{flat}/let_off', [ChargeController::class, 'letOff'])->name('let_off');
        Route::post('/flat/{flat}/let_off/back', [ChargeController::class, 'letOffBack'])->name('let_off.back');
        Route::get('/levies/create', [LevyController::class, 'create'])->name('levies.create');
        Route::post('/levies', [LevyController::class, 'store'])->name('levies.store');
        Route::post('/levies/{levy}/cancel', [LevyController::class, 'cancel'])->name('levy.cancel');
        Route::get('/settings', [ChargeController::class, 'settings'])->name('settings');
        Route::put('/settings', [ChargeController::class, 'updateSettings'])->name('settings.update');
    });
});
