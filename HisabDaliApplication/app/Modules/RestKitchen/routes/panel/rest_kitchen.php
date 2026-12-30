<?php

// M82.02 The kitchen (/panel/rest_kitchen, names panel.rest_kitchen.*). Added by hand (batch 46). Loaded by routes/panel.php inside its group. Only while M82
// is on. The waiter brings food too, so "given" is open to who takes orders.

use App\Modules\RestKitchen\Controllers\RestKitchenController;
use Illuminate\Support\Facades\Route;

Route::prefix('rest_kitchen')->name('rest_kitchen.')->middleware('module:M82')->whereUuid('restSlip')->group(function () {
    Route::get('/', [RestKitchenController::class, 'index'])->middleware('permission:service.restaurant.kitchen.record')->name('index');
    Route::post('/{restSlip}', [RestKitchenController::class, 'to'])->middleware('permission:service.restaurant.kitchen.record,service.restaurant.order.record')->name('to');
    Route::get('/{restSlip}/print', [RestKitchenController::class, 'print'])->middleware('permission:service.restaurant.kitchen.record,service.restaurant.order.view')->name('print');
});
