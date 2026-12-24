<?php

// M51.02 Money from abroad for clubs, NGOs and trusts (/admin/club_foreign): shut until a legal opinion is written down. Added by hand (batch 31).
// Loaded by routes/admin.php inside its group. Super, operations and support look; only super writes, and ForeignChecks asks that again.

use App\Modules\ClubGifts\Controllers\ClubForeignCheckController;
use Illuminate\Support\Facades\Route;

Route::prefix('club_foreign')->name('club_foreign.')->controller(ClubForeignCheckController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:admin.club_foreign.view');
    Route::post('/', 'open')->name('open')->middleware('permission:admin.club_foreign.update');
    Route::post('/{check}/shut', 'shut')->whereUuid('check')->name('shut')->middleware('permission:admin.club_foreign.update');
});
