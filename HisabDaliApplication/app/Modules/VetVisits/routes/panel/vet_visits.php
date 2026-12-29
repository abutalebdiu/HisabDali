<?php

// M78.02, M78.04 Visits of a vet clinic and their bills (/panel/vet_visits, names panel.vet_visits.*). Written by hand (batch 45): the pages are a process.
// A bill is an ordinary sale, so it also asks for the common key core.sales.sale.create. Taking back a visit that has begun asks for health.vet.fee.manage (controller).

use App\Modules\VetVisits\Controllers\VetBillController;
use App\Modules\VetVisits\Controllers\VetVisitController;
use Illuminate\Support\Facades\Route;

Route::prefix('vet_visits')->name('vet_visits.')->middleware(['module:M78', 'permission:health.vet.visit.view'])->group(function () {
    Route::get('/', [VetVisitController::class, 'index'])->name('index');
    Route::get('/coming', [VetVisitController::class, 'coming'])->name('coming');
    Route::get('/bills', [VetBillController::class, 'index'])->name('bills');

    Route::middleware('permission:health.vet.visit.record')->group(function () {
        Route::get('/create', [VetVisitController::class, 'create'])->name('create');
        Route::post('/', [VetVisitController::class, 'store'])->name('store');
        Route::get('/{vetVisit}/edit', [VetVisitController::class, 'edit'])->name('edit')->whereUuid('vetVisit');
        Route::put('/{vetVisit}', [VetVisitController::class, 'update'])->name('update')->whereUuid('vetVisit');
        Route::post('/{vetVisit}/step', [VetVisitController::class, 'step'])->name('step')->whereUuid('vetVisit');
        Route::post('/{vetVisit}/free', [VetVisitController::class, 'free'])->name('free')->whereUuid('vetVisit');
        Route::post('/{vetVisit}/cancel', [VetVisitController::class, 'cancel'])->name('cancel')->whereUuid('vetVisit');

        Route::middleware('permission:core.sales.sale.create')->group(function () {
            Route::get('/{vetVisit}/bill', [VetBillController::class, 'create'])->name('bill')->whereUuid('vetVisit');
            Route::post('/{vetVisit}/bill', [VetBillController::class, 'store'])->name('bill.store')->whereUuid('vetVisit');
        });
    });

    Route::middleware('permission:health.vet.fee.manage')->group(function () {
        Route::get('/settings', [VetVisitController::class, 'settings'])->name('settings');
        Route::put('/settings', [VetVisitController::class, 'saveSettings'])->name('settings.save');
    });

    Route::get('/{vetVisit}', [VetVisitController::class, 'show'])->name('show')->whereUuid('vetVisit');
    Route::get('/{vetVisit}/paper', [VetVisitController::class, 'paper'])->name('paper')->whereUuid('vetVisit');
});
