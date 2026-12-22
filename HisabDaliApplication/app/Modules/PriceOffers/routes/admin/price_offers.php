<?php

// M16.05 The rules of bargaining. Added by hand (batch 17). Loaded by routes/admin.php inside its group: URL
// /admin/price_offers/settings, route names admin.price_offers.*.

use App\Modules\PriceOffers\Controllers\AdminOfferController;
use Illuminate\Support\Facades\Route;

Route::prefix('price_offers')->name('price_offers.')->controller(AdminOfferController::class)->group(function () {
    Route::get('/settings', 'edit')->name('settings')->middleware('permission:admin.shop_order.view');
    Route::put('/settings', 'update')->name('settings.save')->middleware('permission:admin.settings.update');
});
