<?php

// M80.12 The package of ads of a business. Added by hand (batch 22). Loaded by routes/panel.php (Modules::routeFiles) inside its group:
// URL /panel/ad_package, route names panel.ad_package.*. Seeing it and its figures: commerce.ads.package.view; buying, picking what stands on
// top and writing the words of the page: commerce.ads.package.buy. The payment company sends the browser back to shop.pay.back.

use App\Modules\AdPackages\Controllers\BuyPackageController;
use App\Modules\AdPackages\Controllers\UsePackageController;
use App\Modules\OnlinePayments\Support\OnlinePaymentSettings;
use Illuminate\Support\Facades\Route;

Route::prefix('ad_package')->name('ad_package.')->whereUuid(['order', 'ad'])->group(function () {
    $buy = ['permission:commerce.ads.package.buy', 'throttle:30,1'];

    Route::middleware('permission:commerce.ads.package.view')->group(function () {
        Route::get('/', [BuyPackageController::class, 'index'])->name('index');
        Route::get('/orders/{order}', [BuyPackageController::class, 'order'])->name('order');
        Route::get('/orders/{order}/receipt', [BuyPackageController::class, 'receipt'])->name('receipt');
        Route::get('/ads', [UsePackageController::class, 'ads'])->name('ads');
        Route::get('/stats', [UsePackageController::class, 'stats'])->name('stats');
        Route::get('/shop', [UsePackageController::class, 'shop'])->name('shop');
    });
    Route::middleware($buy)->group(function () {
        Route::post('/', [BuyPackageController::class, 'store'])->name('store');
        Route::post('/orders/{order}/pay', [BuyPackageController::class, 'pay'])->name('pay');
        Route::post('/orders/{order}/cancel', [BuyPackageController::class, 'cancel'])->name('cancel');
        Route::post('/ads/{ad}/top', [UsePackageController::class, 'top'])->name('top');
        Route::delete('/ads/{ad}/top', [UsePackageController::class, 'untop'])->name('untop');
        Route::put('/shop', [UsePackageController::class, 'words'])->name('words');
    });
    Route::post('/orders/{order}/online', [BuyPackageController::class, 'online'])->name('online')->middleware(['permission:commerce.ads.package.buy', 'throttle:'.(int) OnlinePaymentSettings::get('tries_per_minute').',1']);
});
