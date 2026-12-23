<?php

// M42.06 Customers of a salon and their history (/panel/salon_customers). Added by hand (batch 26).
// Loaded by routes/panel.php inside its group. Only while M42 is on for the business.

use App\Modules\SalonCustomers\Controllers\SalonCustomerController;
use Illuminate\Support\Facades\Route;

Route::prefix('salon_customers')->name('salon_customers.')->middleware(['module:M42', 'permission:service.salon.customer.view'])->group(function () {
    Route::get('/', [SalonCustomerController::class, 'index'])->name('index');
    Route::get('/{party}', [SalonCustomerController::class, 'show'])->name('show')->whereUuid('party');

    Route::middleware('permission:service.salon.customer.manage')->whereUuid(['party', 'note'])->group(function () {
        Route::put('/{party}/usual', [SalonCustomerController::class, 'usual'])->name('usual');
        Route::put('/{party}/care', [SalonCustomerController::class, 'care'])->name('care');
        Route::delete('/{party}/care', [SalonCustomerController::class, 'dropCare'])->name('care_drop');
        Route::post('/{party}/sms', [SalonCustomerController::class, 'agree'])->name('sms');
        Route::delete('/{party}/sms', [SalonCustomerController::class, 'endSms'])->name('sms_end');
        Route::post('/{party}/notes', [SalonCustomerController::class, 'note'])->name('notes.store');
        Route::delete('/{party}/notes', [SalonCustomerController::class, 'forget'])->name('forget');
        Route::delete('/{party}/notes/{note}', [SalonCustomerController::class, 'dropNote'])->name('notes.destroy');
    });
});
