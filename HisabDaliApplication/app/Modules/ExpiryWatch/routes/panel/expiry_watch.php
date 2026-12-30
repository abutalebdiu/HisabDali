<?php

// M60.04 Lots of a feed shop that are out of date or soon will be. URL /panel/expiry_watch, names panel.expiry_watch.*. Loaded by
// routes/panel.php inside its group. Written by hand (batch 37). Batch 45: for a vet clinic (M78) too; batch 46: for a pharmacy (M83).

use App\Modules\ExpiryWatch\Controllers\ExpiryWatchController;
use Illuminate\Support\Facades\Route;

Route::prefix('expiry_watch')->name('expiry_watch.')->controller(ExpiryWatchController::class)->middleware('module:M60,M78,M83')->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:core.inventory.lot.view');
    Route::get('/days', 'days')->name('days')->middleware('permission:core.business.settings.update');
    Route::put('/days', 'saveDays')->name('days.save')->middleware('permission:core.business.settings.update');
    Route::get('/{lot}/away', 'away')->name('away')->middleware('permission:core.inventory.stock.adjust')->whereUuid('lot');
    Route::post('/{lot}/away', 'throwAway')->name('away.store')->middleware('permission:core.inventory.stock.adjust')->whereUuid('lot');
});
