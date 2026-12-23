<?php

// M28.02 Alerts of the crop calendar and the weather (/panel/weather/alerts) and the next 14 days (/panel/weather/calendar).
// Added by hand (batch 25). Loaded by routes/panel.php inside its group. Only while M28 is on for the business.

use App\Modules\CropAlerts\Controllers\AgendaController;
use App\Modules\CropAlerts\Controllers\AlertController;
use App\Modules\CropAlerts\Controllers\AlertPersonController;
use App\Modules\CropAlerts\Controllers\AlertSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('weather')->name('crop_alerts.')->middleware(['module:M28', 'permission:agri.weather.forecast.view'])->group(function () {
    Route::get('/alerts', [AlertController::class, 'index'])->name('index');
    // Who may press: checked in the controller (any one of several keys).
    Route::post('/alerts/{alert}/mark', [AlertController::class, 'mark'])->name('mark')->whereUuid('alert');
    Route::get('/calendar', [AgendaController::class, 'index'])->name('agenda')->middleware('permission:agri.crop_cycle.schedule.view');

    Route::middleware('permission:agri.weather.alert.manage')->group(function () {
        Route::get('/alerts/settings', [AlertSettingsController::class, 'edit'])->name('settings');
        Route::put('/alerts/settings', [AlertSettingsController::class, 'update'])->name('settings.save');
        Route::post('/alerts/people', [AlertPersonController::class, 'store'])->name('people.store');
        Route::delete('/alerts/people/{person}', [AlertPersonController::class, 'destroy'])->name('people.destroy')->whereUuid('person');
    });
});
