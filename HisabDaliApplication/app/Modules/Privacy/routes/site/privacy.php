<?php

// M26.04 "আমার সম্মতি" and the person's data requests. Written by hand (the generator's
// routes/panel/consents.php moved here: a person may have no business).
// Web middleware (session, CSRF, language) and auth.
//
//   GET    /account/consents                  account.consents.index
//   POST   /account/consents/agree            account.consents.agree         (new terms or privacy version)
//   POST   /account/consents/optional         account.consents.optional      (AI entry, offers: on or off)
//   POST   /account/consents/guardian-code    account.consents.guardian_code (minors: guardian's code)
//   POST   /account/consents/came-of-age      account.consents.came_of_age   (under 18 before, 18 now; batch 49)
//   GET    /account/before                    account.ask.show               (what is asked before the account opens; batch 49)
//   POST   /account/before[/code, /later]     account.ask.store, .code, .later
//   POST   /account/data-requests             account.data_requests.store

use App\Modules\Privacy\Controllers\ConsentController;
use App\Modules\Privacy\Controllers\DataRequestController;
use App\Modules\Privacy\Controllers\FirstAskController;
use Illuminate\Support\Facades\Route;

Route::prefix('account')->name('account.')->middleware('auth')->group(function () {
    Route::controller(ConsentController::class)->prefix('consents')->name('consents.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/agree', 'agree')->middleware('throttle:20,1')->name('agree');
        Route::post('/optional', 'optional')->middleware('throttle:20,1')->name('optional');
        Route::post('/guardian-code', 'guardianCode')->middleware('throttle:10,1')->name('guardian_code');
        Route::post('/came-of-age', 'cameOfAge')->middleware('throttle:10,1')->name('came_of_age');
    });

    // The page before the account (middleware AskFirst).
    Route::controller(FirstAskController::class)->prefix('before')->name('ask.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::post('/code', 'code')->middleware('throttle:10,1')->name('code');
        Route::post('/later', 'later')->middleware('throttle:20,1')->name('later');
    });

    Route::post('/data-requests', [DataRequestController::class, 'store'])->middleware('throttle:10,1')->name('data_requests.store');
});
