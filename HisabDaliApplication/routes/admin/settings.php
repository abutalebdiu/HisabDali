<?php

use App\Http\Controllers\Admin\ShopRulesController;
use Illuminate\Support\Facades\Route;

// Platform settings (M32). Shop rules: delivery charges, free delivery, sale areas, vehicle fee (M19.09).
Route::controller(ShopRulesController::class)->group(function () {
    Route::get('/settings/shop', 'edit')->name('settings.shop');
    Route::put('/settings/shop', 'update')->name('settings.shop.update');
    Route::delete('/settings/shop', 'reset')->name('settings.shop.reset');
});
