<?php

// M81.13 The provider answers a buyer who asks to come again, and writes the list of goods. Added by hand (batch 24). Loaded by routes/panel.php inside its
// group: route names panel.service_warranty.* and panel.service_goods.*; needs M81 on. The page itself is panel.service_bookings.show.

use App\Modules\ServiceWarranty\Controllers\ProviderGoodsController;
use App\Modules\ServiceWarranty\Controllers\ProviderWarrantyController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M81')->group(function () {
    Route::prefix('service_warranty')->name('service_warranty.')->controller(ProviderWarrantyController::class)->group(function () {
        // Batch 51: the list behind the menu line "Warranty" of a repair business.
        Route::get('/', 'index')->name('index')->middleware('permission:commerce.service.booking.view');
        Route::get('/photos/{photo}', 'photo')->name('photo')->whereUuid('photo')->middleware('permission:commerce.service.booking.view');
        Route::middleware('permission:commerce.service.booking.answer')->group(function () {
            Route::post('/{claim}/accept', 'accept')->name('accept')->whereUuid('claim');
            Route::post('/{claim}/refuse', 'refuse')->name('refuse')->whereUuid('claim');
        });
    });
    Route::prefix('service_bookings/{number}/goods')->name('service_goods.')->controller(ProviderGoodsController::class)->where(['number' => 'SB-[0-9]{6}-[0-9]{4,6}'])->group(function () {
        Route::middleware('permission:commerce.service.booking.view')->group(function () {
            Route::get('/print', 'paper')->name('paper');
            Route::get('/{line}/photo', 'photo')->name('photo')->whereUuid('line');
        });
        Route::middleware('permission:commerce.service.job.work')->group(function () {
            Route::post('/', 'add')->name('add');
            Route::post('/agree', 'agree')->name('agree');
            Route::post('/{line}/remove', 'remove')->name('remove')->whereUuid('line');
        });
    });
});
