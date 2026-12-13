<?php

// M26.07 Whole-business export for the Owner (PG-W21 → এক্সপোর্ট). Written by hand.
// Loaded by routes/panel.php (Modules::routeFiles) inside its group: URL /panel/data-exports,
// route names panel.data_exports.*. Permission core.security.business_data.export (owner only)
// plus the business's owner_id, checked in the controller so a refusal shows MSG-M26.07-14.
// The file itself is served by account.data_exports.download (signed link).

use App\Modules\DataExports\Controllers\BusinessExportController;
use Illuminate\Support\Facades\Route;

Route::prefix('data-exports')->name('data_exports.')->controller(BusinessExportController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/code', 'code')->middleware('throttle:10,1')->name('code');
    Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
    Route::post('/{export}/link', 'link')->whereUuid('export')->middleware('throttle:20,1')->name('link');
    Route::delete('/{export}', 'cancel')->whereUuid('export')->name('cancel');
});
