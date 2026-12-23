<?php

// M40.03 City bus: the sheet of a day, the owners and the income shared among
// them, the report. Loaded by routes/panel.php (Modules::routeFiles) inside
// its group: URL /panel/bus_sheets, /panel/bus_owners, /panel/bus_shares.
// Added by hand (batch 26).

use App\Modules\CityBus\Controllers\BusOwnerController;
use App\Modules\CityBus\Controllers\BusReportController;
use App\Modules\CityBus\Controllers\BusShareController;
use App\Modules\CityBus\Controllers\BusSheetController;
use Illuminate\Support\Facades\Route;

Route::prefix('bus_sheets')->name('bus_sheets.')->middleware(['module:M40', 'permission:transport.city_bus.sheet.view'])->controller(BusSheetController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/report', [BusReportController::class, 'index'])->name('report');
    Route::get('/{busSheet}', 'show')->name('show')->whereUuid('busSheet');

    Route::middleware('permission:transport.city_bus.sheet.create')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/stood', 'stood')->name('stood');
        Route::put('/{busSheet}', 'update')->name('update')->whereUuid('busSheet');
        Route::delete('/{busSheet}', 'destroy')->name('destroy')->whereUuid('busSheet');
        Route::post('/{busSheet}/rounds', 'round')->name('rounds.store')->whereUuid('busSheet');
        Route::delete('/{busSheet}/rounds/{busRound}', 'dropRound')->name('rounds.destroy')->whereUuid(['busSheet', 'busRound']);
        Route::post('/{busSheet}/books', 'book')->name('books.store')->whereUuid('busSheet');
        Route::delete('/{busSheet}/tickets/{busTicket}', 'dropTicket')->name('tickets.destroy')->whereUuid(['busSheet', 'busTicket']);
    });

    Route::middleware('permission:transport.city_bus.sheet.close')->group(function () {
        Route::post('/{busSheet}/reopen', 'reopen')->name('reopen')->whereUuid('busSheet');
        Route::get('/settings', 'settings')->name('settings');
        Route::put('/settings', 'saveSettings')->name('settings.save');
    });
});

Route::prefix('bus_owners')->name('bus_owners.')->middleware(['module:M40', 'permission:transport.city_bus.share.view'])->controller(BusOwnerController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{party}', 'show')->name('show')->whereUuid('party');

    Route::middleware('permission:transport.city_bus.share.manage')->group(function () {
        Route::get('/bus/{asset}', 'terms')->name('terms')->whereUuid('asset');
        Route::post('/bus/{asset}', 'saveTerms')->name('terms.save')->whereUuid('asset');
        Route::delete('/terms/{busTerms}', 'dropTerms')->name('terms.destroy')->whereUuid('busTerms');
    });

    Route::middleware('permission:transport.city_bus.share.pay')->group(function () {
        Route::post('/{party}/pay', 'pay')->name('pay')->whereUuid('party');
        Route::post('/{party}/pay/{voucher}/back', 'takeBack')->name('pay.back')->whereUuid(['party', 'voucher']);
    });
});

Route::prefix('bus_shares')->name('bus_shares.')->middleware(['module:M40', 'permission:transport.city_bus.share.view'])->controller(BusShareController::class)->group(function () {
    Route::get('/bus/{asset}', 'preview')->name('preview')->whereUuid('asset');
    Route::get('/{busShare}', 'show')->name('show')->whereUuid('busShare');

    Route::middleware('permission:transport.city_bus.share.manage')->group(function () {
        Route::post('/bus/{asset}', 'store')->name('store')->whereUuid('asset');
        Route::post('/{busShare}/undo', 'undo')->name('undo')->whereUuid('busShare');
    });
});
