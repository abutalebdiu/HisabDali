<?php

// M36.07 The business's AI usage this month. Added by hand.
// Loaded by routes/panel.php: URL /panel/ai/usage (page) and /panel/ai/usage.json (the app's figures),
// route names panel.ai_usage.show and panel.ai_usage.json.
// New key ai.assistant.usage.view (see the batch report, Permissions rows). The Owner holds every key.

use App\Modules\Ai\Controllers\AiUsageController;
use App\Modules\Ai\Support\AiKeys;
use Illuminate\Support\Facades\Route;

Route::get('/ai/usage', [AiUsageController::class, 'show'])->name('ai_usage.show')->middleware('permission:'.AiKeys::USAGE_VIEW);
Route::get('/ai/usage.json', [AiUsageController::class, 'json'])->name('ai_usage.json')->middleware('permission:'.AiKeys::USAGE_VIEW);
