<?php

// M48.02 Donations, boxes, subscriptions and gifts in kind of a mosque (/panel/mosque_donations; names panel.mosque_donations.*).
// Loaded by routes/panel.php inside its group. Only while M48 is on. Who gave what is private: every page needs donation.view. Added by hand (batch 30).

use App\Modules\MosqueDonations\Controllers\DonationController;
use App\Modules\MosqueDonations\Controllers\DonationReportController;
use App\Modules\MosqueDonations\Controllers\SubscriptionController;
use App\Modules\MosqueDonations\Controllers\ThingController;
use Illuminate\Support\Facades\Route;

Route::prefix('mosque_donations')->name('mosque_donations.')->middleware(['module:M48', 'permission:community.mosque.donation.view'])->whereUuid(['donation', 'thing', 'party', 'sheet'])->group(function () {
    $record = 'permission:community.mosque.donation.record';
    $manage = 'permission:community.mosque.donation.manage';

    Route::controller(ThingController::class)->prefix('things')->name('things.')->group(function () use ($record, $manage) {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create')->middleware($record);
        Route::post('/', 'store')->name('store')->middleware($record);
        Route::get('/{thing}', 'show')->name('show');
        Route::get('/{thing}/receipt', 'receipt')->name('receipt');
        Route::post('/{thing}/cancel', 'cancel')->name('cancel')->middleware($manage);
    });

    Route::controller(SubscriptionController::class)->prefix('subscriptions')->name('subscriptions.')->group(function () use ($record, $manage) {
        Route::get('/', 'index')->name('index');
        Route::get('/paper', 'paper')->name('paper');
        Route::get('/sheet', 'sheet')->name('sheet')->middleware($record);
        Route::post('/sheet', 'collect')->name('collect')->middleware($record);
        Route::get('/sheet/{sheet}/receipts', 'receipts')->name('receipts');
        Route::get('/create', 'create')->name('create')->middleware($manage);
        Route::post('/', 'store')->name('store')->middleware($manage);
        Route::get('/{party}', 'show')->name('show');
        Route::post('/{party}/change', 'change')->name('change')->middleware($manage);
        Route::post('/{party}/stop', 'stop')->name('stop')->middleware($manage);
        Route::post('/{party}/let-off', 'letOff')->name('let_off')->middleware($manage);
    });

    Route::controller(DonationReportController::class)->group(function () {
        Route::get('/reports', 'index')->name('reports');
        Route::get('/reports/donors', 'donors')->name('reports.donors');
        Route::get('/donors/{party}/statement', 'statement')->name('statement');
    });

    Route::controller(DonationController::class)->group(function () use ($record, $manage) {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create')->middleware($record);
        Route::post('/', 'store')->name('store')->middleware($record);
        Route::get('/box', 'box')->name('box')->middleware($record);
        Route::post('/box', 'storeBox')->name('box.store')->middleware($record);
        Route::post('/box/count', 'count')->name('box.count')->middleware($record);
        Route::get('/settings', 'settings')->name('settings')->middleware($manage);
        Route::put('/settings', 'saveSettings')->name('settings.update')->middleware($manage);
        Route::get('/{donation}', 'show')->name('show');
        Route::get('/{donation}/receipt', 'receipt')->name('receipt');
        Route::post('/{donation}/reverse', 'reverse')->name('reverse')->middleware($manage);
    });
});
