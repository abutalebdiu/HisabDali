<?php

// M38.06 A driver's own account with a business that opened it. Added by hand (batch 24). Loaded by routes/site.php
// (Modules::routeFiles('site')): only for whoever is signed in; whose account it is is asked at every step (DriverViews::find).

use App\Modules\DriverLedger\Controllers\MyDriverAccountController;
use Illuminate\Support\Facades\Route;

Route::prefix('account/driver_accounts')->name('account.driver_accounts.')->middleware('auth')->controller(MyDriverAccountController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{view}', 'show')->name('show')->whereUuid('view')->middleware('throttle:60,1,driver-account');

    Route::middleware('throttle:20,1,driver-account-write')->group(function () {
        Route::post('/{view}/answer', 'answer')->name('answer')->whereUuid('view')->middleware('mobile.proved');
        Route::post('/{view}/end', 'end')->name('end')->whereUuid('view');
        Route::post('/{view}/notes', 'note')->name('note')->whereUuid('view');
        Route::post('/{view}/notes/{note}/close', 'closeNote')->name('note.close')->whereUuid(['view', 'note']);
    });
});
