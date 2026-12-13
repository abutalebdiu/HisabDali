<?php

// M25.06 Phones for support: lock, unlock or wipe one phone a person reports
// lost (added by hand, batch 8).
// Loaded by routes/admin.php inside its group: URL /admin/devices, route names
// admin.devices.*. Viewing: admin.user.view. Changing: admin.user.update
// (the same keys as PG-D04 users; no new key).

use App\Modules\AccountSecurity\Controllers\Admin\DeviceAdminController;
use Illuminate\Support\Facades\Route;

Route::controller(DeviceAdminController::class)->prefix('devices')->name('devices.')->group(function () {
    Route::get('/', 'index')->middleware('permission:admin.user.view')->name('index');
    Route::post('/{device}/lock', 'lock')->whereUuid('device')->middleware(['permission:admin.user.update', 'throttle:20,1'])->name('lock');
    Route::post('/{device}/unlock', 'unlock')->whereUuid('device')->middleware(['permission:admin.user.update', 'throttle:20,1'])->name('unlock');
    Route::post('/{device}/wipe', 'wipe')->whereUuid('device')->middleware(['permission:admin.user.update', 'throttle:20,1'])->name('wipe');
});
