<?php

// M22.02 A buyer's own notices on the website. Added by hand (batch 17). Loaded by routes/site.php (Modules::routeFiles('site')).

use App\Modules\Notifications\Controllers\MyNoticeController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('account/notices')->controller(MyNoticeController::class)->group(function () {
    Route::get('/', 'index')->name('account.notices');
    Route::post('/read-all', 'readAll')->name('account.notices.read_all')->middleware('throttle:30,1');
    Route::get('/{notice}', 'open')->name('account.notices.open')->whereUuid('notice');
});
