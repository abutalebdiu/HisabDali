<?php

// M61.03 Rent of the sacks in the cold storage. Loaded by routes/panel.php inside its group: URL /panel/cold_rents. Added by hand (batch 37).

use App\Modules\ColdRents\Controllers\ColdRentController;
use Illuminate\Support\Facades\Route;

Route::prefix('cold_rents')->name('cold_rents.')->controller(ColdRentController::class)->middleware('module:M61')->group(function () {
    Route::middleware('permission:agri.rice_mill.rent.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/advances', 'advances')->name('advances');
        Route::get('/report', 'report')->name('report');
    });

    Route::middleware('permission:agri.rice_mill.rent.manage')->group(function () {
        Route::post('/bill', 'bill')->name('bill');
        Route::post('/advances', 'advance')->name('advance');
        Route::post('/advances/{party}/back', 'back')->name('back')->whereUuid('party');
    });
});
