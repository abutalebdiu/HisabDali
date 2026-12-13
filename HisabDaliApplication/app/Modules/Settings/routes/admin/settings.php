<?php

use App\Modules\Settings\Controllers\ShopRulesController;
use Illuminate\Support\Facades\Route;

// Platform settings (M32). Shop rules: delivery charges, free delivery, sale areas, vehicle fee (M19.09).
Route::controller(ShopRulesController::class)->group(function () {
    Route::get('/settings/shop', 'edit')->middleware('permission:admin.settings.view')->name('settings.shop');
    Route::put('/settings/shop', 'update')->middleware('permission:admin.settings.update')->name('settings.shop.update');
    Route::delete('/settings/shop', 'reset')->middleware('permission:admin.settings.update')->name('settings.shop.reset');
});
