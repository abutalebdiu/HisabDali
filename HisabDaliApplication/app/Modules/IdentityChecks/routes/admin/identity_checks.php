<?php

// M80.13 Looking at NID and face. Added by hand (batch 22). Loaded by routes/admin.php inside its group: URL /admin/identity_checks,
// route names admin.identity_checks.*. Everything only for whoever may decide; each look is in the change log.

use App\Modules\IdentityChecks\Controllers\IdentityCheckController;
use Illuminate\Support\Facades\Route;

Route::prefix('identity_checks')->name('identity_checks.')->controller(IdentityCheckController::class)->middleware('permission:admin.identity.review')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/settings', 'settings')->name('settings');
    Route::put('/settings', 'saveSettings')->name('settings.save')->middleware('permission:admin.settings.update');
    Route::prefix('{check}')->whereUuid('check')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/papers/{kind}', 'paper')->name('paper')->whereIn('kind', ['front', 'back', 'selfie']);
        Route::post('/verify', 'verify')->name('verify')->middleware('throttle:20,1');
        Route::post('/refuse', 'refuse')->name('refuse');
        Route::post('/end', 'end')->name('end');
    });
});
