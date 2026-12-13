<?php

use Illuminate\Support\Facades\Route;

// Business owner's panel. URL /panel/..., route names panel.*.
// Each module made with "php artisan hisab:crud <name>" ('area' => 'panel')
// adds one file in routes/panel/, loaded here.
Route::prefix('panel')->name('panel.')->group(function () {
    Route::view('/', 'panel.home')->name('home');

    foreach (glob(__DIR__.'/panel/*.php') ?: [] as $moduleRoutes) {
        require $moduleRoutes;
    }
});
