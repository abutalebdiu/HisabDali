<?php

// M18.08, M18.11 Payouts to sellers. Added by hand (batch 16). Loaded by routes/admin.php inside its group:
// URL /admin/seller_payouts, route names admin.seller_payouts.*.

use App\Modules\SellerPayouts\Controllers\AdminPayoutController;
use Illuminate\Support\Facades\Route;

Route::prefix('seller_payouts')->name('seller_payouts.')->controller(AdminPayoutController::class)->middleware('permission:admin.seller_payout.view')->where(['number' => 'PO-[0-9]{2}-[0-9]{6,9}'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/accounts', 'accounts')->name('accounts');
    Route::get('/settings', 'settings')->name('settings');
    Route::put('/settings', 'saveSettings')->name('settings.save')->middleware('permission:admin.seller_payout.update');
    Route::get('/{number}', 'show')->name('show');

    Route::middleware('permission:admin.seller_payout.settle')->group(function () {
        Route::post('/make', 'make')->name('make');
        Route::get('/file', 'files')->name('files');
        Route::post('/accounts/{account}/accept', 'acceptAccount')->whereUuid('account')->name('accounts.accept');
        Route::post('/accounts/{account}/refuse', 'refuseAccount')->whereUuid('account')->name('accounts.refuse');
        Route::get('/{number}/file', 'file')->name('file');
        Route::post('/{number}/approve', 'approve')->name('approve');
        Route::post('/{number}/sent', 'sent')->name('sent');
        Route::post('/{number}/cancel', 'cancel')->name('cancel');
    });
});
