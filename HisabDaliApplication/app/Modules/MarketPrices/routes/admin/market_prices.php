<?php

// M29.01 Market prices for the admin: today, all prices, the quick sheet, files and the rules (/admin/market_prices/...).
// Added by hand (batch 25). Loaded by routes/admin.php inside its group.

use App\Modules\MarketPrices\Controllers\MarketPriceController;
use App\Modules\MarketPrices\Controllers\PriceFileController;
use App\Modules\MarketPrices\Controllers\PriceSettingsController;
use App\Modules\MarketPrices\Controllers\PriceSheetController;
use Illuminate\Support\Facades\Route;

Route::prefix('market_prices')->name('market_prices.')->group(function () {
    Route::middleware('permission:admin.market_price.view')->group(function () {
        Route::get('/', [MarketPriceController::class, 'index'])->name('index');
        Route::get('/all', [MarketPriceController::class, 'list'])->name('list');
        Route::get('/sheet', [PriceSheetController::class, 'edit'])->name('sheet');
        Route::get('/file', [PriceFileController::class, 'create'])->name('file');
        Route::get('/file/template', [PriceFileController::class, 'template'])->name('template');
        Route::get('/settings', [PriceSettingsController::class, 'edit'])->name('settings');
        Route::get('/{price}', [MarketPriceController::class, 'show'])->name('show')->whereUuid('price');
    });

    Route::middleware('permission:admin.market_price.update')->group(function () {
        Route::post('/sheet', [PriceSheetController::class, 'update'])->name('sheet.save');
        Route::post('/file', [PriceFileController::class, 'store'])->name('file.save')->middleware('throttle:30,1,price_files');
        Route::put('/settings', [PriceSettingsController::class, 'update'])->name('settings.save');
        Route::post('/{price}/correct', [MarketPriceController::class, 'correct'])->name('correct')->whereUuid('price');
    });

    Route::middleware('permission:admin.market_price.approve')->whereUuid('price')->group(function () {
        Route::post('/{price}/approve', [MarketPriceController::class, 'approve'])->name('approve');
        Route::post('/{price}/refuse', [MarketPriceController::class, 'refuse'])->name('refuse');
        Route::post('/{price}/trust', [MarketPriceController::class, 'trust'])->name('trust');
    });
});
