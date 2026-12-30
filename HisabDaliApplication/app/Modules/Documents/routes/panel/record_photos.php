<?php

// Photos of an entry: field work (M41.02), a recurring bill (M13.13), an expense or a settlement (M13.17). URL
// /panel/record_photos, route names panel.record_photos.*. No permission on the routes: each photo follows the rights on
// its record (Documents\Support\RecordPhotos). No crud file: there is no list of its own. Added by hand (batch 50).

use App\Modules\Documents\Controllers\RecordPhotoController;
use App\Modules\Documents\Support\RecordPhotos;
use Illuminate\Support\Facades\Route;

Route::prefix('record_photos')->name('record_photos.')->controller(RecordPhotoController::class)->whereUuid(['document', 'record'])->group(function () {
    Route::get('/{document}', 'show')->name('show');
    Route::post('/{type}/{record}', 'store')->name('store')->whereIn('type', RecordPhotos::TYPES)->middleware('throttle:30,1');
    Route::delete('/{document}', 'destroy')->name('destroy');
});
