<?php

// M15.12 Online products the admin looks at. Added by hand (batch 12). Loaded by routes/admin.php (Modules::routeFiles)
// inside its group: URL /admin/online-products, route names admin.listing_review.*, web middleware and admin.access.

use App\Modules\Listings\Controllers\ListingReviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('online-products')->name('listing_review.')->controller(ListingReviewController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.listing.view');
    Route::get('/{listing}', 'show')->whereUuid('listing')->name('show')->middleware('permission:admin.listing.view');
    Route::patch('/{listing}/decide', 'decide')->whereUuid('listing')->name('decide')->middleware('permission:admin.listing.approve');
    Route::get('/{listing}/photos/{photo}/{size}', 'photo')->whereUuid(['listing', 'photo'])->whereIn('size', ['large', 'small'])->name('photo')->middleware('permission:admin.listing.view');
});
