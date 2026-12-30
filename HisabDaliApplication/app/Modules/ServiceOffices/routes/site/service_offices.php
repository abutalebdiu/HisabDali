<?php

// M81.16 Offices and institutions that book services (/account/service_offices, route names account.service_offices.*). Loaded by
// routes/site.php. Every page asks whether the person belongs to the office (404) and may do it (403). Added by hand (batch 48).

use App\Modules\ServiceOffices\Controllers\OfficeBillController;
use App\Modules\ServiceOffices\Controllers\OfficeBookingController;
use App\Modules\ServiceOffices\Controllers\OfficeController;
use App\Modules\ServiceOffices\Controllers\OfficePersonController;
use App\Modules\ServiceOffices\Controllers\OfficePlaceController;
use App\Modules\ServiceOffices\Controllers\OfficeRequestController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'mobile.proved'])->prefix('account/service_offices')->name('account.service_offices.')->whereUuid(['office', 'place', 'person', 'ask', 'bill', 'payment', 'business', 'quote'])->group(function () {
    Route::controller(OfficeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store')->middleware('throttle:10,1,service-offices');
        Route::get('/{office}', 'show')->name('show');
        Route::get('/{office}/edit', 'edit')->name('edit');
        Route::put('/{office}', 'update')->name('update');
        Route::get('/{office}/paper', 'paper')->name('paper');
        Route::post('/{office}/paper', 'sendPaper')->name('paper.send')->middleware('throttle:10,1,service-offices');
        Route::post('/{office}/close', 'close')->name('close');
        Route::post('/{office}/leave', 'leave')->name('leave');
    });
    Route::controller(OfficePersonController::class)->name('people.')->group(function () {
        Route::post('/invites/{person}/accept', 'accept')->name('accept');
        Route::post('/invites/{person}/decline', 'decline')->name('decline');
        Route::get('/{office}/people', 'index')->name('index');
        Route::post('/{office}/people', 'store')->name('store')->middleware('throttle:10,1,service-offices');
        Route::put('/{office}/people/{person}', 'update')->name('update');
        Route::delete('/{office}/people/{person}', 'destroy')->name('destroy');
    });
    Route::controller(OfficePlaceController::class)->prefix('{office}/places')->name('places.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{place}/edit', 'edit')->name('edit');
        Route::put('/{place}', 'update')->name('update');
        Route::delete('/{place}', 'destroy')->name('destroy');
    });
    Route::controller(OfficeRequestController::class)->prefix('{office}/requests/{ask}')->name('requests.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/approve', 'approve')->name('approve')->middleware('throttle:20,1,service-offices');
        Route::post('/refuse', 'refuse')->name('refuse');
        Route::post('/take_back', 'takeBack')->name('take_back');
        Route::get('/photos/{n}', 'photo')->name('photo')->where('n', '[0-9]');
    });
    Route::controller(OfficeBookingController::class)->prefix('{office}/bookings')->name('bookings.')->where(['number' => 'SB-[0-9]{6}-[0-9]{4,6}'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{number}', 'show')->name('show');
        Route::post('/{number}/quotes/{quote}/yes', 'approve')->name('quote_yes');
        Route::post('/{number}/quotes/{quote}/no', 'refuse')->name('quote_no');
    });
    Route::controller(OfficeBillController::class)->prefix('{office}')->group(function () {
        Route::get('/bills', 'index')->name('bills');
        Route::get('/bills/print', 'paper')->name('bills.print');
        Route::get('/bills/excel', 'excel')->name('bills.excel')->middleware('throttle:20,1,service-offices');
        Route::get('/bills/{bill}', 'bill')->name('bill');
        Route::post('/bills/{bill}/write', 'write')->name('bills.write');
        Route::post('/bills/{bill}/right', 'right')->name('bills.right');
        Route::get('/receipts/{payment}', 'receipt')->name('receipt');
        Route::post('/monthly/{business}/agree', 'agree')->name('monthly.agree');
        Route::post('/monthly/{business}/stop', 'stop')->name('monthly.stop');
    });
});
