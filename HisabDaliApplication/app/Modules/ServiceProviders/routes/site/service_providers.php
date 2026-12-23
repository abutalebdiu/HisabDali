<?php

// M81.10 The photo of who is coming. Added by hand (batch 23). Loaded by routes/site.php; the other public pages of providers (services.provider,
// services.partner, services.provider_terms) stand there with the other pages of the services.

use App\Modules\ServiceProviders\Controllers\ProviderPhotoController;
use Illuminate\Support\Facades\Route;

Route::controller(ProviderPhotoController::class)->group(function () {
    // Only when the provider ticked it.
    Route::get('/services/providers/{slug}/photo', 'show')->name('services.provider.photo')->where('slug', '[a-z0-9-]+');
    // For the buyer of a confirmed booking.
    Route::get('/services/bookings/{number}/provider-photo', 'buyer')->name('services.booking.provider_photo')->where('number', 'SB-[0-9]{6}-[0-9]{4,6}')->middleware('auth');
});
