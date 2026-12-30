<?php

// M81.16 Offices that booked this provider (/panel/service_offices, route names panel.service_offices.*). Loaded by routes/panel.php inside its group; needs M81 on. Added by hand (batch 48).

use App\Modules\ServiceOffices\Controllers\ProviderOfficeController;
use Illuminate\Support\Facades\Route;

Route::prefix('service_offices')->name('service_offices.')->middleware('module:M81')->controller(ProviderOfficeController::class)->whereUuid(['office', 'payment'])->group(function () {
    Route::middleware('permission:commerce.service.plan.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{office}', 'show')->name('show');
        Route::get('/{office}/receipts/{payment}', 'receipt')->name('receipt');
    });
    Route::middleware('permission:commerce.service.bill.take')->group(function () {
        Route::post('/{office}/take', 'take')->name('take');
        Route::post('/{office}/receipts/{payment}/undo', 'undo')->name('undo');
    });
    Route::middleware('permission:commerce.service.plan.manage')->group(function () {
        Route::post('/{office}/monthly', 'monthly')->name('monthly');
        Route::post('/{office}/monthly/stop', 'stop')->name('monthly_stop');
    });
});
