<?php

// What people send to HisabDali from the website: contact page and services. Added by hand (batch 20). Loaded by routes/admin.php inside
// its group: URL /admin/site_messages, route names admin.site_messages.*; a message is found by its number.

use App\Modules\SiteMessages\Controllers\AdminSiteMessageController;
use Illuminate\Support\Facades\Route;

Route::prefix('site_messages')->name('site_messages.')->controller(AdminSiteMessageController::class)->where(['message' => '(MS|SB)-[0-9]{2,6}-[0-9]{4,}'])->group(function () {
    Route::middleware('permission:admin.site_message.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{message}', 'show')->name('show');
    });
    Route::middleware('permission:admin.site_message.update')->group(function () {
        Route::post('/{message}', 'work')->name('work');
        Route::post('/{message}/number', 'number')->name('number');
    });
});
