<?php

// M59.01 The animals of a fattening farm (/panel/fat_cattle, panel.fat_cattle.*) and buying them (/panel/fat_buys, panel.fat_buys.*).
// Loaded by routes/panel.php inside its group. Only while M59 is on. Added by hand (batch 36).

use App\Modules\FatCattle\Controllers\FatBuyController;
use App\Modules\FatCattle\Controllers\FatCattleController;
use App\Modules\FatCattle\Controllers\FatLeaveController;
use App\Modules\FatCattle\Controllers\FatPhotoController;
use Illuminate\Support\Facades\Route;

Route::prefix('fat_cattle')->name('fat_cattle.')->middleware(['module:M59', 'permission:agri.livestock.unit.view'])->group(function () {
    Route::controller(FatCattleController::class)->whereUuid('animal')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/print', 'paper')->name('print');
        Route::get('/export', 'export')->name('export');

        Route::middleware('permission:agri.livestock.unit.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/settings', 'settings')->name('settings');
            Route::put('/settings', 'saveSettings')->name('settings.save');
            Route::get('/{animal}/edit', 'edit')->name('edit');
            Route::put('/{animal}', 'update')->name('update');
            Route::post('/{animal}/remove', 'remove')->name('remove');
        });

        Route::get('/{animal}', 'show')->name('show');
    });

    // Which way it left decides which right is needed: the controller asks for it.
    Route::controller(FatLeaveController::class)->whereUuid('animal')->group(function () {
        Route::get('/{animal}/leave', 'create')->name('leave');
        Route::post('/{animal}/leave', 'store')->name('leave.store');
        Route::post('/{animal}/back', 'back')->name('back');
    });

    Route::controller(FatPhotoController::class)->whereUuid(['animal', 'photo'])->group(function () {
        Route::get('/{animal}/photos/{photo}', 'show')->name('photos.show');
        Route::middleware('permission:agri.livestock.unit.manage')->group(function () {
            Route::post('/{animal}/photos', 'store')->name('photos.store');
            Route::post('/{animal}/photos/{photo}/first', 'first')->name('photos.first');
            Route::post('/{animal}/photos/remove', 'remove')->name('photos.remove');
        });
    });
});

Route::prefix('fat_buys')->name('fat_buys.')->middleware(['module:M59', 'permission:agri.livestock.money.create,agri.livestock.profit.view'])->controller(FatBuyController::class)->whereUuid('buy')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/print', 'paper')->name('print');
    Route::get('/export', 'export')->name('export')->middleware('permission:core.report.report.export');

    // A purchase puts animals on the list and money in the books.
    Route::middleware(['permission:agri.livestock.money.create', 'permission:agri.livestock.unit.manage'])->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
    });

    Route::get('/{buy}', 'show')->name('show');
    Route::post('/{buy}/undo', 'undo')->name('undo')->middleware(['permission:agri.livestock.money.reverse', 'permission:agri.livestock.unit.manage']);
});
