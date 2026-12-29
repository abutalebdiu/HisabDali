<?php

// M73.03 SMS to guardians of a school (/panel/school_messages) and of a coaching centre (/panel/coaching_messages): the same pages, the house is a
// default of each route. Loaded by routes/panel.php inside its group. Added by hand (batch 43).

use App\Modules\EduMessages\Controllers\EduMessageController;
use App\Modules\EduStudents\Support\Houses;
use Illuminate\Support\Facades\Route;

foreach (Houses::keys() as $house) {
    $before = count(Route::getRoutes()->getRoutes());

    Route::prefix($house.'_messages')->name($house.'_messages.')->middleware(['module:'.Houses::get($house)['module'], 'permission:'.Houses::key($house, 'message.send')])->whereUuid('receipt')->group(function () {
        Route::get('/', [EduMessageController::class, 'index'])->name('index');
        Route::post('/send', [EduMessageController::class, 'send'])->name('send')->middleware('throttle:30,1');
        Route::post('/settings', [EduMessageController::class, 'settings'])->name('settings');
        Route::post('/receipts/{receipt}', [EduMessageController::class, 'receipt'])->name('receipt')->middleware('throttle:60,1');
    });

    foreach (array_slice(Route::getRoutes()->getRoutes(), $before) as $route) {
        $route->defaults('house', $house);
    }
}
