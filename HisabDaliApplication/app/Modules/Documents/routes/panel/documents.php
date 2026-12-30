<?php

use App\Modules\Documents\Controllers\DocumentController;
use App\Modules\Documents\Controllers\DocumentExpiryController;
use App\Modules\Documents\Controllers\DocumentRenewController;
use App\Modules\ModuleRegistry\Middleware\ModuleNotClosed;
use Illuminate\Support\Facades\Route;

// M34.01 Documents and photos. URL /panel/documents, route names panel.documents.*.
// Every route also checks the owner record's own view key in the controller.
// Batch 11: the expiry page and its settings (M34.02, M34.04), renewing a paper, and stopping its reminders.
Route::prefix('documents')->name('documents.')->group(function () {
    Route::get('/', [DocumentController::class, 'index'])->name('index')->middleware('permission:core.document.document.view');
    Route::get('/create', [DocumentController::class, 'create'])->name('create')->middleware('permission:core.document.document.create');
    Route::post('/', [DocumentController::class, 'store'])->name('store')->middleware(['permission:core.document.document.create', 'throttle:30,1']);

    Route::get('/expiry', [DocumentExpiryController::class, 'index'])->name('expiry')->middleware('permission:core.document.document.view');
    Route::get('/expiry/export', [DocumentExpiryController::class, 'export'])->name('expiry_export')->middleware(['permission:core.document.document.view', 'permission:core.report.report.export', 'throttle:20,1']);
    Route::get('/expiry/print', [DocumentExpiryController::class, 'print'])->name('expiry_print')->middleware(['permission:core.document.document.view', 'permission:core.report.report.export', 'throttle:20,1']);
    Route::get('/expiry/settings', [DocumentExpiryController::class, 'settings'])->name('expiry_settings')->middleware([ModuleNotClosed::class.':M34', 'permission:core.business.settings.update']);
    Route::put('/expiry/settings', [DocumentExpiryController::class, 'updateSettings'])->name('expiry_settings_update')->middleware([ModuleNotClosed::class.':M34', 'permission:core.business.settings.update']);

    Route::get('/{document}', [DocumentController::class, 'show'])->name('show')->middleware('permission:core.document.document.view');
    Route::get('/{document}/file', [DocumentController::class, 'file'])->name('file')->middleware('permission:core.document.document.view');
    Route::get('/{document}/renew', [DocumentRenewController::class, 'create'])->name('renew')->middleware('permission:core.document.document.create');
    Route::post('/{document}/renew', [DocumentRenewController::class, 'store'])->name('renew_store')->middleware(['permission:core.document.document.create', 'throttle:30,1']);
    Route::patch('/{document}/watch', [DocumentRenewController::class, 'watch'])->name('watch')->middleware('permission:core.document.document.update');
    Route::get('/{document}/edit', [DocumentController::class, 'edit'])->name('edit')->middleware('permission:core.document.document.update');
    Route::put('/{document}', [DocumentController::class, 'update'])->name('update')->middleware('permission:core.document.document.update');
    Route::delete('/{document}', [DocumentController::class, 'destroy'])->name('destroy')->middleware('permission:core.document.document.delete');
    Route::post('/{document}/restore', [DocumentController::class, 'restore'])->name('restore')->middleware('permission:core.document.document.delete');
});
