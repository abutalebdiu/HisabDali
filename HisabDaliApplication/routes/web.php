<?php

use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

/*
| Three areas, one route file each (see FOLDER_STRUCTURE.md):
|   routes/site.php   public website:  /, /features, /pricing, /shop, /login ...
|   routes/panel.php  business owner's panel: /panel/...   (names panel.*)
|   routes/admin.php  HisabDali admin panel:  /admin/...   (names admin.*)
*/
require __DIR__.'/site.php';
require __DIR__.'/panel.php';
require __DIR__.'/admin.php';

// Language switch: /lang/bn or /lang/en.
Route::get('/lang/{locale}', LocaleController::class)->name('locale.switch');

// M01.07: help articles for the signed-out app pages (public bundle).
Route::get('/help/bundle', [\App\Modules\Help\Controllers\HelpApiController::class, 'publicBundle'])->middleware('throttle:60,1')->name('help.bundle');

// M26.03 health checks for the hosting's monitor.
Route::get('/health/live', [\App\Modules\SystemHealth\Controllers\HealthController::class, 'live'])->name('health.live');
Route::get('/health/ready', [\App\Modules\SystemHealth\Controllers\HealthController::class, 'ready'])->middleware('throttle:120,1')->name('health.ready');
