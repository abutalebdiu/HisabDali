<?php

// M15.09 One click online, M15.10 many products at once. Added by hand (batch 12).
// Loaded before online_listings.php (file name order), so these fixed addresses are not read as the id of a listing.
// URL /panel/online_listings/..., route names panel.online_listings.*.

use App\Modules\Listings\Controllers\ListingBulkController;
use App\Modules\Listings\Controllers\ListingQuickController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M15')->prefix('online_listings')->name('online_listings.')->group(function () {
    Route::middleware('permission:commerce.seller.listing.create')->group(function () {
        Route::post('/quick', [ListingQuickController::class, 'store'])->name('quick');
        Route::get('/bulk/add', [ListingBulkController::class, 'create'])->name('bulk');
        Route::post('/bulk/add', [ListingBulkController::class, 'store'])->name('bulk_store');
    });

    Route::middleware('permission:commerce.seller.listing.update')->group(function () {
        Route::post('/bulk/state', [ListingBulkController::class, 'state'])->name('bulk_state');
        Route::get('/prices', [ListingBulkController::class, 'prices'])->name('prices');
        Route::put('/prices', [ListingBulkController::class, 'updatePrices'])->name('prices_update');
    });
});
