<?php

// M47.04 The team and the subcontractors of a freelancer or an IT agency. Added by hand (batch 29). Loaded by routes/panel.php inside
// its group: /panel/free_team, names panel.free_team.*. Only while M47 is on for the business. "mine" is for the person behind the login.

use App\Modules\FreeTeam\Controllers\MyTeamPayController;
use App\Modules\FreeTeam\Controllers\TeamController;
use App\Modules\FreeTeam\Controllers\TeamPayController;
use App\Modules\FreeTeam\Controllers\TeamReportController;
use App\Modules\FreeTeam\Controllers\TeamWorkController;
use Illuminate\Support\Facades\Route;

Route::prefix('free_team')->name('free_team.')->middleware('module:M47')->group(function () {
    Route::get('/mine', [MyTeamPayController::class, 'index'])->name('mine');

    Route::middleware('permission:service.freelance.team.view')->group(function () {
        Route::get('/', [TeamController::class, 'index'])->name('index');
        Route::get('/people/{person}', [TeamController::class, 'show'])->name('person')->whereUuid('person');
        Route::get('/payments', [TeamPayController::class, 'index'])->name('payments');
        Route::get('/payments/{run}', [TeamPayController::class, 'show'])->name('payment')->whereUuid('run');
        Route::get('/slips/{payment}', [TeamPayController::class, 'slip'])->name('slip')->whereUuid('payment');
        Route::get('/report', [TeamReportController::class, 'report'])->name('report');
    });

    Route::middleware('permission:service.freelance.team.pay')->group(function () {
        Route::get('/pay', [TeamPayController::class, 'create'])->name('pay');
        Route::post('/pay', [TeamPayController::class, 'store'])->name('pay.store');
    });

    Route::middleware('permission:service.freelance.team.manage')->group(function () {
        Route::post('/people', [TeamController::class, 'store'])->name('person.store');
        Route::put('/people/{person}', [TeamController::class, 'update'])->name('person.update')->whereUuid('person');
        Route::post('/people/{person}/away', [TeamController::class, 'away'])->name('person.away')->whereUuid('person');
        Route::post('/people/{person}/works', [TeamWorkController::class, 'agree'])->name('work.store')->whereUuid('person');
        Route::post('/works/{work}/state', [TeamWorkController::class, 'state'])->name('work.state')->whereUuid('work');
        Route::get('/people/{person}/earn', [TeamWorkController::class, 'create'])->name('earn')->whereUuid('person');
        Route::post('/people/{person}/earn', [TeamWorkController::class, 'store'])->name('earn.store')->whereUuid('person');
        Route::post('/earnings/{earning}/undo', [TeamWorkController::class, 'undo'])->name('earn.undo')->whereUuid('earning');
        Route::post('/slips/{payment}/undo', [TeamPayController::class, 'undo'])->name('slip.undo')->whereUuid('payment');
        Route::post('/payments/{run}/undo', [TeamPayController::class, 'undoAll'])->name('payment.undo')->whereUuid('run');
    });
});
