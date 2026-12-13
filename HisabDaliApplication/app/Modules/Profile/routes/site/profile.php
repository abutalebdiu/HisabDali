<?php

// M01.03 Profile and address, M01.04 Multi-role and role switch. Added by hand.
// Loaded by routes/site.php (Modules::routeFiles('site')): website account area,
// signed in, no business needed (a person may have none yet). Gives:
//   /account/profile                         account.profile.edit / account.profile.update (PUT)
//   /account/profile/photo                   account.profile.photo (GET, own file) / photo_store (POST) / photo_destroy (DELETE)
//   /account/businesses                      account.businesses.index    (PG-A14 / PG-W02)
//   /account/businesses/summary              account.businesses.summary  ("সব ব্যবসা মিলিয়ে", read only)
//   /account/api/me                          account.api.me (GET) / account.api.me_update (PATCH)
//   /account/api/me/attachments              account.api.photo (POST)
//   /account/api/me/businesses               account.api.businesses
//   /account/api/me/businesses/summary       account.api.summary
// The switch itself stays panel.switch (BusinessSwitchController). No permission key:
// own profile only (M01.03 §7); summary figures check core.report.summary.view per business.

use App\Modules\Profile\Controllers\MyBusinessesController;
use App\Modules\Profile\Controllers\ProfileApiController;
use App\Modules\Profile\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('account')->name('account.')->middleware('auth')->group(function () {
    Route::controller(ProfileController::class)->prefix('profile')->name('profile.')->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::put('/', 'update')->middleware('throttle:30,1')->name('update');
        Route::get('/photo', 'photo')->name('photo');
        Route::post('/photo', 'photoStore')->middleware('throttle:10,1')->name('photo_store');
        Route::delete('/photo', 'photoDestroy')->middleware('throttle:10,1')->name('photo_destroy');
    });

    Route::controller(MyBusinessesController::class)->prefix('businesses')->name('businesses.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/summary', 'summary')->middleware('throttle:30,1')->name('summary');
    });

    Route::controller(ProfileApiController::class)->prefix('api/me')->name('api.')->group(function () {
        Route::get('/', 'me')->name('me');
        Route::patch('/', 'update')->middleware('throttle:30,1')->name('me_update');
        Route::post('/attachments', 'photo')->middleware('throttle:10,1')->name('photo');
        Route::get('/businesses', 'businesses')->name('businesses');
        Route::get('/businesses/summary', 'summary')->middleware('throttle:30,1')->name('summary');
    });
});
