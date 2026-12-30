<?php

// M84.03 Bills of a garage (/panel/garage_bills) and parts bought at another shop (/panel/garage_outside). Added by hand (batch 47). Loaded by routes/panel.php inside its group. Only while M84 is on.

use App\Modules\GarageBills\Controllers\GarageBillController;
use App\Modules\GarageBills\Controllers\GarageOutsideController;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:M84', 'permission:service.garage.bill.record'])->whereUuid(['garageJob', 'garageBill', 'garageOutsidePart'])->group(function () {
    Route::prefix('garage_bills')->name('garage_bills.')->group(function () {
        Route::get('/', [GarageBillController::class, 'index'])->name('index');
        Route::get('/job/{garageJob}', [GarageBillController::class, 'create'])->name('create');
        Route::post('/job/{garageJob}', [GarageBillController::class, 'store'])->name('store');
        Route::get('/job/{garageJob}/draft', [GarageBillController::class, 'draft'])->name('draft');
        Route::get('/job/{garageJob}/money', [GarageBillController::class, 'money'])->name('money');
        Route::post('/job/{garageJob}/money', [GarageBillController::class, 'take'])->name('take');
        Route::post('/job/{garageJob}/back', [GarageBillController::class, 'back'])->middleware('permission:service.garage.bill.manage')->name('back');
        Route::get('/{garageBill}', [GarageBillController::class, 'show'])->name('show');
        Route::get('/{garageBill}/paper', [GarageBillController::class, 'printed'])->name('paper');
        Route::post('/{garageBill}/deliver', [GarageBillController::class, 'deliver'])->name('deliver');
        Route::post('/{garageBill}/undo', [GarageBillController::class, 'undo'])->middleware('permission:service.garage.bill.manage')->name('undo');
    });

    Route::prefix('garage_outside')->name('garage_outside.')->group(function () {
        Route::get('/', [GarageOutsideController::class, 'index'])->name('index');
        Route::get('/create', [GarageOutsideController::class, 'create'])->name('create');
        Route::post('/', [GarageOutsideController::class, 'store'])->name('store');
        Route::get('/{garageOutsidePart}', [GarageOutsideController::class, 'edit'])->name('edit');
        Route::put('/{garageOutsidePart}', [GarageOutsideController::class, 'update'])->name('update');
        Route::post('/{garageOutsidePart}/undo', [GarageOutsideController::class, 'undo'])->name('undo');
    });
});
