<?php

// M26.09 The security test before real money. Added by hand (batch 16). Loaded by routes/admin.php inside its group:
// URL /admin/payment_security, route names admin.payment_security.*. Super and finance look; only super runs the test and signs.

use App\Modules\PaymentSecurity\Controllers\PaymentSecurityController;
use Illuminate\Support\Facades\Route;

Route::prefix('payment_security')->name('payment_security.')->controller(PaymentSecurityController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.payment_security.view');
    Route::get('/{run}', 'show')->whereUuid('run')->name('show')->middleware('permission:admin.payment_security.view');
    Route::middleware('permission:admin.payment_security.update')->group(function () {
        Route::post('/run', 'run')->name('run')->middleware('throttle:6,1');
        Route::post('/signs', 'sign')->name('sign');
        Route::post('/signs/{sign}/withdraw', 'withdraw')->whereUuid('sign')->name('withdraw');
        Route::put('/settings', 'settings')->name('settings');
    });
});
