<?php

// M19.05 to M19.07 The delivery agent's own pages, with the same login as the account pages. Added by hand (batch 17). Loaded by
// routes/site.php. AgentAccess says who may see them; with the service off only an agent with unfinished work.

use App\Modules\Agents\Controllers\AgentApplyController;
use App\Modules\Agents\Controllers\AgentJobController;
use App\Modules\Agents\Controllers\AgentMoneyController;
use App\Modules\Agents\Support\AgentSettings;
use Illuminate\Support\Facades\Route;

$send = 'throttle:'.(int) AgentSettings::get('send_per_minute').',1,agent';

Route::middleware('auth')->prefix('agent')->name('agent.')->group(function () use ($send) {
    Route::controller(AgentApplyController::class)->group(function () use ($send) {
        Route::get('/apply', 'show')->name('apply');
        Route::post('/apply', 'store')->name('apply.store')->middleware($send);
        Route::get('/papers/{kind}', 'paper')->name('paper')->whereIn('kind', ['photo', 'nid_front', 'nid_back']);
        Route::get('/me', 'edit')->name('me');
        Route::put('/me', 'update')->name('me.save')->middleware($send);
        Route::post('/rest', 'rest')->name('rest')->middleware($send);
    });
    Route::controller(AgentJobController::class)->group(function () use ($send) {
        Route::get('/', 'home')->name('home');
        Route::prefix('jobs/{job}')->name('jobs.')->whereUuid('job')->group(function () use ($send) {
            Route::get('/', 'show')->name('show');
            Route::get('/photo', 'photo')->name('photo');
            Route::middleware($send)->group(function () {
                Route::post('/take', 'take')->name('take');
                Route::post('/refuse', 'refuse')->name('refuse');
                Route::post('/give-up', 'giveUp')->name('give_up');
                Route::post('/fetched', 'fetched')->name('fetched');
                Route::post('/delivered', 'delivered')->name('delivered');
                Route::post('/not-given', 'notGiven')->name('not_given');
                Route::post('/bring-back', 'bringBack')->name('bring_back');
            });
        });
    });
    Route::controller(AgentMoneyController::class)->group(function () use ($send) {
        Route::get('/money', 'index')->name('money');
        Route::get('/money/{seller}', 'create')->name('money.create')->whereUuid('seller');
        Route::post('/money/{seller}', 'store')->name('money.store')->whereUuid('seller')->middleware($send);
        Route::post('/settlements/{settlement}/withdraw', 'withdraw')->name('money.withdraw')->whereUuid('settlement')->middleware($send);
        Route::post('/settlements/{settlement}/answer', 'answer')->name('money.answer')->whereUuid('settlement')->middleware($send);
        Route::get('/income', 'income')->name('income');
        Route::get('/income.csv', 'csv')->name('income.csv');
    });
});
