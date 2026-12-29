<?php

// M78.03 Vaccines of a vet clinic: given, the next days, the card for the owner, the sale of one that was given, the SMS before the day.
// Loaded by routes/panel.php inside its group: URL /panel/vet_vaccines and /panel/vet_sms. Only while M78 is on. Written by hand (batch 45).

use App\Modules\VetVaccines\Controllers\VetSmsController;
use App\Modules\VetVaccines\Controllers\VetVaccineController;
use Illuminate\Support\Facades\Route;

Route::prefix('vet_vaccines')->name('vet_vaccines.')->controller(VetVaccineController::class)->middleware('module:M78')->group(function () {
    Route::middleware('permission:health.vet.vaccine.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/card/{animal}', 'card')->name('card')->whereUuid('animal');
        Route::get('/{vaccine}', 'show')->name('show')->whereUuid('vaccine');
    });

    Route::middleware('permission:health.vet.vaccine.record')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::delete('/{vaccine}', 'undo')->name('undo')->whereUuid('vaccine');
        Route::post('/{vaccine}/move', 'move')->name('move')->whereUuid('vaccine');
        Route::post('/{vaccine}/drop', 'drop')->name('drop')->whereUuid('vaccine');
        Route::post('/{vaccine}/restore', 'restore')->name('restore')->whereUuid('vaccine');
        // The sale is a common one: its key is asked too.
        Route::get('/{vaccine}/sell', 'sell')->name('sell')->whereUuid('vaccine')->middleware('permission:core.sales.sale.create');
        Route::post('/{vaccine}/sell', 'saveSale')->name('sell.store')->whereUuid('vaccine')->middleware('permission:core.sales.sale.create');
    });
});

Route::prefix('vet_sms')->name('vet_sms.')->controller(VetSmsController::class)->middleware('module:M78')->group(function () {
    Route::post('/consent/{party}', 'consent')->name('consent')->whereUuid('party')->middleware('permission:health.vet.vaccine.record,health.vet.message.send');

    Route::middleware('permission:health.vet.message.send')->group(function () {
        Route::get('/', 'edit')->name('settings');
        Route::put('/', 'update')->name('settings.save');
        Route::post('/send/{party}', 'send')->name('send')->whereUuid('party');
        Route::post('/told/{party}', 'told')->name('told')->whereUuid('party');
        Route::delete('/told/{party}', 'untold')->name('untold')->whereUuid('party');
    });
});
