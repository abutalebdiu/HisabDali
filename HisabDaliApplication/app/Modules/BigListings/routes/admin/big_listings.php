<?php

// M15.14 Listing fees to check, and the rules of vehicles and big machines. Added by hand (batch 17). Loaded by routes/admin.php
// (Modules::routeFiles) inside its group: URL /admin/big_listing_fees and /admin/big_listings/settings; kinds and brands are in
// big_kinds.php and big_brands.php.

use App\Modules\BigListings\Controllers\BigListingFeeController;
use App\Modules\BigListings\Controllers\BigSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('big_listing_fees')->name('big_listing_fees.')->controller(BigListingFeeController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.big_listing.view');
    Route::get('/{bigListingFee}', 'show')->whereUuid('bigListingFee')->name('show')->middleware('permission:admin.big_listing.view');
    Route::patch('/{bigListingFee}/approve', 'approve')->whereUuid('bigListingFee')->name('approve')->middleware('permission:admin.big_listing.collect');
    Route::patch('/{bigListingFee}/reject', 'reject')->whereUuid('bigListingFee')->name('reject')->middleware('permission:admin.big_listing.collect');
});

Route::get('big_listings/settings', [BigSettingsController::class, 'edit'])->name('big_listings.settings')->middleware('permission:admin.big_listing.view');
Route::put('big_listings/settings', [BigSettingsController::class, 'update'])->name('big_listings.settings.save')->middleware('permission:admin.big_listing.update');
