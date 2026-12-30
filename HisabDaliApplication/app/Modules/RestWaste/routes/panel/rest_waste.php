<?php

// M82.04 Food that was not sold (/panel/rest_waste, names panel.rest_waste.*). Loaded by routes/panel.php inside its group. Only while M82 is on. Added by hand (batch 46).

use App\Modules\RestWaste\Controllers\RestWasteController;
use Illuminate\Support\Facades\Route;

Route::prefix('rest_waste')->name('rest_waste.')->middleware('module:M82')->whereUuid('waste')->group(function () {
    Route::middleware('permission:service.restaurant.market.view,service.restaurant.market.record')->group(function () {
        Route::get('/', [RestWasteController::class, 'index'])->name('index');
        Route::get('/report', [RestWasteController::class, 'report'])->name('report');
    });

    Route::middleware('permission:service.restaurant.market.record')->group(function () {
        Route::get('/create', [RestWasteController::class, 'create'])->name('create');
        Route::post('/', [RestWasteController::class, 'store'])->name('store');
        Route::post('/{waste}/undo', [RestWasteController::class, 'undo'])->name('undo');
    });
});
