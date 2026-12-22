<?php

// M20.03 Reviews of the seller's goods. Added by hand (batch 17). Loaded by routes/panel.php inside its group:
// URL /panel/reviews, route names panel.reviews.*; whoever works with orders reads and answers them; needs M15 on.

use App\Modules\ShopReviews\Controllers\SellerReviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('reviews')->name('reviews.')->middleware(['module:M15', 'permission:commerce.seller.order.view'])->controller(SellerReviewController::class)->whereUuid('review')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::middleware(['permission:commerce.seller.order.update', 'throttle:30,1'])->group(function () {
        Route::post('/{review}/answer', 'answer')->name('answer');
        Route::post('/{review}/report', 'report')->name('report');
    });
});
