<?php

// M20.01 Complaints at HisabDali. Added by hand (batch 15). Loaded by routes/admin.php inside its group: URL /admin/complaints,
// route names admin.complaints.*; the time limits need admin.settings.update.

use App\Modules\Complaints\Controllers\AdminComplaintController;
use Illuminate\Support\Facades\Route;

Route::prefix('complaints')->name('complaints.')->controller(AdminComplaintController::class)->where(['complaint' => 'CT-[0-9]{2}-[0-9]{6,10}'])->group(function () {
    Route::middleware('permission:admin.complaint.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/settings', 'settings')->name('settings');
        Route::get('/{complaint}', 'show')->name('show');
        Route::get('/{complaint}/photos/{photo}', 'photo')->name('photo')->whereUuid('photo');
    });
    Route::put('/settings', 'saveSettings')->name('settings.save')->middleware('permission:admin.settings.update');
    Route::middleware('permission:admin.complaint.answer')->group(function () {
        Route::post('/{complaint}/take', 'take')->name('take');
        Route::post('/{complaint}/write', 'write')->name('write');
        Route::post('/{complaint}/decide', 'decide')->name('decide');
        Route::post('/{complaint}/reopen', 'reopen')->name('reopen');
    });
});
