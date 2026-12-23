<?php

// M42.03 Packages paid ahead and membership cards of a salon. Added by hand (batch 26). Loaded by routes/panel.php inside its group:
// /panel/salon_packages, names panel.salon_packages.*. Only while M42 is on for the business (/panel/modules).

use App\Modules\SalonPackages\Controllers\SalonCardController;
use App\Modules\SalonPackages\Controllers\SalonPackageController;
use App\Modules\SalonPackages\Controllers\SalonSellController;
use Illuminate\Support\Facades\Route;

Route::prefix('salon_packages')->name('salon_packages.')->middleware(['module:M42', 'permission:service.salon.package.view'])->group(function () {
    Route::get('/', [SalonPackageController::class, 'index'])->name('index');
    Route::get('/cards', [SalonCardController::class, 'index'])->name('cards.index');

    Route::middleware('permission:service.salon.package.sell')->group(function () {
        Route::get('/sell', [SalonSellController::class, 'create'])->name('sell');
        Route::post('/sell', [SalonSellController::class, 'store'])->name('sell.store');
    });

    Route::get('/{salon_package}', [SalonPackageController::class, 'show'])->name('show')->whereUuid('salon_package');
    Route::get('/{salon_package}/print', [SalonPackageController::class, 'print'])->name('print')->whereUuid('salon_package');
    Route::get('/cards/{salon_card}', [SalonCardController::class, 'show'])->name('cards.show')->whereUuid('salon_card');
    Route::get('/cards/{salon_card}/print', [SalonCardController::class, 'print'])->name('cards.print')->whereUuid('salon_card');

    Route::middleware('permission:service.salon.package.manage')->group(function () {
        Route::post('/{salon_package}/longer', [SalonPackageController::class, 'longer'])->name('longer')->whereUuid('salon_package');
        Route::post('/{salon_package}/back', [SalonPackageController::class, 'back'])->name('back')->whereUuid('salon_package');
        Route::post('/{salon_package}/income', [SalonPackageController::class, 'income'])->name('income')->whereUuid('salon_package');
        Route::post('/{salon_package}/undo', [SalonPackageController::class, 'undo'])->name('undo')->whereUuid('salon_package');
        Route::post('/cards/{salon_card}/cancel', [SalonCardController::class, 'cancel'])->name('cards.cancel')->whereUuid('salon_card');
        Route::post('/cards/{salon_card}/undo', [SalonCardController::class, 'undo'])->name('cards.undo')->whereUuid('salon_card');
    });
});
