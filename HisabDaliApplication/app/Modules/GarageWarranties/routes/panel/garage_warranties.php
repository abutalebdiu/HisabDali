<?php

// M84.05 Warranties of a garage, and work that came back. Loaded by routes/panel.php inside its group: URL /panel/garage_warranties.
// Only while M84 is on. Written by hand (batch 47): the rows come from the bill, not from a form of their own.

use App\Modules\GarageWarranties\Controllers\GarageWarrantyController;
use Illuminate\Support\Facades\Route;

Route::prefix('garage_warranties')->name('garage_warranties.')->controller(GarageWarrantyController::class)->middleware('module:M84')->group(function () {
    Route::middleware('permission:service.garage.reminder.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/back', 'back')->name('back');
    });

    Route::middleware('permission:service.garage.reminder.manage')->group(function () {
        Route::get('/bill/{garageBill}', 'edit')->name('edit')->whereUuid('garageBill');
        Route::put('/bill/{garageBill}', 'update')->name('update')->whereUuid('garageBill');
    });

    Route::post('/job/{garageJob}', 'free')->name('free')->whereUuid('garageJob')->middleware('permission:'.GarageWarrantyController::FREE);
});
