<?php

// M27.04 Questions of farmers, for the experts, and their rules. Added by hand (batch 25). Loaded by routes/admin.php inside its
// group: URL /admin/farm_cases, route names admin.farm_cases.*; the rules need admin.settings.update.

use App\Modules\FarmCases\Controllers\AdminCaseController;
use Illuminate\Support\Facades\Route;

Route::prefix('farm_cases')->name('farm_cases.')->controller(AdminCaseController::class)->whereUuid(['case', 'photo'])->group(function () {
    Route::middleware('permission:admin.farm_case.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/settings', 'settings')->name('settings');
        Route::get('/{case}', 'show')->name('show');
        Route::get('/{case}/photos/{photo}', 'photo')->name('photo')->middleware('throttle:240,1,farm-case-photos');
    });
    Route::put('/settings', 'saveSettings')->name('settings.save')->middleware('permission:admin.settings.update');
    Route::middleware('permission:admin.farm_case.answer')->group(function () {
        Route::post('/{case}/take', 'take')->name('take');
        Route::post('/{case}/speak', 'speak')->name('speak');
        Route::post('/{case}/hand', 'hand')->name('hand');
    });
});
