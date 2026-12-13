<?php

// M01.07 Help, tutorial and feedback in the web panel (twin of PG-A67), added by hand.
// Loaded by routes/panel.php inside its group (auth, business open):
//   /panel/help                    panel.help.index   (?q=, ?screen=PG-W13 from a page's "?")
//   /panel/help/{article}          panel.help.show
//   /panel/help/{article}/vote     panel.help.vote
//   /panel/feedback                panel.feedback.index   "আমার মতামত"
//   /panel/feedback/create         panel.feedback.create  "মতামত পাঠান" (?screen=, ?module=, ?category=)
//   /panel/feedback                panel.feedback.store
//   /panel/api/help/bundle         panel.api_help.bundle     the app's GET /help/bundle
//   /panel/api/feedback            panel.api_help.feedback (GET) and panel.api_help.feedback_store (POST),
//                                  the app's GET and POST /me/feedback
// No business permission: help and feedback are for every signed-in user (SRS §7).

use App\Modules\Help\Controllers\HelpApiController;
use App\Modules\Help\Controllers\HelpController;
use App\Modules\Help\Controllers\MyFeedbackController;
use Illuminate\Support\Facades\Route;

Route::controller(HelpController::class)->prefix('help')->name('help.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{appHelpArticle}', 'show')->whereUuid('appHelpArticle')->name('show');
    Route::post('/{appHelpArticle}/vote', 'vote')->whereUuid('appHelpArticle')->middleware('throttle:30,1')->name('vote');
});

Route::controller(MyFeedbackController::class)->prefix('feedback')->name('feedback.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create');
    Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
});

Route::controller(HelpApiController::class)->prefix('api')->name('api_help.')->group(function () {
    Route::get('/help/bundle', 'bundle')->name('bundle');
    Route::get('/feedback', 'index')->name('feedback');
    Route::post('/feedback', 'store')->middleware('throttle:30,1')->name('feedback_store');
});
