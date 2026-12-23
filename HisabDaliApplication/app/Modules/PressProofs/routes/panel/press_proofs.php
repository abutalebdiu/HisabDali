<?php

// M46.03 Proofs of the jobs of a printing press (/panel/press_proofs, names panel.press_proofs.*). Added by hand (batch 29). Loaded by routes/panel.php
// inside its group. Only while M46 is on for the business.

use App\Modules\PressProofs\Controllers\PressProofController;
use Illuminate\Support\Facades\Route;

Route::prefix('press_proofs')->name('press_proofs.')->middleware(['module:M46', 'permission:service.press.job.view'])->whereUuid(['pressProof', 'pressJob'])->controller(PressProofController::class)->group(function () {
    Route::get('/', 'index')->name('index');

    Route::middleware('permission:service.press.proof.manage')->group(function () {
        Route::post('/jobs/{pressJob}', 'store')->name('store');
        Route::post('/{pressProof}/answer', 'answer')->name('answer');
        Route::post('/{pressProof}/withdraw', 'withdraw')->name('withdraw');
    });
});
