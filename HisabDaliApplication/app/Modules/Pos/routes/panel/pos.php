<?php

// M14.01 POS counter, M14.02 barcode labels and receipt, M14.03 retail / wholesale price. Written by hand
// (batch 9). Every route needs module M14 on (module:M14 → App\Modules\Sync\Middleware\RequireModule: off →
// back to the dashboard with "module off", JSON 403 MODULE_DISABLED) before the permission check.
// Loaded by routes/panel.php (Modules::routeFiles) inside its group: URLs /panel/pos/..., names panel.pos.*.
// New keys commerce.pos.sale.create/.view and commerce.pos.label.print are asked for in wiring A.md.

use App\Modules\Pos\Controllers\LabelController;
use App\Modules\Pos\Controllers\PosController;
use App\Modules\Pos\Controllers\PosSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('pos')->name('pos.')->middleware('module:M14')->group(function () {
    Route::get('/', [PosController::class, 'index'])->name('index')->middleware('permission:commerce.pos.sale.create');

    // Before /{outlet} so "labels" and "receipt" are not read as an outlet id (outlet ids are uuids too).
    Route::get('/labels', [LabelController::class, 'create'])->name('labels')->middleware('permission:commerce.pos.label.print');
    Route::get('/labels/print', [LabelController::class, 'print'])->name('labels_print')->middleware('permission:commerce.pos.label.print');
    Route::get('/receipt/{voucher}', [PosController::class, 'receipt'])->name('receipt')->whereUuid('voucher')->middleware('permission:commerce.pos.sale.view');

    // Added by hand (batch 10): M14.06 selling without internet, and the owner's POS settings (M14.05, M14.06).
    Route::get('/sw.js', [PosController::class, 'worker'])->name('worker')->middleware('permission:commerce.pos.sale.create');
    Route::get('/offline', [PosController::class, 'offline'])->name('offline')->middleware('permission:commerce.pos.sale.view');
    Route::get('/settings', [PosSettingsController::class, 'edit'])->name('settings')->middleware('permission:core.business.settings.update');
    Route::put('/settings', [PosSettingsController::class, 'update'])->name('settings_update')->middleware('permission:core.business.settings.update');
    Route::get('/{outlet}/catalogue', [PosController::class, 'catalogue'])->name('catalogue')->whereUuid('outlet')->middleware('permission:commerce.pos.sale.create');

    Route::get('/{outlet}', [PosController::class, 'screen'])->name('screen')->whereUuid('outlet')->middleware('permission:commerce.pos.sale.create');
    Route::get('/{outlet}/rate', [PosController::class, 'rate'])->name('rate')->whereUuid('outlet')->middleware('permission:commerce.pos.sale.create');
    Route::post('/{outlet}/quote', [PosController::class, 'quote'])->name('quote')->whereUuid('outlet')->middleware('permission:commerce.pos.sale.create');
    Route::post('/{outlet}', [PosController::class, 'store'])->name('store')->whereUuid('outlet')->middleware('permission:commerce.pos.sale.create');
});
