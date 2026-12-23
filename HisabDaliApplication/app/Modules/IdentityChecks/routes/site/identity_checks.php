<?php

// M80.13 The verified mark, the person's side. Added by hand (batch 22). Loaded by routes/site.php (Modules::routeFiles('site')): only for
// whoever is signed in, and only about themselves. No address gives a picture back: those are for the admins who decide.

use App\Modules\IdentityChecks\Controllers\IdentityController;
use App\Modules\IdentityChecks\Support\IdentitySettings;
use Illuminate\Support\Facades\Route;

Route::prefix('account/verify')->name('account.verify')->middleware('auth')->controller(IdentityController::class)->group(function () {
    Route::get('/', 'show');
    Route::middleware('throttle:'.(int) IdentitySettings::get('send_per_minute').',1,identity')->group(function () {
        Route::post('/', 'store')->name('.send')->middleware('mobile.proved');
        Route::delete('/', 'takeBack')->name('.take_back');
    });
});
