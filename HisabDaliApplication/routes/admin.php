<?php

use Illuminate\Support\Facades\Route;

// HisabDali admin panel. URL /admin/..., route names admin.*.
// Each module made with "php artisan hisab:crud <name>" ('area' => 'admin')
// adds one file in routes/admin/, loaded here.
Route::prefix('admin')->name('admin.')->group(function () {
    Route::view('/', 'admin.home')->name('home');

    foreach (glob(__DIR__.'/admin/*.php') ?: [] as $moduleRoutes) {
        require $moduleRoutes;
    }
});
