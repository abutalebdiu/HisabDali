<?php

// M52 Privacy of the book of a home and the AI switch (/panel/home_privacy). Added by hand (batch 32). Loaded by routes/panel.php inside its group.

use App\Modules\Home\Controllers\HomePrivacyController;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:M52', 'permission:home.personal.privacy.manage'])->controller(HomePrivacyController::class)->group(function () {
    Route::get('home_privacy', 'edit')->name('home_privacy.edit');
    Route::put('home_privacy', 'update')->name('home_privacy.update');
});
