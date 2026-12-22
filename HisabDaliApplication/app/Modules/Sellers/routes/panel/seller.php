<?php

// M15.01 Seller verification and M15.03 store page, the seller's side. Added by hand (batch 10). Every route needs
// module M15 on (module:M15, App\Modules\Sync\Middleware\RequireModule) before the permission check.
// Loaded by routes/panel.php (Modules::routeFiles) inside its group: URLs /panel/seller and /panel/seller/store,
// route names panel.seller.* and panel.seller_store.*, web middleware (session, CSRF, language).

use App\Modules\Sellers\Controllers\SellerCenterController;
use App\Modules\Sellers\Controllers\SellerStoreController;
use Illuminate\Support\Facades\Route;

Route::prefix('seller')->name('seller.')->middleware('module:M15')->controller(SellerCenterController::class)->group(function () {
    Route::get('/', 'show')->name('show')->middleware('permission:commerce.seller.profile.view');
    Route::get('/edit', 'edit')->name('edit')->middleware('permission:commerce.seller.profile.update');
    Route::put('/', 'update')->name('update')->middleware('permission:commerce.seller.profile.update');
    Route::post('/submit', 'submit')->name('submit')->middleware('permission:commerce.seller.profile.submit');
    // NID and photo: only those who may change them open them.
    Route::get('/papers/{sellerPaper}', 'paper')->whereUuid('sellerPaper')->name('paper')->middleware('permission:commerce.seller.profile.update');
});

Route::prefix('seller/store')->name('seller_store.')->middleware('module:M15')->controller(SellerStoreController::class)->group(function () {
    Route::get('/', 'edit')->name('edit')->middleware('permission:commerce.seller.store.view');
    Route::put('/', 'update')->name('update')->middleware('permission:commerce.seller.store.update');
    Route::get('/images/{image}', 'image')->whereIn('image', ['logo', 'cover'])->name('image')->middleware('permission:commerce.seller.store.view');
});
