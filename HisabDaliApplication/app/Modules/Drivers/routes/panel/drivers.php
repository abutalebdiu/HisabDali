<?php

// M37.02 Drivers and M37.03 who drives which vehicle. Added by hand (batch 21). Loaded by routes/panel.php inside its group:
// /panel/drivers and /panel/vehicle_duties. Only while M37 is on for the business (/panel/modules).

use App\Modules\Drivers\Controllers\DriverController;
use App\Modules\Drivers\Controllers\VehicleDutyController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M37')->group(function () {
    Route::prefix('drivers')->name('drivers.')->middleware('permission:transport.vehicle.driver.view')->controller(DriverController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{driver}', 'show')->name('show')->whereUuid('driver');
        // A counter of its own: a list shows up to 25 photos, and a plain throttle shares one counter with every other page of the person.
        // The photo is for everybody who sees drivers; every other picture needs transport.vehicle.driver.kyc (checked in the controller).
        Route::get('/{driver}/papers/{paper}', 'paper')->name('paper')->whereUuid(['driver', 'paper'])->middleware('throttle:240,1,driver-papers');
        Route::post('/{driver}/kyc', 'kyc')->name('kyc')->whereUuid('driver')->middleware(['permission:transport.vehicle.driver.kyc', 'throttle:20,1,driver-kyc']);

        Route::middleware('permission:transport.vehicle.driver.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{driver}/edit', 'edit')->name('edit')->whereUuid('driver');
            Route::put('/{driver}', 'update')->name('update')->whereUuid('driver');
            Route::post('/{driver}/leave', 'leave')->name('leave')->whereUuid('driver');
            Route::post('/{driver}/back', 'back')->name('back')->whereUuid('driver');
            Route::delete('/{driver}/papers/{paper}', 'removePaper')->name('paper.remove')->whereUuid(['driver', 'paper']);
        });
    });

    Route::prefix('vehicle_duties')->name('vehicle_duties.')->middleware('permission:transport.vehicle.duty.view')->controller(VehicleDutyController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/{duty}', 'show')->name('show')->whereUuid('duty');

        Route::middleware('permission:transport.vehicle.duty.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('/{duty}', 'change')->name('change')->whereUuid('duty');
            Route::post('/{duty}/end', 'end')->name('end')->whereUuid('duty');
            Route::post('/{duty}/substitute', 'substitute')->name('substitute')->whereUuid('duty');
        });
    });
});
