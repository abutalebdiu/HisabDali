<?php

// M79.11 Final settlement of somebody who leaves (/panel/staff_leaving), its rules, and papers for employees: experience, still
// working, nothing owed (/panel/staff_certificates). Added by hand (batch 26). Loaded by routes/panel.php inside its group. Only
// while M79 is on for the business.

use App\Modules\StaffLeaving\Controllers\LeavingSettingsController;
use App\Modules\StaffLeaving\Controllers\StaffCertificateController;
use App\Modules\StaffLeaving\Controllers\StaffLeavingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:M79', 'permission:hr.leaving.view'])->group(function () {
    Route::prefix('staff_leaving/settings')->name('staff_leaving.settings')->middleware('permission:core.business.settings.update')->controller(LeavingSettingsController::class)->group(function () {
        Route::get('/', 'edit');
        Route::put('/', 'update')->name('.save');
    });

    Route::prefix('staff_leaving')->name('staff_leaving.')->controller(StaffLeavingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{leaving}', 'show')->name('show')->whereUuid('leaving');
        Route::get('/{leaving}/print', 'paper')->name('print')->whereUuid('leaving');

        Route::middleware('permission:hr.leaving.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('/{leaving}', 'update')->name('update')->whereUuid('leaving');
            Route::post('/{leaving}/work', 'work')->name('work')->whereUuid('leaving');
            Route::post('/{leaving}/lines', 'add')->name('add')->whereUuid('leaving');
            Route::put('/{leaving}/lines/{line}', 'change')->name('change')->whereUuid('leaving')->whereUuid('line');
            Route::delete('/{leaving}/lines/{line}', 'remove')->name('remove')->whereUuid('leaving')->whereUuid('line');
            Route::post('/{leaving}/check', 'check')->name('check')->whereUuid('leaving');
            Route::delete('/{leaving}', 'drop')->name('drop')->whereUuid('leaving');
            Route::post('/{leaving}/things/{assignment}', 'back')->name('back')->whereUuid('leaving')->whereUuid('assignment')->middleware('permission:core.asset.holder.manage');
        });

        Route::middleware('permission:hr.leaving.approve')->group(function () {
            Route::post('/{leaving}/approve', 'approve')->name('approve')->whereUuid('leaving');
            Route::post('/{leaving}/pay', 'pay')->name('pay')->whereUuid('leaving');
            Route::post('/{leaving}/reverse', 'reverse')->name('reverse')->whereUuid('leaving');
        });
    });

    Route::prefix('staff_certificates')->name('staff_certificates.')->controller(StaffCertificateController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{certificate}', 'show')->name('show')->whereUuid('certificate');
        Route::get('/{certificate}/print', 'paper')->name('print')->whereUuid('certificate');

        Route::middleware('permission:hr.leaving.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{certificate}/edit', 'edit')->name('edit')->whereUuid('certificate');
            Route::put('/{certificate}', 'update')->name('update')->whereUuid('certificate');
            Route::post('/{certificate}/give', 'give')->name('give')->whereUuid('certificate');
            Route::post('/{certificate}/cancel', 'cancel')->name('cancel')->whereUuid('certificate');
        });
    });
});
