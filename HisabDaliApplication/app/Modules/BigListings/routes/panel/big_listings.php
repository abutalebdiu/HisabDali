<?php

// M15.14 Vehicles and big machines, and who comes to see them. Added by hand (batch 17). Loaded by routes/panel.php
// (Modules::routeFiles) inside its group: URL /panel/big_listings and /panel/viewings, route names panel.big_listings.* and
// panel.viewings.*; needs module M15 on. The photos have the routes of every listing (panel.online_listings.photos.*).
// Visits: whoever works with orders reads and answers them.

use App\Modules\BigListings\Controllers\BigListingController;
use App\Modules\BigListings\Controllers\SellerViewingController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M15')->group(function () {
    Route::prefix('big_listings/{onlineListing}')->name('big_listings.')->whereUuid('onlineListing')->controller(BigListingController::class)->group(function () {
        Route::post('/state', 'state')->name('state')->middleware('permission:commerce.seller.listing.update');
        Route::post('/mark', 'mark')->name('mark')->middleware('permission:commerce.seller.listing.update');
        Route::post('/fee', 'pay')->name('pay')->middleware(['permission:commerce.seller.dues.pay', 'throttle:10,1']);
        Route::post('/sale', 'sale')->name('sale')->middleware('permission:core.sales.sale.create');
    });

    Route::resource('big_listings', BigListingController::class)->parameters(['big_listings' => 'onlineListing'])->whereUuid('onlineListing')
        ->middlewareFor(['index', 'show'], 'permission:commerce.seller.listing.view')
        ->middlewareFor(['create', 'store'], 'permission:commerce.seller.listing.create')
        ->middlewareFor(['edit', 'update'], 'permission:commerce.seller.listing.update')
        ->middlewareFor('destroy', 'permission:commerce.seller.listing.delete');

    Route::get('viewings', [SellerViewingController::class, 'index'])->name('viewings.index')->middleware('permission:commerce.seller.order.view');
    Route::post('viewings/{viewing}', [SellerViewingController::class, 'step'])->whereUuid('viewing')->name('viewings.step')->middleware('permission:commerce.seller.order.update');
});
