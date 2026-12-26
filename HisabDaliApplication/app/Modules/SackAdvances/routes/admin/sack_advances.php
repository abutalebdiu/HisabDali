<?php

// M61.04 Which lenders may give advances against sacks, at which storage (/admin/sack_advances). Added by hand (batch 37). Loaded by routes/admin.php inside its
// group. Super, operations and support look; only super writes (admin.sack_advance.update), and AdvancePermits asks that again.

use App\Modules\SackAdvances\Controllers\SackAdvancePermitController;
use Illuminate\Support\Facades\Route;

Route::prefix('sack_advances')->name('sack_advances.')->controller(SackAdvancePermitController::class)->group(function () {
    Route::middleware('permission:admin.sack_advance.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{business}', 'show')->whereUuid('business')->name('show');
    });
    Route::middleware('permission:admin.sack_advance.update')->group(function () {
        Route::post('/platform', 'openPlatform')->name('platform');
        Route::post('/{business}', 'open')->whereUuid('business')->name('open');
        Route::post('/permits/{permit}/shut', 'shut')->whereUuid('permit')->name('shut');
    });
});
