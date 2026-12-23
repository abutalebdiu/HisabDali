<?php

// M35.04 Write to the owner from the page behind a QR code, and the private page of what was written. Added by hand (batch 23). Loaded
// by routes/site.php: URL /q/{token}/write and /q/m/{link}; route names qr.write, qr.write.send, qr.talk and qr.talk.send. Nobody signs
// in; all are limited for each network address, and the numbers of a day stand in QrMessages.

use App\Modules\QrMessages\Controllers\QrWriteController;
use App\Modules\QrMessages\Support\QrMessages;
use App\Modules\QrMessages\Support\QrMessageSettings;
use Illuminate\Support\Facades\Route;

$look = 'throttle:'.(int) QrMessageSettings::get('web_per_minute').',1,qr-messages';
$send = 'throttle:'.(int) QrMessageSettings::get('send_per_minute').',1,qr-messages-send';

Route::prefix('q')->name('qr.')->controller(QrWriteController::class)->where(['token' => '[a-z0-9]{12,40}', 'link' => '[a-z0-9]{'.QrMessages::LINK_LENGTH.'}'])->group(function () use ($look, $send) {
    Route::get('/{token}/write', 'create')->name('write')->middleware($look);
    Route::post('/{token}/write', 'store')->name('write.send')->middleware($send);
    Route::get('/m/{link}', 'show')->name('talk')->middleware($look);
    Route::post('/m/{link}', 'reply')->name('talk.send')->middleware($send);
});
