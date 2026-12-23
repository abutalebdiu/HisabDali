<?php

// M27.01 A first idea from pictures of a sick plant. Added by hand (batch 25). Loaded by routes/panel.php inside its group:
// /panel/crop_photos, only while M27 is on for the business. The model is looked up in the open business only.

use App\Modules\CropPhotos\Controllers\CropPhotoController;
use Illuminate\Support\Facades\Route;

Route::prefix('crop_photos')->name('crop_photos.')->controller(CropPhotoController::class)->middleware(['module:M27', 'permission:agri.advice.photo.create'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create');
    Route::post('/', 'store')->name('store')->middleware('throttle:10,1,crop-photos');
    Route::get('/{cropPhoto}', 'show')->name('show')->whereUuid('cropPhoto');
    Route::post('/{cropPhoto}/ask', 'ask')->name('ask')->whereUuid('cropPhoto')->middleware('throttle:10,1,crop-photos');
    Route::post('/{cropPhoto}/answer', 'answer')->name('answer')->whereUuid('cropPhoto');
    Route::delete('/{cropPhoto}', 'destroy')->name('destroy')->whereUuid('cropPhoto');
    // A counter of its own, as the list shows several of them.
    Route::get('/{cropPhoto}/pictures/{page}', 'picture')->name('picture')->whereUuid('cropPhoto')->whereNumber('page')->middleware('throttle:240,1,crop-photo-files');
});
