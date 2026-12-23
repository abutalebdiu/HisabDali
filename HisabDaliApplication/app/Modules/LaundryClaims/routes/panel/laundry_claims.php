<?php

// M43.05 Clothes that cannot be found or were spoilt (/panel/laundry_claims). Added by hand (batch 27). Loaded by routes/panel.php
// inside its group: names panel.laundry_claims.*. Only while M43 is on for the business.
//
//   route('panel.laundry_claims.create', ['piece' => $piece])   for one piece (?line=… for clothes by weight)

use App\Modules\LaundryClaims\Controllers\LaundryClaimController;
use App\Modules\LaundryClaims\Controllers\LaundryClaimDecisionController;
use Illuminate\Support\Facades\Route;

Route::prefix('laundry_claims')->name('laundry_claims.')->middleware(['module:M43', 'permission:service.laundry.claim.view'])->group(function () {
    Route::get('/', [LaundryClaimController::class, 'index'])->name('index');
    // Writing down what happened is no decision: whoever does the work may, too (checked in the controller).
    Route::get('/create', [LaundryClaimController::class, 'create'])->name('create');
    Route::post('/', [LaundryClaimController::class, 'store'])->name('store');
    Route::get('/report', [LaundryClaimController::class, 'report'])->name('report');

    Route::middleware('permission:service.laundry.claim.manage')->group(function () {
        Route::get('/rules', [LaundryClaimDecisionController::class, 'rules'])->name('rules');
        Route::put('/rules', [LaundryClaimDecisionController::class, 'saveRules'])->name('rules.save');
        Route::post('/{claim}/agree', [LaundryClaimDecisionController::class, 'agree'])->name('agree')->whereUuid('claim');
        Route::post('/{claim}/pay', [LaundryClaimDecisionController::class, 'pay'])->name('pay')->whereUuid('claim');
        Route::post('/{claim}/refuse', [LaundryClaimDecisionController::class, 'refuse'])->name('refuse')->whereUuid('claim');
        Route::post('/{claim}/found', [LaundryClaimDecisionController::class, 'found'])->name('found')->whereUuid('claim');
        Route::post('/{claim}/reopen', [LaundryClaimDecisionController::class, 'reopen'])->name('reopen')->whereUuid('claim');
        Route::post('/payments/{payment}/back', [LaundryClaimDecisionController::class, 'takeBack'])->name('payments.back')->whereUuid('payment');
    });

    Route::get('/{claim}', [LaundryClaimController::class, 'show'])->name('show')->whereUuid('claim');
    Route::get('/{claim}/photo', [LaundryClaimController::class, 'photo'])->name('photo')->whereUuid('claim');
});
