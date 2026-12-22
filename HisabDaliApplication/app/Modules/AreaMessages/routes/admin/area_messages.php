<?php

// M22.05 Messages to everybody in a place. Added by hand (batch 18). Loaded by routes/admin.php (Modules::routeFiles) inside its
// group: URL /admin/area_messages, route names admin.area_messages.*. Who writes one cannot approve it (AreaMessages::approve).

use App\Modules\AreaMessages\Controllers\AreaMessageController;
use Illuminate\Support\Facades\Route;

Route::prefix('area_messages')->name('area_messages.')->controller(AreaMessageController::class)->group(function () {
    Route::middleware('permission:admin.area_message.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/settings', 'settings')->name('settings');
        Route::get('/{areaMessage}', 'show')->whereUuid('areaMessage')->name('show');
    });

    Route::middleware('permission:admin.area_message.write')->group(function () {
        Route::get('/place', 'place')->name('place');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{areaMessage}/edit', 'edit')->whereUuid('areaMessage')->name('edit');
        Route::put('/{areaMessage}', 'update')->whereUuid('areaMessage')->name('update');
        Route::delete('/{areaMessage}', 'destroy')->whereUuid('areaMessage')->name('destroy');
        Route::post('/{areaMessage}/ask', 'ask')->whereUuid('areaMessage')->name('ask');
    });

    Route::middleware('permission:admin.area_message.approve')->group(function () {
        Route::put('/settings', 'saveSettings')->name('settings.save');
        Route::post('/{areaMessage}/approve', 'approve')->whereUuid('areaMessage')->name('approve');
        Route::post('/{areaMessage}/reject', 'reject')->whereUuid('areaMessage')->name('reject');
        Route::post('/{areaMessage}/go-on', 'goOn')->whereUuid('areaMessage')->name('go_on');
        Route::post('/{areaMessage}/stop', 'stop')->whereUuid('areaMessage')->name('stop');
        Route::post('/{areaMessage}/cancel', 'cancel')->whereUuid('areaMessage')->name('cancel');
    });
});
