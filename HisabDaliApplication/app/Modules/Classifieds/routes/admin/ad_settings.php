<?php

// M80.14 The rules, limits and switches of personal ads. Added by hand (batch 20). Loaded by routes/admin.php inside its group:
// URL /admin/settings/ads. The route names are those of batch 19; the old address leads here.

use App\Modules\Classifieds\Controllers\AdSettingsController;
use Illuminate\Support\Facades\Route;

Route::name('ads.')->controller(AdSettingsController::class)->group(function () {
    Route::get('/settings/ads', 'edit')->name('settings')->middleware('permission:admin.ad.view');
    Route::middleware('permission:admin.settings.update')->group(function () {
        Route::put('/settings/ads', 'update')->name('settings.save');
        Route::delete('/settings/ads/{group}', 'reset')->name('settings.reset')->where('group', '[a-z]+');
    });
});
Route::get('/ads/settings', fn () => redirect()->route('admin.ads.settings'))->name('ads.settings.old')->middleware('permission:admin.ad.view');
