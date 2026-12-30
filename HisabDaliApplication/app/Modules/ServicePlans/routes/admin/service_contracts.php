<?php

// M81.16 Yearly contracts, for the admin: a list to look at, and packages taken down. Added by hand (batch 48). Loaded by routes/admin.php inside its group.

use App\Modules\ServicePlans\Controllers\AdminContractController;
use Illuminate\Support\Facades\Route;

Route::controller(AdminContractController::class)->group(function () {
    Route::middleware('permission:admin.service_booking.view')->group(function () {
        Route::get('service_contracts', 'index')->name('service_contracts.index');
        Route::get('service_contracts/{number}', 'show')->name('service_contracts.show')->where('number', 'SC-[0-9]{6}-[0-9]{4,6}');
    });
    Route::middleware('permission:admin.service_provider.decide')->whereUuid('plan')->group(function () {
        Route::post('service_plans/{plan}/stop', 'stop')->name('service_plans.stop');
        Route::post('service_plans/{plan}/let_go', 'letGo')->name('service_plans.let_go');
    });
});
