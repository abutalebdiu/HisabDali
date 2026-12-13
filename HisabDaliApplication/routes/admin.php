<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use Illuminate\Support\Facades\Route;

// HisabDali admin panel (W-ADMIN). URL /admin/..., route names admin.*.
// Separate sign-in ("admin" guard, FR-M24.01-14): mobile and password, then
// the authenticator code. Every other page needs "admin.access".
// Each module made with "php artisan hisab:crud <name>" ('area' => 'admin')
// adds one file in routes/admin/, loaded here.
Route::prefix('admin')->name('admin.')->group(function () {
    Route::controller(AuthController::class)->group(function () {
        Route::middleware('guest:admin')->group(function () {
            Route::get('/login', 'login')->name('login');
            Route::post('/login', 'loginStore')->middleware('throttle:20,1')->name('login.store');
        });
        Route::middleware('auth:admin')->group(function () {
            Route::get('/verify', 'mfa')->name('mfa');
            Route::post('/verify', 'mfaStore')->middleware('throttle:20,1')->name('mfa.store');
            Route::post('/logout', 'logout')->name('logout');
        });
    });

    Route::middleware('admin.access')->group(function () {
        Route::get('/', DashboardController::class)->name('home');
        Route::get('/verify/recovery-codes', [AuthController::class, 'recoveryCodes'])->name('mfa.codes');

        foreach (glob(__DIR__.'/admin/*.php') ?: [] as $moduleRoutes) {
            require $moduleRoutes;
        }
    });
});
