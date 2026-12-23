<?php

// M43.03 The work of a laundry (/panel/laundry_work). Added by hand (batch 27). Loaded by routes/panel.php inside its group.
// Only while M43 is on for the business.

use App\Modules\LaundryWork\Controllers\LaundryHandoverController;
use App\Modules\LaundryWork\Controllers\LaundryStepController;
use App\Modules\LaundryWork\Controllers\LaundryWorkController;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:M43', 'permission:service.laundry.order.view'])->prefix('laundry_work')->name('laundry_work.')->group(function () {
    Route::get('/', [LaundryWorkController::class, 'index'])->name('index');
    Route::get('/print', [LaundryWorkController::class, 'print'])->name('print');
    Route::get('/uncollected', [LaundryWorkController::class, 'uncollected'])->name('uncollected');
    Route::get('/report', [LaundryWorkController::class, 'report'])->name('report');
    Route::get('/orders/{order}', [LaundryStepController::class, 'show'])->name('show')->whereUuid('order');

    Route::middleware('permission:service.laundry.price.manage')->group(function () {
        Route::get('/settings', [LaundryWorkController::class, 'settings'])->name('settings');
        Route::put('/settings', [LaundryWorkController::class, 'saveSettings'])->name('settings.save');
    });

    Route::middleware('permission:service.laundry.work.manage')->group(function () {
        Route::get('/scan', [LaundryStepController::class, 'scan'])->name('scan');
        Route::post('/scan', [LaundryStepController::class, 'scanned'])->name('scanned');
        Route::post('/orders/{order}/step', [LaundryStepController::class, 'step'])->name('step')->whereUuid('order');
        Route::post('/orders/{order}/pieces', [LaundryStepController::class, 'pieces'])->name('pieces')->whereUuid('order');
        Route::post('/orders/{order}/undo', [LaundryStepController::class, 'undo'])->name('undo')->whereUuid('order');
        Route::get('/orders/{order}/give', [LaundryHandoverController::class, 'create'])->name('give')->whereUuid('order');
        Route::post('/orders/{order}/give', [LaundryHandoverController::class, 'store'])->name('give.store')->whereUuid('order');
    });
});
