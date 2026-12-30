<?php

// M30.02 Animals, groups and ponds (/panel/livestock). Added by hand (batch 25). Loaded by routes/panel.php inside its group.
// Only while M30 is on for the business (/panel/modules), or M57 or M58, which stand on it (batch 35), or M85 (batch 47).

use App\Modules\Livestock\Controllers\BatchController;
use App\Modules\Livestock\Controllers\DailySheetController;
use App\Modules\Livestock\Controllers\RecordController;
use App\Modules\Livestock\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

Route::prefix('livestock')->name('livestock.')->middleware(['module:M30,M57,M58,M59,M85', 'permission:agri.livestock.unit.view'])->group(function () {
    Route::prefix('daily')->name('daily.')->controller(DailySheetController::class)->middleware('permission:agri.livestock.record.create')->group(function () {
        Route::get('/', 'create')->name('create');
        Route::post('/', 'store')->name('store');
    });

    Route::prefix('records')->name('records.')->controller(RecordController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('permission:agri.livestock.record.create')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/{record}/next', 'next')->name('next')->whereUuid('record');
        });
        Route::get('/{record}', 'show')->name('show')->whereUuid('record');
        Route::post('/{record}/cancel', 'cancel')->name('cancel')->whereUuid('record')->middleware('permission:agri.livestock.record.cancel');
    });

    Route::prefix('batches')->name('batches.')->controller(BatchController::class)->group(function () {
        Route::get('/{batch}', 'show')->name('show')->whereUuid('batch');
        Route::middleware('permission:agri.livestock.unit.manage')->whereUuid('batch')->group(function () {
            Route::put('/{batch}', 'update')->name('update');
            Route::post('/{batch}/add', 'add')->name('add');
            Route::post('/{batch}/count', 'recount')->name('count');
            Route::post('/{batch}/reopen', 'reopen')->name('reopen');
        });
    });

    Route::controller(UnitController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('permission:agri.livestock.unit.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{unit}/edit', 'edit')->name('edit')->whereUuid('unit');
            Route::put('/{unit}', 'update')->name('update')->whereUuid('unit');
            Route::post('/{unit}/remove', 'remove')->name('remove')->whereUuid('unit');
        });
        Route::get('/{unit}', 'show')->name('show')->whereUuid('unit');
        Route::get('/{unit}/photo', 'photo')->name('photo')->whereUuid('unit');
    });

    Route::controller(BatchController::class)->middleware('permission:agri.livestock.unit.manage')->whereUuid('unit')->group(function () {
        Route::get('/{unit}/batches/create', 'create')->name('batches.create');
        Route::post('/{unit}/batches', 'store')->name('batches.store');
    });
});
