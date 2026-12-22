<?php

// M22.05 The person's own switch for news of HisabDali. Added by hand (batch 18). Loaded by routes/site.php (Modules::routeFiles).

use App\Modules\AreaMessages\Controllers\NewsStopController;
use Illuminate\Support\Facades\Route;

Route::post('account/news', NewsStopController::class)->name('account.news')->middleware(['auth', 'throttle:20,1']);
