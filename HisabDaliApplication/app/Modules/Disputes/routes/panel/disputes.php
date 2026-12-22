<?php

// M20.02 Disputes about the seller's online orders. Added by hand (batch 16). Loaded by routes/panel.php inside its group:
// URL /panel/disputes, route names panel.disputes.*; whoever works with orders reads and answers; giving in, appealing and
// money are for those who may cancel orders and pay returns; needs M15 on.

use App\Modules\Disputes\Controllers\SellerDisputeController;
use Illuminate\Support\Facades\Route;

Route::prefix('disputes')->name('disputes.')->middleware(['module:M15', 'permission:commerce.seller.order.view'])->controller(SellerDisputeController::class)
    ->where(['dispute' => 'DS-[0-9]{2}-[0-9]{6,10}'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{dispute}', 'show')->name('show');
        Route::get('/{dispute}/photos/{photo}', 'photo')->name('photo')->whereUuid('photo');
        Route::post('/{dispute}', 'write')->name('write')->middleware(['permission:commerce.seller.order.update', 'throttle:30,1']);

        Route::middleware('permission:commerce.seller.order.cancel')->group(function () {
            Route::post('/{dispute}/give', 'give')->name('give');
            Route::post('/{dispute}/agree', 'agree')->name('agree');
            Route::post('/{dispute}/appeal', 'appeal')->name('appeal');
            Route::post('/{dispute}/paid', 'paid')->name('paid');
            Route::post('/{dispute}/books', 'books')->name('books');
        });
    });
