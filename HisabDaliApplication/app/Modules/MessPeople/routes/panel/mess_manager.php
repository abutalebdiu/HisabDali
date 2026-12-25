<?php

// M54.06 Who runs the mess and handing it over. Written by hand (batch 33). The paper of a handover and "বুঝে নিলাম" are open to everybody of the
// mess with a login; the controller lets in whose paper it is and who sees the accounts of all. Only while M54 is on.

use App\Modules\MessPeople\Controllers\MessManagerController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M54')->controller(MessManagerController::class)->prefix('mess_manager')->name('mess_manager.')->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:home.mess.member.view');
    Route::get('/hand', 'hand')->name('hand')->middleware('permission:home.mess.manager.change');
    Route::post('/hand', 'store')->name('store')->middleware('permission:home.mess.manager.change');
    Route::get('/{messManager}', 'paper')->name('paper')->whereUuid('messManager')->middleware('permission:home.mess.own.view');
    Route::post('/{messManager}/accept', 'accept')->name('accept')->whereUuid('messManager')->middleware('permission:home.mess.own.view');
});
