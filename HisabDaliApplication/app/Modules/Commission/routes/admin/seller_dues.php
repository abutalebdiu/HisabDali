<?php

// M18.05, M18.09, M18.12 Commission settings, what sellers owe, their payments and invoices. Added by hand (batch 14).
// Loaded by routes/admin.php inside its group: route names admin.commission_settings.*, admin.seller_dues.*, admin.seller_payments.*,
// admin.commission_invoices.*.

use App\Modules\Commission\Controllers\AdminDuesController;
use App\Modules\Commission\Controllers\CommissionInvoiceController;
use App\Modules\Commission\Controllers\CommissionSettingsController;
use App\Modules\Commission\Controllers\SellerPaymentController;
use Illuminate\Support\Facades\Route;

Route::prefix('commission/settings')->name('commission_settings.')->controller(CommissionSettingsController::class)->group(function () {
    Route::get('/', 'edit')->name('edit')->middleware('permission:admin.commission.view');
    Route::put('/', 'update')->name('update')->middleware('permission:admin.commission.update');
});

Route::prefix('commission/invoices')->name('commission_invoices.')->controller(CommissionInvoiceController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.commission.view');
    Route::post('/', 'make')->name('make')->middleware('permission:admin.commission.collect');
    Route::get('/{commissionInvoice}', 'print')->whereUuid('commissionInvoice')->name('print')->middleware('permission:admin.commission.view');
});

Route::prefix('commission/payments')->name('seller_payments.')->controller(SellerPaymentController::class)->whereUuid('sellerPayment')->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.commission.view');
    Route::get('/{sellerPayment}', 'show')->name('show')->middleware('permission:admin.commission.view');
    Route::middleware('permission:admin.commission.collect')->group(function () {
        Route::get('/{sellerPayment}/screenshot', 'screenshot')->name('screenshot');
        Route::patch('/{sellerPayment}/approve', 'approve')->name('approve');
        Route::patch('/{sellerPayment}/reject', 'reject')->name('reject');
    });
});

Route::prefix('seller_dues')->name('seller_dues.')->controller(AdminDuesController::class)->whereUuid('business')->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.commission.view');
    Route::get('/{business}', 'show')->name('show')->middleware('permission:admin.commission.view');
    Route::middleware('permission:admin.commission.collect')->group(function () {
        Route::post('/{business}/adjust', 'adjust')->name('adjust');
        Route::put('/{business}/limit', 'limit')->name('limit');
        Route::post('/{business}/record', 'record')->name('record');
    });
});
