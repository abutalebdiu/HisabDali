<?php

// M63.02 Warranties (/panel/warranties) and the work with them (/panel/warranty_claims). Written by hand (batch 38). Loaded by routes/panel.php inside its group. Only while M63 is on for the business.

use App\Modules\Warranties\Controllers\WarrantyClaimController;
use App\Modules\Warranties\Controllers\WarrantyController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M63')->group(function () {
    Route::prefix('warranties')->name('warranties.')->controller(WarrantyController::class)->middleware('permission:commerce.phone_shop.warranty.view')->whereUuid(['warranty', 'sale'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/sale/{sale}', 'cards')->name('cards');
        Route::get('/{warranty}', 'show')->name('show');
        Route::get('/{warranty}/card', 'card')->name('card');
        Route::put('/{warranty}', 'update')->name('update')->middleware('permission:commerce.phone_shop.warranty.manage');
    });

    Route::prefix('warranty_claims')->name('warranty_claims.')->controller(WarrantyClaimController::class)->middleware('permission:commerce.phone_shop.warranty.view')->whereUuid('claim')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/report', 'report')->name('report');
        Route::get('/{claim}', 'show')->name('show');

        Route::middleware('permission:commerce.phone_shop.warranty.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/{claim}/send', 'send')->name('send');
            Route::post('/{claim}/back', 'back')->name('back');
            Route::post('/{claim}/hand', 'hand')->name('hand');
            Route::post('/{claim}/undo', 'undo')->name('undo');
        });
    });
});
