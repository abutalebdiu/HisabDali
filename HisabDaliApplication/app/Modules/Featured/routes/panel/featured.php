<?php

// M21.03 The seller's products in front. Added by hand (batch 18). Loaded by routes/panel.php (Modules::routeFiles) inside its group:
// URL /panel/featured, route names panel.featured.*; needs module M15 (selling online) on.

use App\Modules\Featured\Controllers\SellerFeaturedController;
use Illuminate\Support\Facades\Route;

Route::prefix('featured')->name('featured.')->middleware('module:M15')->controller(SellerFeaturedController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:commerce.seller.featured.view');
    Route::get('/create', 'create')->name('create')->middleware('permission:commerce.seller.featured.create');
    Route::post('/', 'store')->name('store')->middleware(['permission:commerce.seller.featured.create', 'throttle:10,1']);
    Route::get('/{featured}', 'show')->whereUuid('featured')->name('show')->middleware('permission:commerce.seller.featured.view');
});
