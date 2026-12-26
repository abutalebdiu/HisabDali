<?php

// M58.01 Cows (/panel/dairy_cows, route names panel.dairy_cows.*). Generated with hisab:crud, changed by hand (batch 35):
// a dairy farm uses the rights of the animals (agri.livestock.*). Loaded by routes/panel.php inside its group. Only while M58 is on.

use App\Modules\DairyCows\Controllers\DairyCowController;
use App\Modules\DairyCows\Controllers\DairyCowLeaveController;
use App\Modules\DairyCows\Controllers\DairyCowPhotoController;
use Illuminate\Support\Facades\Route;

Route::prefix('dairy_cows')->name('dairy_cows.')->middleware(['module:M58', 'permission:agri.livestock.unit.view'])->group(function () {
    Route::controller(DairyCowController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/print', 'paper')->name('print');
        Route::get('/export', 'export')->name('export');

        Route::middleware('permission:agri.livestock.unit.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/calf', 'createCalf')->name('calf');
            Route::post('/calf', 'storeCalf')->name('calf.store');
            Route::get('/settings', 'settings')->name('settings');
            Route::put('/settings', 'saveSettings')->name('settings.save');
            Route::get('/{cow}/edit', 'edit')->name('edit')->whereUuid('cow');
            Route::put('/{cow}', 'update')->name('update')->whereUuid('cow');
            Route::post('/{cow}/milk', 'milk')->name('milk')->whereUuid('cow');
            Route::post('/{cow}/remove', 'remove')->name('remove')->whereUuid('cow');
        });

        Route::get('/{cow}', 'show')->name('show')->whereUuid('cow');
        Route::get('/{cow}/card', 'card')->name('card')->whereUuid('cow');
    });

    // Which way she left decides which right is needed: the controller asks for it.
    Route::controller(DairyCowLeaveController::class)->whereUuid('cow')->group(function () {
        Route::get('/{cow}/leave', 'create')->name('leave');
        Route::post('/{cow}/leave', 'store')->name('leave.store');
        Route::post('/{cow}/back', 'back')->name('back');
    });

    Route::controller(DairyCowPhotoController::class)->whereUuid(['cow', 'photo'])->group(function () {
        Route::get('/{cow}/photos/{photo}', 'show')->name('photos.show');
        Route::middleware('permission:agri.livestock.unit.manage')->group(function () {
            Route::post('/{cow}/photos', 'store')->name('photos.store');
            Route::post('/{cow}/photos/{photo}/first', 'first')->name('photos.first');
            Route::post('/{cow}/photos/remove', 'remove')->name('photos.remove');
        });
    });
});
