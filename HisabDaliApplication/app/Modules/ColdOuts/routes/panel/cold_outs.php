<?php

// M61.03 Sacks going out of the cold storage. Loaded by routes/panel.php inside its group: URL /panel/cold_outs. Added by hand (batch 37).

use App\Modules\ColdOuts\Controllers\ColdOutController;
use Illuminate\Support\Facades\Route;

Route::prefix('cold_outs')->name('cold_outs.')->controller(ColdOutController::class)->middleware('module:M61')->group(function () {
    Route::middleware('permission:agri.rice_mill.storage.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{out}', 'show')->name('show')->whereUuid('out');
        Route::get('/{out}/pass', 'pass')->name('pass')->whereUuid('out');
    });

    Route::middleware('permission:agri.rice_mill.storage.record')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
    });

    Route::delete('/{out}', 'destroy')->name('destroy')->whereUuid('out')->middleware('permission:agri.rice_mill.storage.manage');
});
