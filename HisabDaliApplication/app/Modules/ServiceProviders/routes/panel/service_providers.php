<?php

// M81.02, M81.03 The provider's own pages. Added by hand (batch 22). Loaded by routes/panel.php inside its group: /panel/service_provider,
// /panel/service_prices and /panel/service_times. Only while M81 is on for the business (/panel/modules).

use App\Modules\ServiceProviders\Controllers\ProviderController;
use App\Modules\ServiceProviders\Controllers\ProviderPriceController;
use App\Modules\ServiceProviders\Controllers\ProviderTimeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:M81', 'permission:commerce.service.profile.view'])->group(function () {
    Route::get('/service_provider', [ProviderController::class, 'show'])->name('service_provider.show');
    Route::get('/service_prices', [ProviderPriceController::class, 'index'])->name('service_prices.index');
    Route::get('/service_times', [ProviderTimeController::class, 'index'])->name('service_times.index');

    Route::middleware('permission:commerce.service.profile.manage')->group(function () {
        Route::put('/service_provider', [ProviderController::class, 'save'])->name('service_provider.save');
        Route::put('/service_provider/areas', [ProviderController::class, 'areas'])->name('service_provider.areas');
        Route::post('/service_provider/rest', [ProviderController::class, 'rest'])->name('service_provider.rest');
        Route::post('/service_provider/send', [ProviderController::class, 'send'])->name('service_provider.send')->middleware('throttle:10,1');
        Route::put('/service_prices', [ProviderPriceController::class, 'save'])->name('service_prices.save');
        Route::put('/service_prices/rates', [ProviderPriceController::class, 'rates'])->name('service_prices.rates');
        Route::put('/service_times', [ProviderTimeController::class, 'week'])->name('service_times.week');
        Route::post('/service_times/days', [ProviderTimeController::class, 'dayOff'])->name('service_times.day_off');
        Route::delete('/service_times/days/{day}', [ProviderTimeController::class, 'dayBack'])->name('service_times.day_back')->whereUuid('day');
    });
});
