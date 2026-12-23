<?php

// M47.02 Invoices of a freelancer or an IT agency and the money of the clients (/panel/free_invoices). Added by hand (batch 29).
// Loaded by routes/panel.php inside its group. Only while M47 is on for the business.

use App\Modules\FreeInvoices\Controllers\FreeInvoiceController;
use App\Modules\FreeInvoices\Controllers\FreeReceiptController;
use Illuminate\Support\Facades\Route;

Route::prefix('free_invoices')->name('free_invoices.')->middleware(['module:M47', 'permission:service.freelance.invoice.view'])->group(function () {
    Route::get('/', [FreeInvoiceController::class, 'index'])->name('index');
    Route::get('/dues', [FreeInvoiceController::class, 'dues'])->name('dues');
    Route::get('/report', [FreeInvoiceController::class, 'report'])->name('report');
    Route::get('/receipts', [FreeReceiptController::class, 'index'])->name('receipts.index');
    Route::get('/receipts/{receipt}', [FreeReceiptController::class, 'show'])->name('receipts.show')->whereUuid('receipt');
    Route::get('/{invoice}', [FreeInvoiceController::class, 'show'])->name('show')->whereUuid('invoice');
    Route::get('/{invoice}/print', [FreeInvoiceController::class, 'print'])->name('print')->whereUuid('invoice');

    Route::middleware('permission:service.freelance.invoice.create')->controller(FreeInvoiceController::class)->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        // More rows for work; nothing is saved.
        Route::match(['post', 'put'], '/more', 'more')->name('more');
        Route::get('/{invoice}/edit', 'edit')->name('edit')->whereUuid('invoice');
        Route::put('/{invoice}', 'update')->name('update')->whereUuid('invoice');
        Route::post('/{invoice}/issue', 'issue')->name('issue')->whereUuid('invoice');
        Route::post('/{invoice}/drop', 'drop')->name('drop')->whereUuid('invoice');
        Route::post('/{invoice}/copy', 'copy')->name('copy')->whereUuid('invoice');
        Route::post('/{invoice}/sent', 'sent')->name('sent')->whereUuid('invoice');
    });

    Route::middleware('permission:service.freelance.money.receive')->controller(FreeReceiptController::class)->group(function () {
        Route::get('/receipts/create', 'create')->name('receipts.create');
        Route::post('/receipts', 'store')->name('receipts.store');
        Route::post('/receipts/{receipt}/paper', 'paper')->name('receipts.paper')->whereUuid('receipt');
        Route::post('/{invoice}/use', 'use')->name('use')->whereUuid('invoice');
    });

    Route::middleware('permission:service.freelance.money.manage')->group(function () {
        Route::get('/settings', [FreeInvoiceController::class, 'settings'])->name('settings');
        Route::put('/settings', [FreeInvoiceController::class, 'saveSettings'])->name('settings.save');
        Route::post('/{invoice}/cancel', [FreeInvoiceController::class, 'cancel'])->name('cancel')->whereUuid('invoice');
        Route::get('/refund', [FreeReceiptController::class, 'refundForm'])->name('refund');
        Route::post('/refund', [FreeReceiptController::class, 'refund'])->name('refund.store');
        Route::post('/receipts/{receipt}/reverse', [FreeReceiptController::class, 'reverse'])->name('receipts.reverse')->whereUuid('receipt');
    });
});
