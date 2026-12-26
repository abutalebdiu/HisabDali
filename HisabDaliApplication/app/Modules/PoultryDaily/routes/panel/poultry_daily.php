<?php

// M57.02 The evening sheet, the book by day and the deaths of a poultry farm (/panel/poultry_daily, /panel/poultry_deaths). Loaded by routes/panel.php
// inside its group. Only while M57 is on. The keys are those of the records of animals (M30.02). Added by hand (batch 35).

use App\Modules\PoultryDaily\Controllers\PoultryDailyController;
use App\Modules\PoultryDaily\Controllers\PoultryDeathController;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:M57', 'permission:agri.livestock.unit.view'])->whereUuid('batch')->group(function () {
    Route::prefix('poultry_daily')->name('poultry_daily.')->controller(PoultryDailyController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store')->middleware('permission:agri.livestock.record.create');
        Route::post('/choices', 'choices')->name('choices')->middleware('permission:agri.livestock.unit.manage');
        Route::get('/{batch}', 'show')->name('show');
        Route::get('/{batch}/blank', 'blank')->name('blank');
    });

    Route::prefix('poultry_deaths')->name('poultry_deaths.')->controller(PoultryDeathController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store')->middleware('permission:agri.livestock.record.create');
    });
});
