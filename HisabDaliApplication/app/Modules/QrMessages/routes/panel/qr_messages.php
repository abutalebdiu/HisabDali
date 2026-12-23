<?php

// M35.04 Messages from the pages behind the business's QR codes. Added by hand (batch 23). Loaded by routes/panel.php inside its group:
// URL /panel/qr_messages, route names panel.qr_messages.*; needs M35 on. Reading and answering are two rights; the switches on a code
// go with the other switches of a code.

use App\Modules\QrMessages\Controllers\QrMessageController;
use App\Modules\QrMessages\Controllers\QrMessageSwitchController;
use App\Modules\QrMessages\Support\QrMessageSwitch;
use Illuminate\Support\Facades\Route;

Route::prefix('qr_messages')->name('qr_messages.')->middleware('module:M35')->group(function () {
    Route::middleware('permission:core.qr.code.update')->controller(QrMessageSwitchController::class)->group(function () {
        Route::put('/code/{code}', 'code')->name('code')->whereUuid('code');
        Route::put('/usual/{kind}', 'usual')->name('usual')->whereIn('kind', QrMessageSwitch::KINDS);
    });

    Route::middleware('permission:core.qr.message.view')->controller(QrMessageController::class)->whereUuid(['message', 'line'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{message}', 'show')->name('show');
        Route::get('/{message}/photo/{line}', 'photo')->name('photo');

        Route::middleware(['permission:core.qr.message.manage', 'throttle:60,1'])->group(function () {
            Route::post('/{message}', 'answer')->name('answer');
            Route::post('/{message}/close', 'close')->name('close');
            Route::post('/{message}/reopen', 'reopen')->name('reopen');
            Route::post('/{message}/block', 'block')->name('block');
            Route::post('/{message}/unblock', 'unblock')->name('unblock');
            Route::post('/{message}/report', 'report')->name('report');
        });
    });
});
