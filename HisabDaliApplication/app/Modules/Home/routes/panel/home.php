<?php

// M52 Privacy of the book of a home and the AI switch (/panel/home_privacy). Added by hand (batch 32). Loaded by routes/panel.php inside its group.

use App\Modules\Home\Controllers\HomePrivacyController;
use Illuminate\Support\Facades\Route;

// Batch 33: a mess (M54) and a landlord (M55) have the page too; each owner has the key of the own module.
Route::middleware(['module:M52,M54,M55,M56', 'permission:home.personal.privacy.manage,home.mess.privacy.manage,home.rent.privacy.manage,home.assistant.privacy.manage'])->controller(HomePrivacyController::class)->group(function () {
    Route::get('home_privacy', 'edit')->name('home_privacy.edit');
    Route::put('home_privacy', 'update')->name('home_privacy.update');
});
