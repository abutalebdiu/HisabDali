<?php

// M21.03 Products in front. Added by hand (batch 18). Loaded by routes/admin.php (Modules::routeFiles) inside its group:
// URL /admin/featured, route names admin.featured.*.

use App\Modules\Featured\Controllers\FeaturedController;
use Illuminate\Support\Facades\Route;

Route::prefix('featured')->name('featured.')->controller(FeaturedController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.featured.view');
    Route::get('/settings', 'settings')->name('settings')->middleware('permission:admin.featured.view');
    Route::put('/settings', 'saveSettings')->name('settings.save')->middleware('permission:admin.featured.update');
    Route::get('/create', 'create')->name('create')->middleware('permission:admin.featured.update');
    Route::post('/', 'store')->name('store')->middleware('permission:admin.featured.update');
    Route::get('/{featuredListing}', 'show')->whereUuid('featuredListing')->name('show')->middleware('permission:admin.featured.view');
    Route::patch('/{featuredListing}/approve', 'approve')->whereUuid('featuredListing')->name('approve')->middleware('permission:admin.featured.decide');
    Route::patch('/{featuredListing}/reject', 'reject')->whereUuid('featuredListing')->name('reject')->middleware('permission:admin.featured.decide');
    Route::patch('/{featuredListing}/stop', 'stop')->whereUuid('featuredListing')->name('stop')->middleware('permission:admin.featured.update');
});
