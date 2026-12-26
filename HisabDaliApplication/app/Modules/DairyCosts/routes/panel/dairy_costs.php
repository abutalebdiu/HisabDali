<?php

// M58.04 Feed (/panel/dairy_feed), treatment (/panel/dairy_health) and costs (/panel/dairy_costs) of a dairy farm. Added by hand (batch 35).
// Loaded by routes/panel.php inside its group. Only while M58 is on.

use App\Modules\DairyCosts\Controllers\DairyCostController;
use App\Modules\DairyCosts\Controllers\DairyFeedController;
use App\Modules\DairyCosts\Controllers\DairyHealthController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M58')->group(function () {
    Route::prefix('dairy_feed')->name('dairy_feed.')->controller(DairyFeedController::class)->middleware('permission:agri.livestock.unit.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('permission:agri.livestock.record.create')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('/repeat', 'repeat')->name('repeat');
        });
        Route::get('/{feeding}', 'show')->name('show')->whereUuid('feeding');
        Route::post('/{feeding}/undo', 'undo')->name('undo')->whereUuid('feeding')->middleware('permission:agri.livestock.record.cancel');
    });

    Route::prefix('dairy_health')->name('dairy_health.')->controller(DairyHealthController::class)->middleware('permission:agri.livestock.unit.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('permission:agri.livestock.record.create')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
        });
    });

    Route::prefix('dairy_costs')->name('dairy_costs.')->controller(DairyCostController::class)->middleware('permission:agri.livestock.profit.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{cow}', 'show')->name('show')->whereUuid('cow');
    });
});
