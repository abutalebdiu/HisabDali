<?php

// M02.01 Business details. Loaded by routes/panel.php inside its group:
// URL /panel/business, route names panel.business.*.

use App\Modules\Business\Controllers\BusinessProfileController;
use Illuminate\Support\Facades\Route;

Route::controller(BusinessProfileController::class)->prefix('business')->name('business.')->group(function () {
    Route::get('/', 'show')->middleware('permission:core.business.profile.view')->name('show');
    Route::get('/edit', 'edit')->middleware('permission:core.business.profile.update')->name('edit');
    Route::put('/', 'update')->middleware('permission:core.business.profile.update')->name('update');
});
