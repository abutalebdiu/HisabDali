<?php

// M43.01 Clothes taken in by a laundry (/panel/laundry_orders) and finding them by the tag (/panel/laundry_pieces). Added by hand
// (batch 27). Loaded by routes/panel.php inside its group. Only while M43 is on for the business.

use App\Modules\LaundryOrders\Controllers\LaundryOrderController;
use App\Modules\LaundryOrders\Controllers\LaundryPieceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:M43', 'permission:service.laundry.order.view'])->group(function () {
    Route::get('/laundry_pieces', [LaundryPieceController::class, 'index'])->name('laundry_pieces.index');

    Route::prefix('laundry_orders')->name('laundry_orders.')->whereUuid(['laundryOrder', 'photo'])->group(function () {
        Route::get('/', [LaundryOrderController::class, 'index'])->name('index');
        Route::get('/{laundryOrder}', [LaundryOrderController::class, 'show'])->name('show');
        Route::get('/{laundryOrder}/tags', [LaundryPieceController::class, 'tags'])->name('tags');
        Route::get('/{laundryOrder}/receipt', [LaundryPieceController::class, 'receipt'])->name('receipt');
        Route::get('/{laundryOrder}/photos/{photo}', [LaundryPieceController::class, 'photo'])->name('photos.show');

        Route::middleware('permission:service.laundry.order.create')->group(function () {
            Route::get('/create', [LaundryOrderController::class, 'create'])->name('create');
            Route::post('/', [LaundryOrderController::class, 'store'])->name('store');
            Route::put('/{laundryOrder}/notes', [LaundryPieceController::class, 'notes'])->name('notes');
            Route::post('/{laundryOrder}/photos', [LaundryPieceController::class, 'addPhotos'])->name('photos.store');
        });

        Route::middleware('permission:service.laundry.order.manage')->group(function () {
            Route::get('/{laundryOrder}/edit', [LaundryOrderController::class, 'edit'])->name('edit');
            Route::put('/{laundryOrder}', [LaundryOrderController::class, 'update'])->name('update');
            Route::post('/{laundryOrder}/cancel', [LaundryOrderController::class, 'cancel'])->name('cancel');
            Route::delete('/{laundryOrder}/photos/{photo}', [LaundryPieceController::class, 'dropPhoto'])->name('photos.destroy');
        });
    });
});
