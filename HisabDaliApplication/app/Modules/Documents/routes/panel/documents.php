<?php

use App\Modules\Documents\Controllers\DocumentController;
use Illuminate\Support\Facades\Route;

// M34.01 Documents and photos. URL /panel/documents, route names panel.documents.*.
// Every route also checks the owner record's own view key in the controller.
Route::prefix('documents')->name('documents.')->group(function () {
    Route::get('/', [DocumentController::class, 'index'])->name('index')->middleware('permission:core.document.document.view');
    Route::get('/create', [DocumentController::class, 'create'])->name('create')->middleware('permission:core.document.document.create');
    Route::post('/', [DocumentController::class, 'store'])->name('store')->middleware(['permission:core.document.document.create', 'throttle:30,1']);
    Route::get('/{document}', [DocumentController::class, 'show'])->name('show')->middleware('permission:core.document.document.view');
    Route::get('/{document}/file', [DocumentController::class, 'file'])->name('file')->middleware('permission:core.document.document.view');
    Route::get('/{document}/edit', [DocumentController::class, 'edit'])->name('edit')->middleware('permission:core.document.document.update');
    Route::put('/{document}', [DocumentController::class, 'update'])->name('update')->middleware('permission:core.document.document.update');
    Route::delete('/{document}', [DocumentController::class, 'destroy'])->name('destroy')->middleware('permission:core.document.document.delete');
    Route::post('/{document}/restore', [DocumentController::class, 'restore'])->name('restore')->middleware('permission:core.document.document.delete');
});
