<?php

// M24.08 Money of payments at a glance. Added by hand (batch 16). Loaded by routes/admin.php inside its group:
// URL /admin/payment_desk, route names admin.payment_desk.*.

use App\Modules\PaymentDesk\Controllers\PaymentDeskController;
use Illuminate\Support\Facades\Route;

Route::prefix('payment_desk')->name('payment_desk.')->controller(PaymentDeskController::class)->middleware('permission:admin.online_payment.view')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/csv', 'csv')->name('csv');
});
