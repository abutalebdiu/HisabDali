<?php

// M04.03 Unit values for one business (page "এককের মাপ", part of PG-A61).
// Loaded by routes/panel.php: URL /panel/unit-values, route names panel.unit_values.*.
// Everyone who can see the business details can see the values; only the
// owner can set them (SRS M04.03 §7: owner only).

use App\Modules\UnitConversions\Controllers\BusinessUnitController;
use Illuminate\Support\Facades\Route;

Route::controller(BusinessUnitController::class)->prefix('unit-values')->name('unit_values.')->group(function () {
    Route::get('/', 'index')->middleware('permission:core.business.profile.view')->name('index');
    Route::get('/{unit:key}', 'edit')->middleware('permission:core.business.settings.update')->name('edit');
    Route::post('/{unit:key}', 'store')->middleware('permission:core.business.settings.update')->name('store');
});
