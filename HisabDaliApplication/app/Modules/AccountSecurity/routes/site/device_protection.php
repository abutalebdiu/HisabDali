<?php

// M25.06 Device protection, lock and wipe (added by hand, batch 8).
// Loaded by routes/site.php (Modules::routeFiles('site')), website area: a
// person removed from every business must still reach these.
//
// Web pages (signed in):
//   /account/device-protection                  account.device_protection.index
//   /account/device-protection/{device}/lock    account.device_protection.lock    (POST)
//   /account/device-protection/{device}/unlock  account.device_protection.unlock  (POST)
//   /account/device-protection/{device}/wipe    account.device_protection.wipe    (POST)
//
// JSON for the phone (SRS M25.06 §10; header X-Device-Uuid = install id):
//   GET  /me/devices                     me.devices.index      signed in
//   GET  /me/devices/current/check       me.devices.check      signed in, or a signed-out phone with X-User-Id
//   POST /me/devices/current/wipe-done   me.devices.wipe_done  as above (204)
//   POST /me/devices/current/integrity   me.devices.integrity  signed in

use App\Modules\AccountSecurity\Controllers\DeviceCheckController;
use App\Modules\AccountSecurity\Controllers\DeviceProtectionController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(DeviceProtectionController::class)->prefix('account/device-protection')->name('account.device_protection.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/{device}/lock', 'lock')->whereUuid('device')->middleware('throttle:20,1')->name('lock');
    Route::post('/{device}/unlock', 'unlock')->whereUuid('device')->middleware('throttle:20,1')->name('unlock');
    Route::post('/{device}/wipe', 'wipe')->whereUuid('device')->middleware('throttle:10,1')->name('wipe');
});

Route::controller(DeviceCheckController::class)->prefix('me/devices')->name('me.devices.')->group(function () {
    Route::get('/', 'index')->middleware('auth')->name('index');
    Route::get('/current/check', 'check')->middleware('throttle:60,1')->name('check');
    Route::post('/current/wipe-done', 'wipeDone')->middleware('throttle:20,1')->name('wipe_done');
    Route::post('/current/integrity', 'integrity')->middleware(['auth', 'throttle:10,1'])->name('integrity');
});
