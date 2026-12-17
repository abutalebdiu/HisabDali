<?php

// M13.18 VAT pages. Added by hand (batch 9). Loaded by routes/panel.php
// (Modules::routeFiles) inside its group: URL /panel/vat/..., route names
// panel.vat.*. The rates CRUD is in vat_rates.php. Settings are owner-only
// (core.business.settings.update, like the sales settings); the other keys
// (core.ledger.vat.*) are asked for in /tmp/batch9/wiring/D.md.

use App\Modules\Vat\Controllers\TaxInvoiceController;
use App\Modules\Vat\Controllers\VatItemController;
use App\Modules\Vat\Controllers\VatPartyController;
use App\Modules\Vat\Controllers\VatReportController;
use App\Modules\Vat\Controllers\VatSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('vat')->name('vat.')->group(function () {
    Route::get('/settings', [VatSettingsController::class, 'edit'])->name('settings')->middleware('permission:core.business.settings.update');
    Route::put('/settings', [VatSettingsController::class, 'update'])->name('settings_update')->middleware('permission:core.business.settings.update');

    Route::get('/items', [VatItemController::class, 'index'])->name('items')->middleware('permission:core.ledger.vat.view');
    Route::put('/items', [VatItemController::class, 'update'])->name('items_update')->middleware('permission:core.ledger.vat.update');

    Route::get('/parties', [VatPartyController::class, 'index'])->name('parties')->middleware('permission:core.ledger.vat.view');
    Route::put('/parties', [VatPartyController::class, 'update'])->name('parties_update')->middleware('permission:core.ledger.vat.update');

    // The usual rates from config (VatSettings default_rates), added when the business has none.
    Route::post('/rates/defaults', [VatSettingsController::class, 'addDefaultRates'])->name('rates_defaults')->middleware('permission:core.ledger.vat.create');

    Route::get('/tax-invoice/{voucher}', [TaxInvoiceController::class, 'show'])->name('tax_invoice')->middleware('permission:core.sales.sale.view')->whereUuid('voucher');

    Route::get('/summary', [VatReportController::class, 'summary'])->name('summary')->middleware('permission:core.ledger.vat.view');
    Route::get('/sales-register', [VatReportController::class, 'salesRegister'])->name('sales_register')->middleware('permission:core.ledger.vat.view');
    Route::get('/purchase-register', [VatReportController::class, 'purchaseRegister'])->name('purchase_register')->middleware('permission:core.ledger.vat.view');
});
