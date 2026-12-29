<?php

// M76.01 Days and hours of a chamber, days off, and the rules of its SMS (/panel/chamber_hours, names panel.chamber_hours.*). By hand (batch 44): a sitting is a
// schedule, so there is no table for the generator. Loaded by routes/panel.php inside its group.

use App\Modules\ChamberSerials\Controllers\ChamberHourController;
use Illuminate\Support\Facades\Route;

Route::prefix('chamber_hours')->name('chamber_hours.')->middleware(['module:M76', 'permission:health.chamber.hours.manage'])->whereUuid('sitting')->controller(ChamberHourController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/{sitting}/edit', 'edit')->name('edit');
    Route::put('/{sitting}', 'update')->name('update');
    Route::post('/{sitting}/stop', 'stop')->name('stop');
    Route::get('/off', 'day')->name('day');
    Route::post('/off', 'off')->name('off');
    Route::post('/{sitting}/back', 'back')->name('back');
    Route::put('/settings', 'settings')->name('settings');
});
