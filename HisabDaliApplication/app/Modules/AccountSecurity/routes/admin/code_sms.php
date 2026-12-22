<?php

// M01.01 Codes by SMS: can the server send, what went, the limits. Added by hand (batch 19). Loaded by routes/admin.php inside its group.

use App\Modules\AccountSecurity\Controllers\Admin\CodeSmsController;
use Illuminate\Support\Facades\Route;

Route::prefix('code_sms')->name('code_sms.')->controller(CodeSmsController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.sms.view');
    Route::put('/', 'update')->name('update')->middleware('permission:admin.code_sms.update');
});
