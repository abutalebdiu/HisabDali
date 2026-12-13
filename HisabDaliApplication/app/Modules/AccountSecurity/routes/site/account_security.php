<?php

// M01.05 Devices, sessions and account delete, on the website's account area.
// Added by hand (the generator's routes/panel/devices.php was moved here: a
// person may have no business, so these pages are not in the business panel).
// NOT LOADED until routes/site.php loads module route files
// (Modules::routeFiles('site'), see the build report). Gives:
//   /account/devices                     account.devices.index        (signed in)
//   /account/devices/{device}/sign-out   account.devices.sign_out     (signed in)
//   /account/devices/sign-out-others     account.devices.sign_out_others
//   /account/delete                      account.deletion.show        (signed in, or the public page PG-W22)
//   /account/delete/code                 account.deletion.code        (OTP stand-in)
//   /account/delete  POST / DELETE       account.deletion.store / account.deletion.cancel (cancel: signed in)

use App\Modules\AccountSecurity\Controllers\AccountDeletionController;
use App\Modules\AccountSecurity\Controllers\DeviceController;
use Illuminate\Support\Facades\Route;

Route::prefix('account')->name('account.')->group(function () {
    Route::middleware('auth')->controller(DeviceController::class)->prefix('devices')->name('devices.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/sign-out-others', 'signOutOthers')->middleware('throttle:10,1')->name('sign_out_others');
        Route::post('/{device}/sign-out', 'signOut')->whereUuid('device')->middleware('throttle:20,1')->name('sign_out');
    });

    Route::controller(AccountDeletionController::class)->prefix('delete')->name('deletion.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/code', 'code')->middleware('throttle:10,1')->name('code');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::delete('/', 'cancel')->middleware('auth')->name('cancel');
    });
});
