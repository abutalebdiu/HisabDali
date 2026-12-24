<?php

// M48.06 The accounts a mosque shows to everybody (/panel/mosque_public, names panel.mosque_public.*): prepare a month, the approval of the
// committee, take back, paper for the notice board. Added by hand (batch 30). Only while M48 is on. The pages open for whoever prepares or
// approves (the controller asks for one of the two); each step has its own permission.

use App\Modules\MosquePublic\Controllers\MosquePublicController;
use Illuminate\Support\Facades\Route;

Route::prefix('mosque_public')->name('mosque_public.')->middleware('module:M48')->controller(MosquePublicController::class)
    ->whereUuid('account')->where(['month' => '20\d{2}-(?:0[1-9]|1[0-2])'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/month/{month}', 'month')->name('month');
        Route::get('/version/{account}', 'show')->name('show');
        Route::get('/version/{account}/print', 'paper')->name('print');

        Route::middleware('permission:community.mosque.public.prepare')->group(function () {
            Route::post('/month/{month}', 'store')->name('store');
            Route::post('/version/{account}/drop', 'drop')->name('drop');
        });
        Route::middleware('permission:community.mosque.public.approve')->group(function () {
            Route::post('/version/{account}/approve', 'approve')->name('approve');
            Route::post('/version/{account}/withdraw', 'withdraw')->name('withdraw');
        });
    });
