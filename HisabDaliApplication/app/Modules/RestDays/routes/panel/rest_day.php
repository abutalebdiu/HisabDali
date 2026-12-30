<?php

// M82.05 Close of the day of a restaurant: /panel/rest_day, names panel.rest_day.*. Loaded by routes/panel.php inside its group. Only
// while M82 is on. Added by hand (batch 46).

use App\Modules\RestDays\Controllers\RestDayController;
use Illuminate\Support\Facades\Route;

Route::get('/rest_day', RestDayController::class)->name('rest_day.index')->middleware(['module:M82', 'permission:service.restaurant.report.view']);
