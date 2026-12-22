<?php

// M35.02 The page behind a QR code. Added by hand (batch 18). Loaded by routes/site.php: URL /q/{token}, and /q to type the number
// on a sticker; route names qr.show and qr.find. Nobody signs in; both are limited for each network address.

use App\Modules\QrCodes\Controllers\QrPublicController;
use App\Modules\QrCodes\Support\QrSettings;
use Illuminate\Support\Facades\Route;

Route::prefix('q')->name('qr.')->controller(QrPublicController::class)->group(function () {
    Route::get('/', 'find')->name('find')->middleware('throttle:'.(int) QrSettings::get('find_per_minute').',1,qr-find');
    Route::get('/{token}', 'show')->name('show')->where('token', '[a-z0-9]{12,40}')->middleware('throttle:'.(int) QrSettings::get('web_per_minute').',1,qr');
});
