<?php

// M39.01, M39.03 Vehicles rented out (/panel/rentals). Added by hand (batch 24). Loaded by routes/panel.php inside its group.
// Only while M39 is on for the business. Handing over and taking back: app/Modules/RentalHandovers.

use App\Modules\Rentals\Controllers\RentalController;
use App\Modules\Rentals\Controllers\RentalMoneyController;
use App\Modules\Rentals\Controllers\RentalSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M39')->prefix('rentals')->name('rentals.')->group(function () {
    Route::middleware('permission:transport.rental.settings.manage')->controller(RentalSettingsController::class)->group(function () {
        Route::get('/settings', 'edit')->name('settings');
        Route::put('/settings', 'update')->name('settings.save');
        Route::get('/rates', 'rates')->name('rates');
        Route::get('/rates/{vehicle}', 'rate')->name('rates.edit')->where('vehicle', 'usual|[0-9a-fA-F-]{36}');
        Route::put('/rates/{vehicle}', 'saveRate')->name('rates.save')->where('vehicle', 'usual|[0-9a-fA-F-]{36}');
    });

    Route::middleware('permission:transport.rental.booking.view')->group(function () {
        Route::get('/', [RentalController::class, 'index'])->name('index');
        Route::get('/calendar', [RentalController::class, 'calendar'])->name('calendar');
        Route::get('/{rental}', [RentalController::class, 'show'])->name('show')->whereUuid('rental');
        Route::get('/{rental}/bill', [RentalMoneyController::class, 'printBill'])->name('bill.print')->whereUuid('rental');

        Route::middleware('permission:transport.rental.booking.manage')->group(function () {
            Route::get('/create', [RentalController::class, 'create'])->name('create');
            Route::post('/', [RentalController::class, 'store'])->name('store');
            Route::get('/{rental}/edit', [RentalController::class, 'edit'])->name('edit')->whereUuid('rental');
            Route::put('/{rental}', [RentalController::class, 'update'])->name('update')->whereUuid('rental');
            Route::post('/{rental}/prolong', [RentalController::class, 'prolong'])->name('prolong')->whereUuid('rental');
            Route::post('/{rental}/cancel', [RentalController::class, 'cancel'])->name('cancel')->whereUuid('rental');
            Route::post('/{rental}/charges', [RentalController::class, 'charges'])->name('charges')->whereUuid('rental');
            Route::post('/{rental}/bill', [RentalMoneyController::class, 'bill'])->name('bill')->whereUuid('rental');
            Route::post('/{rental}/cost', [RentalMoneyController::class, 'cost'])->name('cost')->whereUuid('rental')->middleware('permission:core.ledger.expense.create');
        });

        Route::middleware('permission:transport.rental.money.take')->group(function () {
            Route::post('/{rental}/receive', [RentalMoneyController::class, 'receive'])->name('receive')->whereUuid('rental');
            Route::post('/{rental}/deposit', [RentalMoneyController::class, 'deposit'])->name('deposit')->whereUuid('rental');
        });

        Route::middleware('permission:transport.rental.deposit.return')->group(function () {
            Route::post('/{rental}/deposit_back', [RentalMoneyController::class, 'depositBack'])->name('deposit_back')->whereUuid('rental');
            Route::post('/{rental}/refund', [RentalMoneyController::class, 'refund'])->name('refund')->whereUuid('rental');
        });

        Route::post('/{rental}/vouchers/{voucher}/reverse', [RentalMoneyController::class, 'reverse'])->name('reverse')->whereUuid(['rental', 'voucher'])->middleware('permission:transport.rental.money.reverse');
    });
});
