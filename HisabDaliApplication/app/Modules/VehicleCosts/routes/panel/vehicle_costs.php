<?php

// M37.05 Repairs, parts and costs of vehicles (/panel/vehicle_costs). Added by hand (batch 24). Loaded by routes/panel.php
// inside its group. Only while M37 is on for the business (/panel/modules).

use App\Modules\VehicleCosts\Controllers\VehicleCostController;
use App\Modules\VehicleCosts\Controllers\VehicleJobController;
use Illuminate\Support\Facades\Route;

Route::prefix('vehicle_costs')->name('vehicle_costs.')->middleware(['module:M37', 'permission:transport.vehicle.cost.view'])->group(function () {
    Route::controller(VehicleCostController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/parts', 'parts')->name('parts');
        Route::get('/vehicle/{vehicle}', 'vehicle')->name('vehicle')->whereUuid('vehicle');
    });

    Route::prefix('jobs')->name('jobs.')->controller(VehicleJobController::class)->group(function () {
        Route::middleware('permission:transport.vehicle.cost.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/{job}/undo', 'undo')->name('undo')->whereUuid('job');
        });

        Route::get('/{job}', 'show')->name('show')->whereUuid('job');
    });
});
