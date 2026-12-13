<?php

use App\Http\Controllers\Panel\BusinessSwitchController;
use App\Http\Controllers\Panel\SoonController;
use App\Support\Modules\Modules;
use Illuminate\Support\Facades\Route;

// Business panel (W-PANEL). URL /panel/..., route names panel.*.
// Needs a signed-in person ("auth") with an active membership; "business"
// opens the business they picked last (App\Http\Middleware\OpenBusiness).
// Each module in app/Modules keeps its panel routes in
// app/Modules/<Module>/routes/panel/*.php, loaded here (FOLDER_STRUCTURE.md).
Route::prefix('panel')->name('panel.')->middleware(['auth', 'business'])->group(function () {
    // M23.03: the dashboard is built from registered cards (app/Modules/Reports).
    Route::get('/', \App\Modules\Reports\Controllers\DashboardController::class)->name('home');
    Route::post('/switch', BusinessSwitchController::class)->name('switch');
    // Menus whose pages come in a later step.
    Route::get('/soon/{menu}', SoonController::class)->where('menu', '[a-z0-9-]+')->name('soon');

    foreach (Modules::routeFiles('panel') as $moduleRoutes) {
        require $moduleRoutes;
    }
});
