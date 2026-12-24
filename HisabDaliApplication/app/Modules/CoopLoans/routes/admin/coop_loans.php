<?php

// M49.03 Which associations may lend to their members (/admin/coop_loans). Added by hand (batch 30). Loaded by routes/admin.php inside its
// group. Super, operations and support look; only super writes (admin.coop_loan.update), and LoanPermits asks that again.

use App\Modules\CoopLoans\Controllers\CoopLoanPermitController;
use Illuminate\Support\Facades\Route;

Route::prefix('coop_loans')->name('coop_loans.')->controller(CoopLoanPermitController::class)->group(function () {
    Route::middleware('permission:admin.coop_loan.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{business}', 'show')->whereUuid('business')->name('show');
    });
    Route::middleware('permission:admin.coop_loan.update')->group(function () {
        Route::post('/platform', 'openPlatform')->name('platform');
        Route::post('/{business}', 'open')->whereUuid('business')->name('open');
        Route::post('/permits/{permit}/shut', 'shut')->whereUuid('permit')->name('shut');
    });
});
