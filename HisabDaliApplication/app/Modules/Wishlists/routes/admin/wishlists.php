<?php

// M16.04 Saved products at HisabDali. Added by hand (batch 17). Loaded by routes/admin.php inside its group: URL /admin/wishlists.

use App\Modules\Wishlists\Controllers\AdminWishlistController;
use Illuminate\Support\Facades\Route;

Route::prefix('wishlists')->name('wishlists.')->controller(AdminWishlistController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.shop_front.view');
    Route::put('/', 'save')->name('save')->middleware('permission:admin.settings.update');
});
