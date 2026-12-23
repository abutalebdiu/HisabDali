<?php

// M39.02 A rented vehicle is given and comes back (/panel/rentals/{rental}/out and /back), what costs extra after that, the paper to sign by
// hand, and the rules of the business. Added by hand (batch 24). Loaded by routes/panel.php inside its group. Only while M39 is on.

use App\Modules\RentalHandovers\Controllers\HandoverController;
use App\Modules\RentalHandovers\Controllers\HandoverExtrasController;
use App\Modules\RentalHandovers\Controllers\HandoverPhotoController;
use App\Modules\RentalHandovers\Controllers\HandoverSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M39')->name('rental_handovers.')->group(function () {
    Route::prefix('rentals/{rental}')->whereUuid('rental')->middleware('permission:transport.rental.booking.view')->group(function () {
        Route::get('/handover', [HandoverController::class, 'show'])->name('show');
        Route::get('/handover/paper', [HandoverController::class, 'paper'])->name('paper');

        Route::middleware('permission:transport.rental.handover.manage')->group(function () {
            Route::get('/out', [HandoverController::class, 'out'])->name('out');
            Route::post('/out', [HandoverController::class, 'storeOut'])->name('out.store');
            Route::get('/back', [HandoverController::class, 'back'])->name('back');
            Route::post('/back', [HandoverController::class, 'storeBack'])->name('back.store');
            Route::get('/extras', [HandoverExtrasController::class, 'edit'])->name('extras');
            Route::post('/extras', [HandoverExtrasController::class, 'update'])->name('extras.store');
        });
    });

    Route::prefix('rental_handovers')->group(function () {
        Route::middleware('permission:transport.rental.settings.manage')->controller(HandoverSettingsController::class)->group(function () {
            Route::get('/settings', 'edit')->name('settings');
            Route::put('/settings', 'update')->name('settings.save');
        });

        // A counter of its own: one page shows up to 24 pictures.
        Route::get('/photos/{photo}/{size}', [HandoverPhotoController::class, 'show'])->name('photo')->whereUuid('photo')->whereIn('size', ['big', 'small'])
            ->middleware(['permission:transport.rental.booking.view', 'throttle:300,1,rental-photos']);

        Route::middleware(['permission:transport.rental.booking.view', 'permission:transport.rental.handover.manage'])->group(function () {
            Route::post('/{handover}/undo', [HandoverController::class, 'undo'])->name('undo')->whereUuid('handover');
            Route::post('/{handover}/photos', [HandoverPhotoController::class, 'store'])->name('photos.store')->whereUuid('handover');
            Route::post('/photos/{photo}/remove', [HandoverPhotoController::class, 'remove'])->name('photos.remove')->whereUuid('photo');
        });
    });
});
