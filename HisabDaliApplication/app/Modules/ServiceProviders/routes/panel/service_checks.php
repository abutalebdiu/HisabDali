<?php

// M81.10 What HisabDali looks at before a provider is let in, and afterwards. Added by hand (batch 23). Loaded by routes/panel.php inside its
// group: /panel/service_checks, route names panel.service_checks.*. Only while M81 is on for the business (/panel/modules).

use App\Modules\ServiceProviders\Controllers\ProviderCheckController;
use App\Modules\ServiceProviders\Models\ProviderPaper;
use Illuminate\Support\Facades\Route;

Route::prefix('service_checks')->name('service_checks.')->controller(ProviderCheckController::class)->middleware(['module:M81', 'permission:commerce.service.profile.view'])->group(function () {
    Route::get('/', 'index')->name('index');

    Route::middleware('permission:commerce.service.profile.manage')->group(function () {
        // Their own photo, which buyers see too; a police clearance or a licence is never given back.
        Route::get('/photo/{state}', 'photo')->name('photo')->whereIn('state', [ProviderPaper::WAITING, ProviderPaper::PASSED]);
        Route::post('/photo/public', 'photoPublic')->name('photo_public');
        Route::post('/terms', 'terms')->name('terms');
        Route::post('/papers/{kind}', 'send')->name('send')->whereIn('kind', ProviderPaper::KINDS)->middleware('throttle:10,1');
        Route::delete('/papers/{kind}', 'takeBack')->name('take_back')->whereIn('kind', ProviderPaper::KINDS);
    });
});
