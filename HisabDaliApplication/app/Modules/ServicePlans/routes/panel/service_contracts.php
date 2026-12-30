<?php

// M81.16 Yearly contracts, for the provider. Added by hand (batch 48). Loaded by routes/panel.php inside its group: URL
// /panel/service_contracts, route names panel.service_contracts.*; needs M81 on.

use App\Modules\ServicePlans\Controllers\ProviderContractController;
use Illuminate\Support\Facades\Route;

Route::prefix('service_contracts')->name('service_contracts.')->middleware('module:M81')->controller(ProviderContractController::class)->where(['number' => 'SC-[0-9]{6}-[0-9]{4,6}'])->whereUuid('payment')->group(function () {
    Route::middleware('permission:commerce.service.plan.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{number}', 'show')->name('show');
        Route::get('/{number}/print', 'print')->name('print');
        Route::get('/{number}/payments/{payment}', 'receipt')->name('receipt');
    });
    Route::middleware('permission:commerce.service.plan.manage')->group(function () {
        Route::post('/{number}/accept', 'accept')->name('accept');
        Route::post('/{number}/refuse', 'refuse')->name('refuse');
        Route::post('/{number}/payments', 'take')->name('take');
        Route::post('/{number}/payments/{payment}/undo', 'undo')->name('undo');
        Route::post('/{number}/end', 'end')->name('end');
        Route::post('/{number}/back', 'back')->name('back');
        Route::post('/{number}/give', 'give')->name('give');
        Route::post('/{number}/undo_back', 'undoBack')->name('undo_back');
    });
});
