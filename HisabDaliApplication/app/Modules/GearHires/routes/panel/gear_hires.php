<?php

// M68.05 Things lent for rent (/panel/gear_hires). First made by hisab:crud, then changed by hand (batch 41). Loaded by routes/panel.php inside its group. Only while M68 is on for the business.

use App\Modules\GearHires\Controllers\GearHireController;
use Illuminate\Support\Facades\Route;

Route::prefix('gear_hires')->name('gear_hires.')->middleware(['module:M68', 'permission:service.events.hire.view'])->whereUuid(['gearHire', 'party'])->group(function () {
    Route::get('/', [GearHireController::class, 'index'])->name('index');
    Route::get('/report', [GearHireController::class, 'report'])->name('report');
    Route::get('/customer/{party}', [GearHireController::class, 'party'])->name('party');
    Route::get('/{gearHire}', [GearHireController::class, 'show'])->name('show');
    Route::get('/{gearHire}/sheet', [GearHireController::class, 'sheet'])->name('sheet');

    Route::middleware('permission:service.events.hire.record')->group(function () {
        Route::get('/create', [GearHireController::class, 'create'])->name('create');
        Route::post('/', [GearHireController::class, 'store'])->name('store');
        Route::get('/{gearHire}/edit', [GearHireController::class, 'edit'])->name('edit');
        Route::put('/{gearHire}', [GearHireController::class, 'update'])->name('update');
        Route::get('/{gearHire}/give', [GearHireController::class, 'giveForm'])->name('give');
        Route::post('/{gearHire}/give', [GearHireController::class, 'give'])->name('give.save');
        Route::post('/{gearHire}/came', [GearHireController::class, 'came'])->name('came');
        Route::post('/{gearHire}/pay', [GearHireController::class, 'pay'])->name('pay');
        Route::post('/{gearHire}/deposit', [GearHireController::class, 'deposit'])->name('deposit');
    });

    Route::middleware('permission:service.events.hire.manage')->group(function () {
        Route::post('/{gearHire}/not_given', [GearHireController::class, 'notGiven'])->name('not_given');
        Route::post('/{gearHire}/not_came', [GearHireController::class, 'notCame'])->name('not_came');
        Route::get('/{gearHire}/bill', [GearHireController::class, 'billForm'])->name('bill');
        Route::post('/{gearHire}/charge', [GearHireController::class, 'charge'])->name('charge');
        Route::post('/{gearHire}/bill', [GearHireController::class, 'bill'])->name('bill.save');
        Route::post('/{gearHire}/unbill', [GearHireController::class, 'unbill'])->name('unbill');
        Route::post('/{gearHire}/deposit_back', [GearHireController::class, 'depositBack'])->name('deposit_back');
        Route::post('/{gearHire}/settle', [GearHireController::class, 'settle'])->name('settle');
        Route::get('/{gearHire}/cancel', [GearHireController::class, 'cancelForm'])->name('cancel');
        Route::post('/{gearHire}/cancel', [GearHireController::class, 'cancel'])->name('cancel.save');
    });
});
