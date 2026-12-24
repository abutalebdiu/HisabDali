<?php

// M52.04 Money lent and borrowed at home (/panel/home_lending, names panel.home_lending.*), simple pages over the loans of M13.05.
// Loaded by routes/panel.php inside its group. Added by hand (batch 32).

use App\Modules\HomeLending\Controllers\HomeLendingController;
use Illuminate\Support\Facades\Route;

Route::prefix('home_lending')->name('home_lending.')->middleware(['module:M52', 'permission:home.personal.lending.view'])->whereUuid(['loan', 'voucher'])->controller(HomeLendingController::class)->group(function () {
    Route::get('/', 'index')->name('index');

    Route::middleware('permission:home.personal.lending.manage')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/{loan}/back', 'back')->name('back');
        Route::post('/{loan}/day', 'day')->name('day');
        Route::post('/{loan}/let_off', 'letOff')->name('let_off');
        Route::post('/{loan}/entries/{voucher}/undo', 'undo')->name('undo');
    });

    Route::get('/{loan}', 'show')->name('show');
});
