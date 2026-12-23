<?php

// M27.03 Diseases, pests and other harms: checked entries for the farmer. Added by hand (batch 25). Loaded by routes/panel.php
// inside its group: /panel/farm_knowledge, only while M27 is on for the business.

use App\Modules\FarmKnowledge\Controllers\KnowledgeController;
use Illuminate\Support\Facades\Route;

Route::prefix('farm_knowledge')->name('farm_knowledge.')->controller(KnowledgeController::class)->group(function () {
    Route::middleware(['module:M27', 'permission:agri.advice.knowledge.view'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{entry}', 'show')->whereUuid('entry')->name('show');
        Route::get('/{entry}/print', 'print')->whereUuid('entry')->name('print');
        Route::post('/{entry}/report', 'report')->whereUuid('entry')->middleware('throttle:20,1,farm-knowledge-report')->name('report');
    });
    // The pictures are also shown beside a picture of a crop, an expert's answer and a treatment of an animal: the controller asks for one of those rights.
    Route::get('/{entry}/photos/{photo}', 'photo')->whereUuid(['entry', 'photo'])->name('photo');
});
