<?php

// M28.01 The weather service (/admin/weather). Added by hand (batch 25). Loaded by routes/admin.php inside its group, route names admin.weather.*.

use App\Modules\Weather\Controllers\WeatherAdminController;
use Illuminate\Support\Facades\Route;

Route::prefix('weather')->name('weather.')->controller(WeatherAdminController::class)->middleware('permission:admin.weather.view')->group(function () {
    Route::get('/', 'index')->name('index');

    Route::middleware('permission:admin.weather.update')->group(function () {
        Route::put('/service', 'service')->name('service');
        Route::put('/settings', 'settings')->name('settings');
        Route::post('/test', 'test')->name('test')->middleware('throttle:5,1,weather-test');
    });
});
