<?php

// M42.01 Services, prices, staff and hours of a salon. Added by hand (batch 26). Loaded by routes/panel.php inside its
// group: /panel/salon_services, names panel.salon_services.*. Only while M42 is on for the business (/panel/modules).

use App\Modules\SalonServices\Controllers\SalonServiceController;
use App\Modules\SalonServices\Controllers\SalonSettingsController;
use App\Modules\SalonServices\Controllers\SalonStaffController;
use Illuminate\Support\Facades\Route;

Route::prefix('salon_services')->name('salon_services.')->middleware(['module:M42', 'permission:service.salon.service.view'])->group(function () {
    Route::get('/', [SalonServiceController::class, 'index'])->name('index');
    Route::get('/print', [SalonServiceController::class, 'print'])->name('print');
    Route::get('/staff', [SalonStaffController::class, 'index'])->name('staff.index');

    Route::middleware('permission:service.salon.service.manage')->group(function () {
        Route::controller(SalonServiceController::class)->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/samples', 'samples')->name('samples');
            Route::post('/samples', 'takeSamples')->name('samples.take');
            Route::get('/prices', 'prices')->name('prices');
            Route::put('/prices', 'savePrices')->name('prices.save');
            Route::get('/{salon_service}/edit', 'edit')->name('edit')->whereUuid('salon_service');
            Route::put('/{salon_service}', 'update')->name('update')->whereUuid('salon_service');
            Route::post('/{salon_service}/off', 'off')->name('off')->whereUuid('salon_service');
            Route::post('/{salon_service}/on', 'on')->name('on')->whereUuid('salon_service');
        });

        Route::prefix('staff')->name('staff.')->controller(SalonStaffController::class)->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/take/{employee}', 'take')->name('take')->whereUuid('employee');
            Route::get('/{salon_staff}/edit', 'edit')->name('edit')->whereUuid('salon_staff');
            Route::put('/{salon_staff}', 'update')->name('update')->whereUuid('salon_staff');
            Route::post('/{salon_staff}/off', 'off')->name('off')->whereUuid('salon_staff');
            Route::post('/{salon_staff}/on', 'on')->name('on')->whereUuid('salon_staff');
            Route::post('/{salon_staff}/days', 'dayOff')->name('days.store')->whereUuid('salon_staff');
            Route::delete('/{salon_staff}/days/{off}', 'dropDay')->name('days.destroy')->whereUuid(['salon_staff', 'off']);
        });

        Route::get('/settings', [SalonSettingsController::class, 'edit'])->name('settings');
        Route::put('/settings', [SalonSettingsController::class, 'update'])->name('settings.save');
    });
});
