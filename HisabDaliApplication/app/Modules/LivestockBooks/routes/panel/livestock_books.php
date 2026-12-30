<?php

// M30.02 Money of animals, poultry and fish (/panel/livestock_books). Added by hand (batch 25). Loaded by routes/panel.php
// inside its group. Only while M30 is on for the business (/panel/modules), or M57 or M58, which stand on it (batch 35), or M85 (batch 47).

use App\Modules\LivestockBooks\Controllers\BooksController;
use App\Modules\LivestockBooks\Controllers\TradeController;
use Illuminate\Support\Facades\Route;

Route::prefix('livestock_books')->name('livestock_books.')->middleware(['module:M30,M57,M58,M59,M85'])->group(function () {
    Route::controller(BooksController::class)->group(function () {
        Route::middleware('permission:agri.livestock.profit.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/of/{key}', 'one')->name('one')->where('key', '[ub]-[0-9a-f-]{36}');
        });

        Route::middleware('permission:agri.livestock.unit.manage')->group(function () {
            Route::get('/finish/{batch}', 'finish')->name('finish')->whereUuid('batch');
            Route::post('/finish/{batch}', 'close')->name('close')->whereUuid('batch');
        });
    });

    // Who writes the money or sees the profit sees the list; the controller looks at both.
    Route::prefix('trades')->name('trades.')->controller(TradeController::class)->group(function () {
        Route::get('/', 'index')->name('index');

        Route::middleware('permission:agri.livestock.money.create')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
        });

        Route::get('/{trade}', 'show')->name('show')->whereUuid('trade');
        Route::post('/{trade}/undo', 'undo')->name('undo')->whereUuid('trade')->middleware('permission:agri.livestock.money.reverse');
    });
});
