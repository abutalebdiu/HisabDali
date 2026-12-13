<?php

// M24.12 Sender ID application, business panel. Added by hand.
// Loaded by routes/panel.php: URL /panel/sms_sender_ids, route names panel.sms_sender_ids.*.
// Owner only (core.billing.sms.create, BR-M32.08-03); see the batch report for the new keys.

use App\Modules\SmsPacks\Controllers\SenderIdController;
use Illuminate\Support\Facades\Route;

Route::prefix('sms_sender_ids')->name('sms_sender_ids.')->controller(SenderIdController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:core.billing.sms.view');
    Route::post('/', 'store')->name('store')->middleware('permission:core.billing.sms.create');
});
