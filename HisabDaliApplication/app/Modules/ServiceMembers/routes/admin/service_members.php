<?php

// M81.16 Members of services. Added by hand (batch 48). Loaded by routes/admin.php (Modules::routeFiles) inside its group:
// URL /admin/service_members, route names admin.service_members.*.

use App\Modules\ServiceMembers\Controllers\AdminMemberController;
use Illuminate\Support\Facades\Route;

Route::prefix('service_members')->name('service_members.')->controller(AdminMemberController::class)->whereUuid('membership')->group(function () {
    Route::middleware('permission:admin.service_member.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/settings', 'settings')->name('settings');
        Route::get('/{membership}', 'show')->name('show');
    });
    Route::middleware('permission:admin.service_member.update')->group(function () {
        Route::put('/settings', 'saveSettings')->name('settings.save');
        Route::patch('/{membership}/approve', 'approve')->name('approve');
        Route::patch('/{membership}/reject', 'reject')->name('reject');
        Route::patch('/{membership}/end', 'end')->name('end');
        Route::patch('/{membership}/give-back', 'giveBack')->name('give_back');
    });
});
