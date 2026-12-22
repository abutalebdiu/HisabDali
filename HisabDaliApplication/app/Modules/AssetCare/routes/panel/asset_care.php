<?php

// M33.03 Services of assets with km and hours (/panel/asset_services), M33.04 who has an asset (/panel/asset_holders).
// Added by hand (batch 21). Loaded by routes/panel.php inside its group.

use App\Modules\AssetCare\Controllers\AssetHolderController;
use App\Modules\AssetCare\Controllers\AssetReadingController;
use App\Modules\AssetCare\Controllers\AssetServiceController;
use Illuminate\Support\Facades\Route;

Route::prefix('asset_services')->name('asset_services.')->middleware('permission:core.asset.service.view')->group(function () {
    Route::controller(AssetReadingController::class)->group(function () {
        Route::get('/readings', 'index')->name('readings');
        Route::post('/readings', 'store')->name('readings.store')->middleware('permission:core.asset.service.record');
        Route::post('/readings/{reading}/cancel', 'cancel')->name('readings.cancel')->whereUuid('reading')->middleware('permission:core.asset.service.record');
    });

    Route::controller(AssetServiceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/asset/{asset}', 'asset')->name('asset')->whereUuid('asset');

        Route::middleware('permission:core.asset.service.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{service}/edit', 'edit')->name('edit')->whereUuid('service');
            Route::put('/{service}', 'update')->name('update')->whereUuid('service');
            Route::post('/{service}/stop', 'stop')->name('stop')->whereUuid('service');
            Route::post('/{service}/start', 'start')->name('start')->whereUuid('service');
            Route::delete('/{service}', 'destroy')->name('destroy')->whereUuid('service');
            Route::post('/logs/{log}/undo', 'undo')->name('undo')->whereUuid('log');
        });

        Route::middleware('permission:core.asset.service.record')->group(function () {
            Route::get('/{service}/done', 'doneForm')->name('done')->whereUuid('service');
            Route::post('/{service}/done', 'done')->name('done.store')->whereUuid('service');
        });

        Route::get('/{service}', 'show')->name('show')->whereUuid('service');
    });
});

Route::prefix('asset_holders')->name('asset_holders.')->middleware('permission:core.asset.holder.view')->controller(AssetHolderController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/asset/{asset}', 'asset')->name('asset')->whereUuid('asset');
    Route::get('/person/{kind}/{id}', 'person')->name('person')->whereIn('kind', ['party', 'member'])->whereUuid('id');
    Route::get('/{assignment}/paper', 'paper')->name('paper')->whereUuid('assignment');

    Route::middleware('permission:core.asset.holder.manage')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{assignment}/back', 'backForm')->name('back_form')->whereUuid('assignment');
        Route::post('/{assignment}/back', 'back')->name('back')->whereUuid('assignment');
    });
});
