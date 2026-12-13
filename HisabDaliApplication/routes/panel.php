<?php

use App\Http\Controllers\Panel\BusinessSwitchController;
use App\Http\Controllers\Panel\DashboardController;
use App\Http\Controllers\Panel\SoonController;
use Illuminate\Support\Facades\Route;

// Business panel (W-PANEL). URL /panel/..., route names panel.*.
// Needs a signed-in person ("auth") with an active membership; "business"
// opens the business they picked last (App\Http\Middleware\OpenBusiness).
// Each module made with "php artisan hisab:crud <name>" ('area' => 'panel')
// adds one file in routes/panel/, loaded here.
Route::prefix('panel')->name('panel.')->middleware(['auth', 'business'])->group(function () {
    Route::get('/', DashboardController::class)->name('home');
    Route::post('/switch', BusinessSwitchController::class)->name('switch');
    // Menus whose pages come in a later step.
    Route::get('/soon/{menu}', SoonController::class)->where('menu', '[a-z0-9-]+')->name('soon');

    foreach (glob(__DIR__.'/panel/*.php') ?: [] as $moduleRoutes) {
        require $moduleRoutes;
    }
});
