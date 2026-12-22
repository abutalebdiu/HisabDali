<?php

// M37.01 Vehicles and M37.04 their papers. Added by hand (batch 21). Loaded by routes/panel.php inside its group:
// /panel/vehicles and /panel/vehicle_papers. Only while M37 is on for the business (/panel/modules).

use App\Modules\Vehicles\Controllers\VehicleController;
use App\Modules\Vehicles\Controllers\VehiclePaperController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M37')->group(function () {
    Route::prefix('vehicles')->name('vehicles.')->middleware('permission:transport.vehicle.vehicle.view')->controller(VehicleController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{vehicle}', 'show')->name('show')->whereUuid('vehicle');

        Route::middleware('permission:transport.vehicle.vehicle.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{vehicle}/edit', 'edit')->name('edit')->whereUuid('vehicle');
            Route::put('/{vehicle}', 'update')->name('update')->whereUuid('vehicle');
        });
    });

    Route::prefix('vehicle_papers')->name('vehicle_papers.')->controller(VehiclePaperController::class)->group(function () {
        Route::middleware('permission:transport.vehicle.vehicle.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/print', 'print')->name('print');
        });

        // The owner's rules, as for attendance and leave.
        Route::middleware('permission:core.business.settings.update')->group(function () {
            Route::get('/settings', 'settings')->name('settings');
            Route::put('/settings', 'saveSettings')->name('settings.save');
        });
    });
});
