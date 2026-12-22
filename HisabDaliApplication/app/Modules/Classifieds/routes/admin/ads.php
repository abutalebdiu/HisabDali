<?php

// M80.02 Personal ads at HisabDali. Added by hand (batch 19). Loaded by routes/admin.php inside its group: URL /admin/ads, route names
// admin.ads.*; the rules and limits need admin.settings.update.

use App\Modules\Classifieds\Controllers\AdminAdController;
use Illuminate\Support\Facades\Route;

Route::prefix('ads')->name('ads.')->controller(AdminAdController::class)->whereUuid('ad')->group(function () {
    Route::middleware('permission:admin.ad.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/settings', 'settings')->name('settings');
        Route::get('/{ad}', 'show')->name('show');
        Route::get('/{ad}/photos/{photo}/{size}', 'photo')->name('photo')->whereUuid('photo')->whereIn('size', ['big', 'small']);
    });
    Route::put('/settings', 'saveSettings')->name('settings.save')->middleware('permission:admin.settings.update');
    Route::post('/{ad}/take-down', 'takeDown')->name('take_down')->middleware('permission:admin.ad.update');
});
