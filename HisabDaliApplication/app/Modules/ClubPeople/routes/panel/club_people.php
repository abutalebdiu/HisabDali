<?php

// M51.01 People of a club: members and donors (/panel/club_members, /panel/club_donors; the pages of CommunityPeople with their own permissions and
// words, names panel.club_members.*, panel.club_donors.*) and subscriptions (/panel/club_dues, names panel.club_dues.*).
// Loaded by routes/panel.php inside its group. Only while M51 is on. Added by hand (batch 31).

use App\Modules\ClubPeople\Controllers\ClubDueController;
use App\Modules\CommunityPeople\Controllers\PeopleController;
use Illuminate\Support\Facades\Route;

foreach (['club_members' => 'community.club.member', 'club_donors' => 'community.club.donor'] as $name => $permission) {
    Route::prefix($name)->name($name.'.')->middleware('module:M51')->whereUuid('party')->controller(PeopleController::class)->group(function () use ($name, $permission) {
        Route::middleware('permission:'.$permission.'.manage')->group(function () use ($name) {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/pick', 'pick')->name('pick');
            Route::get('/many', 'many')->name('many');
            Route::post('/many', 'storeMany')->name('many.store');
            $name === 'club_members' && Route::post('/numbers', 'numbers')->name('numbers');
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

Route::prefix('club_dues')->name('club_dues.')->middleware(['module:M51', 'permission:community.club.member.view'])->whereUuid('party')->controller(ClubDueController::class)->group(function () {
    $manage = 'permission:community.club.member.manage';
    $record = 'permission:community.club.gift.record';

    Route::get('/', 'index')->name('index');
    Route::get('/paper', 'paper')->name('paper');
    Route::get('/set', 'set')->name('set')->middleware($manage);
    Route::post('/set', 'saveSet')->name('set.save')->middleware($manage);
    Route::get('/settings', 'settings')->name('settings')->middleware($manage);
    Route::put('/settings', 'saveSettings')->name('settings.update')->middleware($manage);
    Route::get('/sheet', 'sheet')->name('sheet')->middleware($record);
    Route::post('/sheet', 'collect')->name('collect')->middleware($record);
    Route::get('/{party}', 'show')->name('show');
    Route::post('/{party}/change', 'change')->name('change')->middleware($manage);
    Route::post('/{party}/opening', 'opening')->name('opening')->middleware($manage);
    Route::post('/{party}/stop', 'stop')->name('stop')->middleware($manage);
    Route::post('/{party}/let-off', 'letOff')->name('let_off')->middleware($manage);
});
