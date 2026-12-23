<?php

// M28.01 The weather of the farm (/panel/weather). Added by hand (batch 25). Loaded by routes/panel.php inside its group. Only while M28 is on for the business.

use App\Modules\Weather\Controllers\WeatherController;
use Illuminate\Support\Facades\Route;

Route::get('weather', [WeatherController::class, 'index'])->name('weather.index')->middleware(['module:M28', 'permission:agri.weather.forecast.view', 'throttle:60,1,weather']);
