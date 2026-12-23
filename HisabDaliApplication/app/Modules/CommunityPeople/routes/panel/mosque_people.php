<?php

// M48.01 Members and donors of a mosque (/panel/mosque_members, /panel/mosque_donors; names panel.mosque_members.*, panel.mosque_donors.*).
// The same pages twice, each with its own permissions. Loaded by routes/panel.php inside its group. Only while M48 is on. Added by hand (batch 29).

use App\Modules\CommunityPeople\Controllers\PeopleController;
use Illuminate\Support\Facades\Route;

foreach (['mosque_members' => 'community.mosque.member', 'mosque_donors' => 'community.mosque.donor'] as $name => $permission) {
    Route::prefix($name)->name($name.'.')->middleware('module:M48')->whereUuid('party')->controller(PeopleController::class)->group(function () use ($name, $permission) {
        Route::middleware('permission:'.$permission.'.manage')->group(function () use ($name) {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/pick', 'pick')->name('pick');
            Route::get('/many', 'many')->name('many');
            Route::post('/many', 'storeMany')->name('many.store');
            $name === 'mosque_members' && Route::post('/numbers', 'numbers')->name('numbers');
            Route::get('/{party}/edit', 'edit')->name('edit');
            Route::put('/{party}', 'update')->name('update');
            Route::post('/{party}/end', 'end')->name('end');
            Route::post('/{party}/resume', 'resume')->name('resume');
        });

        Route::middleware('permission:'.$permission.'.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/print', 'paper')->name('print');
            Route::get('/{party}', 'show')->name('show');
        });
    });
}
