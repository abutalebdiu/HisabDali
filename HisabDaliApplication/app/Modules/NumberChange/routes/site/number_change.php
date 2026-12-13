<?php

// M01.06 Mobile number change and recycled-SIM protection: personal pages. Written by hand.
// NOT LOADED YET: routes/site.php must load module route files, e.g.
//     foreach (\App\Support\Modules::routeFiles('site') as $file) { require $file; }
// (see the SHARED CHANGES of this batch). Web middleware (session, CSRF, language) only.
//
//   /account/mobile            change number, signed in (account.mobile.*)
//   /account-recovery          public help: recovery, number release, password after approval (account_recovery.*)

use App\Modules\NumberChange\Controllers\MobileChangeController;
use App\Modules\NumberChange\Controllers\RecoveryController;
use Illuminate\Support\Facades\Route;

Route::prefix('account/mobile')->name('account.mobile.')->middleware('auth')
    ->controller(MobileChangeController::class)
    ->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::post('/code', 'code')->middleware('throttle:10,1')->name('code');
        Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
        Route::delete('/{securityRequest}', 'cancel')->whereUuid('securityRequest')->name('cancel');
    });

Route::prefix('account-recovery')->name('account_recovery.')->middleware('guest')
    ->controller(RecoveryController::class)
    ->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/code', 'code')->middleware('throttle:10,1')->name('code');
        Route::post('/recover', 'recover')->middleware('throttle:10,1')->name('recover');
        Route::post('/release', 'release')->middleware('throttle:10,1')->name('release');
        Route::post('/password', 'password')->middleware('throttle:10,1')->name('password');
    });
