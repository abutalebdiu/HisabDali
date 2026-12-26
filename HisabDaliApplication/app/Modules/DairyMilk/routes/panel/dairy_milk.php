<?php

// M58.02 Milk of the morning and evening, and of a month (/panel/dairy_milk, route names panel.dairy_milk.*). Added by hand (batch 35).
// Loaded by routes/panel.php inside its group. Only while M58 is on.

use App\Modules\DairyMilk\Controllers\DairyMilkController;
use Illuminate\Support\Facades\Route;

Route::prefix('dairy_milk')->name('dairy_milk.')->middleware(['module:M58', 'permission:agri.livestock.unit.view'])->controller(DairyMilkController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'save')->name('save')->middleware('permission:agri.livestock.record.create');
    Route::get('/month', 'month')->name('month');
    Route::get('/print', 'paper')->name('print');
    Route::get('/export', 'export')->name('export');
    Route::get('/blank', 'blank')->name('blank');
});
