<?php

// M51.02 Donations, grants and gifts in kind of a club, NGO or trust (/panel/club_gifts, names panel.club_gifts.*), terms of grants
// (/panel/club_grants, names panel.club_grants.*; from hisab:crud), and money from abroad (/panel/club_gifts/foreign).
// Loaded by routes/panel.php inside its group. Only while M51 is on. Who gave what is private: every page needs gift.view. Added by hand (batch 31).

use App\Modules\ClubGifts\Controllers\ClubForeignController;
use App\Modules\ClubGifts\Controllers\ClubGiftController;
use App\Modules\ClubGifts\Controllers\ClubGiftReportController;
use App\Modules\ClubGifts\Controllers\ClubGrantController;
use App\Modules\ClubGifts\Controllers\ClubThingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:M51', 'permission:community.club.gift.view'])->whereUuid(['gift', 'thing', 'party', 'sheet', 'clubGrant'])->group(function () {
    $record = 'permission:community.club.gift.record';
    $manage = 'permission:community.club.gift.manage';

    Route::prefix('club_grants')->name('club_grants.')->controller(ClubGrantController::class)->group(function () use ($manage) {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create')->middleware($manage);
        Route::post('/', 'store')->name('store')->middleware($manage);
        Route::get('/{clubGrant}', 'show')->name('show');
        Route::get('/{clubGrant}/edit', 'edit')->name('edit')->middleware($manage);
        Route::put('/{clubGrant}', 'update')->name('update')->middleware($manage);
        Route::post('/{clubGrant}/state', 'state')->name('state')->middleware($manage);
        // M51.04 (batch 32): its own fund, only for whoever sets funds.
        Route::post('/{clubGrant}/fund', 'fund')->name('fund')->middleware([$manage, 'permission:community.club.fund.manage']);
    });

    Route::prefix('club_gifts')->name('club_gifts.')->group(function () use ($record, $manage) {
        Route::controller(ClubThingController::class)->prefix('things')->name('things.')->group(function () use ($record, $manage) {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create')->middleware($record);
            Route::post('/', 'store')->name('store')->middleware($record);
            Route::get('/{thing}', 'show')->name('show');
            Route::get('/{thing}/receipt', 'receipt')->name('receipt');
            Route::post('/{thing}/cancel', 'cancel')->name('cancel')->middleware($manage);
        });

        Route::controller(ClubForeignController::class)->prefix('foreign')->name('foreign.')->group(function () use ($record, $manage) {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create')->middleware($record);
            Route::post('/', 'store')->name('store')->middleware($record);
            Route::get('/paper', 'paper')->name('paper')->middleware($manage);
            Route::post('/paper', 'savePaper')->name('paper.save')->middleware($manage);
        });

        Route::controller(ClubGiftReportController::class)->group(function () {
            Route::get('/reports', 'index')->name('reports');
            Route::get('/reports/donors', 'donors')->name('reports.donors');
            Route::get('/reports/foreign', 'foreign')->name('reports.foreign');
            Route::get('/donors/{party}/statement', 'statement')->name('statement');
        });

        Route::controller(ClubGiftController::class)->group(function () use ($record, $manage) {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create')->middleware($record);
            Route::post('/', 'store')->name('store')->middleware($record);
            Route::get('/sheet/{sheet}/receipts', 'receipts')->name('receipts');
            Route::get('/{gift}', 'show')->name('show');
            Route::get('/{gift}/receipt', 'receipt')->name('receipt');
            Route::post('/{gift}/reverse', 'reverse')->name('reverse')->middleware($manage);
        });
    });
});
