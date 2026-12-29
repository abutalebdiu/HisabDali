<?php

// M71.02, M71.04 Sawing, making for the showroom and goods used on orders. Written by hand (batch 42): every page is a process. Loaded inside
// the panel group: URL /panel/furniture_makes, names panel.furniture_makes.*. Only while M71 is on.

use App\Modules\FurnitureMakes\Controllers\FurnitureMakeController;
use Illuminate\Support\Facades\Route;

Route::prefix('furniture_makes')->name('furniture_makes.')->controller(FurnitureMakeController::class)->middleware(['module:M71', 'permission:commerce.furniture.make.view'])->whereUuid('make')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/report', 'report')->name('report');
    Route::get('/report/print', 'paper')->name('print');
    Route::get('/report/export', 'export')->name('export')->middleware('permission:core.report.report.export');

    Route::middleware('permission:commerce.furniture.make.record')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/{make}/again', 'again')->name('again');
    });

    Route::get('/{make}', 'show')->name('show');
    Route::post('/{make}/who', 'who')->name('who')->middleware('permission:commerce.furniture.make.record,commerce.furniture.wage.manage');
    Route::post('/{make}/undo', 'undo')->name('undo')->middleware('permission:commerce.furniture.make.manage');
});
