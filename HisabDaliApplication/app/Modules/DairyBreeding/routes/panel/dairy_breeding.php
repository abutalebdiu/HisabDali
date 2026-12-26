<?php

// M58.03 Breeding of cows (/panel/dairy_breeding). Added by hand (batch 35). Loaded by routes/panel.php inside its group.

use App\Modules\DairyBreeding\Controllers\DairyBreedingController;
use Illuminate\Support\Facades\Route;

Route::prefix('dairy_breeding')->name('dairy_breeding.')->controller(DairyBreedingController::class)->middleware(['module:M58', 'permission:agri.livestock.unit.view'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{cow}', 'show')->name('show')->whereUuid('cow');
    Route::post('/{cow}/undo', 'undo')->name('undo')->whereUuid('cow')->middleware('permission:agri.livestock.record.cancel');

    Route::middleware('permission:agri.livestock.record.create')->group(function () {
        Route::get('/{cow}/{step}', 'create')->name('create')->whereUuid('cow')->whereIn('step', ['heat', 'serve', 'known', 'check', 'days', 'dry', 'calve', 'lost']);
        Route::post('/{cow}/{step}', 'store')->name('store')->whereUuid('cow')->whereIn('step', ['heat', 'serve', 'known', 'check', 'days', 'dry', 'calve', 'lost']);
    });
});
