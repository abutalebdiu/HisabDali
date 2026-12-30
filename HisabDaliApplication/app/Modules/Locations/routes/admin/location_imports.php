<?php

// M03.05 Import of places from a CSV file (batch 50, added by hand). Loaded by routes/admin.php
// (Modules::routeFiles): URL /admin/location_imports, route names admin.location_imports.*.

use App\Modules\Locations\Controllers\LocationImportController;
use App\Modules\Locations\Support\Import\ImportLevels;
use Illuminate\Support\Facades\Route;

Route::prefix('location_imports')->name('location_imports.')->controller(LocationImportController::class)->middleware('permission:admin.location.import')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create');
    Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
    Route::get('/sample/{level}', 'sample')->whereIn('level', array_keys(ImportLevels::ALL))->name('sample');
    Route::get('/{id}', 'show')->whereUuid('id')->name('show');
    Route::get('/{id}/{what}.csv', 'file')->whereUuid('id')->whereIn('what', ['file', 'diff', 'errors'])->name('file');
    Route::post('/{id}/apply', 'apply')->whereUuid('id')->name('apply');
    Route::post('/{id}/cancel', 'cancel')->whereUuid('id')->name('cancel');
});
