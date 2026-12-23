<?php

// M40.02 Fuel and mileage of vehicles (/panel/fuel_logs). Added by hand (batch 25). Loaded by routes/panel.php inside its
// group. Only while M40 is on for the business (/panel/modules).

use App\Modules\FuelLogs\Controllers\FillController;
use App\Modules\FuelLogs\Controllers\FuelSheetController;
use Illuminate\Support\Facades\Route;

Route::prefix('fuel_logs')->name('fuel_logs.')->middleware(['module:M40', 'permission:transport.fleet.fuel.view'])->group(function () {
    Route::controller(FuelSheetController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/month', 'month')->name('month');
        Route::get('/rounds', 'rounds')->name('rounds');
        Route::get('/drivers', 'drivers')->name('drivers');
        Route::get('/pumps', 'pumps')->name('pumps');
        Route::get('/vehicle/{vehicle}', 'vehicle')->name('vehicle')->whereUuid('vehicle');

        Route::middleware('permission:transport.fleet.fuel.manage')->group(function () {
            Route::get('/settings', 'settings')->name('settings');
            Route::put('/settings', 'saveSettings')->name('settings.save');
            Route::put('/vehicle/{vehicle}/tanks', 'saveTanks')->name('tanks')->whereUuid('vehicle');
        });
    });

    Route::controller(FillController::class)->group(function () {
        Route::middleware('permission:transport.fleet.fuel.create')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/{fill}/link', 'link')->name('link')->whereUuid('fill');
        });
        Route::post('/{fill}/checked', 'checked')->name('checked')->whereUuid('fill')->middleware('permission:transport.fleet.fuel.manage');
        Route::post('/{fill}/undo', 'undo')->name('undo')->whereUuid('fill')->middleware('permission:transport.fleet.fuel.reverse');
        Route::get('/{fill}', 'show')->name('show')->whereUuid('fill');
    });
});
