<?php

// M24.06 The front pages of the website and the shop. Added by hand (batch 15). Loaded by routes/admin.php inside its group: URL
// /admin/home_content, route names admin.home_content.*; the questions are the generated /admin/home_faqs.

use App\Modules\HomeContent\Controllers\HomeContentController;
use Illuminate\Support\Facades\Route;

Route::prefix('home_content')->name('home_content.')->controller(HomeContentController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.shop_front.view');
    Route::get('/preview/{page}', 'preview')->whereIn('page', ['site', 'shop'])->name('preview')->middleware('permission:admin.shop_front.update');
    Route::put('/', 'update')->name('update')->middleware('permission:admin.shop_front.update');
    Route::delete('/', 'reset')->name('reset')->middleware('permission:admin.shop_front.update');
});
