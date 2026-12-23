<?php

// M27.04 Questions to a farm expert. Added by hand (batch 25). Loaded by routes/panel.php inside its group: /panel/farm_cases, only
// while M27 is on for the business. The model is looked up in the open business only.

use App\Modules\FarmCases\Controllers\FarmCaseController;
use Illuminate\Support\Facades\Route;

Route::prefix('farm_cases')->name('farm_cases.')->controller(FarmCaseController::class)->middleware('module:M27')->whereUuid(['farmCase', 'photo'])->group(function () {
    Route::middleware('permission:agri.advice.case.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{farmCase}', 'show')->name('show');
        Route::get('/{farmCase}/photos/{photo}', 'photo')->name('photo')->middleware('throttle:240,1,farm-case-photos');
    });
    Route::middleware('permission:agri.advice.case.create')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store')->middleware('throttle:10,1,farm-cases');
        Route::post('/{farmCase}/reply', 'reply')->name('reply')->middleware('throttle:20,1,farm-case-replies');
        Route::post('/{farmCase}/close', 'close')->name('close');
        Route::post('/{farmCase}/withdraw', 'withdraw')->name('withdraw');
        Route::post('/{farmCase}/outcome', 'outcome')->name('outcome');
    });
});
