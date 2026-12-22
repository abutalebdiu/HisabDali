<?php

// M13.20 The end of the year. Added by hand (batch 21). Loaded by routes/panel.php inside its group: URL /panel/year_close,
// route names panel.year_close.*. {year} is the first day of the year, 2026-07-01.

use App\Modules\YearClose\Controllers\YearCloseController;
use Illuminate\Support\Facades\Route;

Route::prefix('year_close')->name('year_close.')->controller(YearCloseController::class)->group(function () {
    $day = '\d{4}-\d{2}-\d{2}';

    Route::middleware('permission:core.ledger.year.view')->group(function () use ($day) {
        Route::get('/', 'index')->name('index');
        Route::get('/{year}', 'show')->name('show')->where('year', $day);
        Route::get('/{year}/opening', 'opening')->name('opening')->where('year', $day);
    });

    Route::middleware('permission:core.ledger.year.close')->group(function () use ($day) {
        Route::put('/month', 'month')->name('month');
        Route::post('/{year}/close', 'close')->name('close')->where('year', $day);
        Route::post('/{year}/seen', 'seen')->name('seen')->where('year', $day);
    });

    Route::post('/{year}/reopen', 'reopen')->name('reopen')->where('year', $day)->middleware('permission:core.ledger.year.reopen');
});
