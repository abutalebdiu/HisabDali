<?php

// M54.02 Meals of everybody (/panel/mess_meals) and the own page of a member (/panel/my_mess). Added by hand (batch 33).
// Loaded by routes/panel.php inside its group. Only while M54 is on.

use App\Modules\MessMeals\Controllers\MealController;
use App\Modules\MessMeals\Controllers\MyMessController;
use Illuminate\Support\Facades\Route;

Route::prefix('mess_meals')->name('mess_meals.')->middleware(['module:M54', 'permission:home.mess.meal.view'])->controller(MealController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/month', 'month')->name('month');
    Route::get('/print', 'paper')->name('print');
    Route::get('/export', 'export')->name('export');

    Route::middleware('permission:home.mess.meal.record')->group(function () {
        Route::post('/', 'save')->name('save');
        Route::get('/week', 'week')->name('week');
        Route::post('/week', 'saveWeek')->name('week.save');
        Route::get('/open', 'open')->name('open');
        Route::post('/open', 'saveOpen')->name('open.save');
    });

    Route::middleware('permission:home.mess.account.manage')->group(function () {
        Route::get('/settings', 'settings')->name('settings');
        Route::put('/settings', 'saveSettings')->name('settings.save');
    });
});

Route::prefix('my_mess')->name('my_mess.')->middleware(['module:M54', 'permission:home.mess.own.view'])->controller(MyMessController::class)->group(function () {
    Route::get('/', 'index')->name('index');

    Route::middleware('permission:home.mess.own.record')->group(function () {
        Route::post('/', 'save')->name('save');
        Route::post('/off', 'off')->name('off');
        Route::post('/again', 'again')->name('again');
        Route::post('/usual', 'usual')->name('usual');
    });
});
