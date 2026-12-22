<?php

// M36.04 Questions about the books. Added by hand (batch 16). Loaded by routes/panel.php inside its group: URL /panel/ai_questions,
// route names panel.ai_questions.*. The module (M36) and the consent are looked at by the page and by the AI gateway; what an
// answer may show by QuestionTools.

use App\Modules\AiQuestions\Controllers\AiQuestionController;
use App\Modules\AiQuestions\Support\AiQuestionSettings;
use Illuminate\Support\Facades\Route;

Route::prefix('ai_questions')->name('ai_questions.')->middleware('permission:ai.assistant.question.create')->controller(AiQuestionController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store')->middleware('throttle:'.(int) AiQuestionSettings::get('send_per_minute').',1');
    Route::get('/{aiQuestion}', 'show')->name('show')->whereUuid('aiQuestion');
    Route::post('/{aiQuestion}/choose', 'choose')->name('choose')->whereUuid('aiQuestion');
    Route::post('/{aiQuestion}/rate', 'rate')->name('rate')->whereUuid('aiQuestion');
});
