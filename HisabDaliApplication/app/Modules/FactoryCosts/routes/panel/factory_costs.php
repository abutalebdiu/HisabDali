<?php

// M70.04 Cost by product of a small factory. URL /panel/factory_costs, names panel.factory_costs.*. Loaded by routes/panel.php inside its group. Written by
// hand (batch 42): figures are read from the books and a cost is an ordinary expense. Seeing what a piece costs and writing a bill are two permissions.

use App\Modules\FactoryCosts\Controllers\FactoryCostController;
use Illuminate\Support\Facades\Route;

Route::prefix('factory_costs')->name('factory_costs.')->controller(FactoryCostController::class)->middleware('module:M70')->whereUuid(['item', 'order', 'cost'])->group(function () {
    Route::middleware('permission:commerce.factory.cost.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/costs', 'costs')->name('costs');
        Route::get('/orders/{order}', 'order')->name('order');
        Route::get('/{item}', 'show')->name('show');
    });

    Route::middleware('permission:commerce.factory.cost.record')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/{cost}/undo', 'undo')->name('undo');
        Route::post('/sharing', 'sharing')->name('sharing')->middleware('permission:commerce.factory.cost.view');
    });
});
