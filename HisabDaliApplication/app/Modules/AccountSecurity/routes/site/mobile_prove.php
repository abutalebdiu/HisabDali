<?php

// M01.01 Prove one's own number by a code, for accounts whose number nobody checked yet. Added by hand (batch 19). Loaded by routes/site.php.

use App\Modules\AccountSecurity\Controllers\ProveMobileController;
use Illuminate\Support\Facades\Route;

Route::prefix('account/mobile/prove')->name('mobile.')->middleware('auth')->controller(ProveMobileController::class)->group(function () {
    Route::get('/', 'show')->name('prove');
    Route::post('/code', 'code')->middleware('throttle:10,1')->name('prove.code');
    Route::post('/', 'store')->middleware('throttle:20,1')->name('prove.store');
});
