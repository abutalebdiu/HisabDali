<?php

// M65.02 Cash in and cash out of an agent (/panel/mfs_entries, names panel.mfs_entries.*). Loaded by routes/panel.php inside its group.
// Only while M65 is on. Taking back: with the key to it, or the person's own last entry within some minutes. Added by hand (batch 39).

use App\Modules\MfsEntries\Controllers\MfsEntryController;
use Illuminate\Support\Facades\Route;

Route::prefix('mfs_entries')->name('mfs_entries.')->controller(MfsEntryController::class)->middleware('module:M65')->group(function () {
    Route::middleware('permission:commerce.mfs_agent.entry.create')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/total', 'total')->name('total');
        Route::post('/total', 'storeTotal')->name('total.store');
    });
    Route::post('/{mfsEntry}/undo', 'undo')->name('undo')->whereUuid('mfsEntry')->middleware('permission:commerce.mfs_agent.entry.create,commerce.mfs_agent.entry.manage');

    Route::middleware('permission:commerce.mfs_agent.float.view')->group(function () {
        Route::get('/all', 'all')->name('all');
        Route::get('/report', 'report')->name('report');
    });
});
