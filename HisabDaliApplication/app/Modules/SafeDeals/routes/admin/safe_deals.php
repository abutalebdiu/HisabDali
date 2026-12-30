<?php

// M80.18 Safe deals: the lawyer's opinion that opens them, the settings, what waits, decisions and money. Added by hand (batch 48). Loaded by
// routes/admin.php inside its group. Every key is asked on its route; that nobody decides about his own deal, SafeDealTroubles and SafeDealMoney ask.

use App\Modules\SafeDeals\Controllers\AdminSafeDealController;
use App\Modules\SafeDeals\Controllers\SafeDealGateController;
use Illuminate\Support\Facades\Route;

Route::prefix('safe_deals')->name('safe_deals.')->group(function () {
    Route::controller(SafeDealGateController::class)->group(function () {
        Route::get('/gate', 'gate')->middleware('permission:admin.safe_deal.view')->name('gate');
        Route::get('/settings', 'settings')->middleware('permission:admin.safe_deal.view')->name('settings');
        Route::middleware('permission:admin.safe_deal.update')->group(function () {
            Route::post('/gate', 'open')->name('open');
            Route::post('/gate/{gate}/shut', 'shut')->whereUuid('gate')->name('shut');
            Route::put('/settings', 'save')->name('settings.save');
        });
    });
    Route::controller(AdminSafeDealController::class)->group(function () {
        Route::middleware('permission:admin.safe_deal.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/file', 'file')->name('file');
            Route::get('/{number}', 'show')->name('show');
            Route::get('/{number}/photos/{photo}', 'photo')->whereUuid('photo')->name('photo');
        });
        Route::middleware('permission:admin.safe_deal.decide')->group(function () {
            Route::post('/{number}/look', 'look')->name('look');
            Route::post('/{number}/decide', 'decide')->name('decide');
        });
        Route::middleware('permission:admin.safe_deal.pay')->group(function () {
            Route::post('/{number}/approve', 'approve')->name('approve');
            Route::post('/{number}/sent', 'sent')->name('sent');
        });
    });
});
