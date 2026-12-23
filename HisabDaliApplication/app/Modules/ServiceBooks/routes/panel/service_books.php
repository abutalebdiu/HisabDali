<?php

// M81.11 Income and dues of a provider, job cards and the books. Added by hand (batch 23). Loaded by routes/panel.php inside its group:
// URL /panel/service_money and /panel/service_jobs, route names panel.service_money.* and panel.service_jobs.*; needs M81 on.

use App\Modules\ServiceBooks\Controllers\JobCardController;
use App\Modules\ServiceBooks\Controllers\ServiceMoneyController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M81')->group(function () {
    Route::prefix('service_money')->name('service_money.')->controller(ServiceMoneyController::class)->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:commerce.service.money.view');
        Route::get('/print', 'paper')->name('print')->middleware('permission:commerce.service.money.view');
        Route::put('/settings', 'settings')->name('settings')->middleware('permission:core.business.settings.update');
    });

    Route::prefix('service_jobs')->name('service_jobs.')->controller(JobCardController::class)->where(['number' => 'SB-[0-9]{6}-[0-9]{4,6}'])->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:commerce.service.money.view');
        Route::post('/{number}/again', 'again')->name('again')->middleware(['permission:commerce.service.bill.take', 'throttle:20,1']);
        Route::post('/{number}/expense', 'expense')->name('expense')->middleware('permission:core.ledger.expense.create');
    });
});
