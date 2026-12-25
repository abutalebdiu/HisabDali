<?php

// M53.05 The summary of a month of a family (/panel/family_summary, names panel.family_summary.*). Added by hand (batch 33). Loaded by routes/panel.php
// inside its group; only while M53 is on. Every level may open it; what each reads is asked of Family\Support\FamilyRights inside.

use App\Modules\FamilySummary\Controllers\FamilySummaryController;
use Illuminate\Support\Facades\Route;

Route::controller(FamilySummaryController::class)->prefix('family_summary')->name('family_summary.')->middleware(['module:M53', 'permission:home.family.summary.view'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/print', 'paper')->name('print');
    Route::get('/export', 'export')->name('export');

    // The word and the switch are the head's.
    Route::middleware('permission:home.family.member.manage')->group(function () {
        Route::post('/word', 'word')->name('word');
        Route::post('/setting', 'setting')->name('setting');
    });
});
