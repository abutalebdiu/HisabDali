<?php

// M77.03 May diagnostic centres reckon money for referring doctors (/admin/referral_fees). Added by hand (batch 45). Loaded by routes/admin.php inside its group.
// Super, operations and support look; only super writes (admin.referral_fee.update), and ReferralGates asks that again.

use App\Modules\DiagReferrers\Controllers\ReferralGateController;
use Illuminate\Support\Facades\Route;

Route::prefix('referral_fees')->name('referral_fees.')->controller(ReferralGateController::class)->group(function () {
    Route::get('/', 'index')->middleware('permission:admin.referral_fee.view')->name('index');
    Route::middleware('permission:admin.referral_fee.update')->group(function () {
        Route::post('/', 'open')->name('open');
        Route::post('/{gate}/shut', 'shut')->whereUuid('gate')->name('shut');
    });
});
