<?php

// M26.07 "আমার তথ্য" (PG-W24): a person's own data export, on the website's account area.
// Written by hand (a person may have no business). Loaded by routes/site.php
// (Modules::routeFiles('site')). Web middleware (session, CSRF, language) and auth; no
// permission (FR-M26.07-01). Not blocked by a pending re-consent or a suspended business
// (FR-M26.07-04): keep these names in any consent-block exemption list.
//
//   GET    /account/my-data                              account.data_exports.index
//   POST   /account/my-data/exports                      account.data_exports.store
//   POST   /account/my-data/exports/{export}/link        account.data_exports.link      (counts one download, then redirects)
//   GET    /account/my-data/exports/{export}/download    account.data_exports.download  (signed, 10 minutes; personal and business copies)
//   DELETE /account/my-data/exports/{export}             account.data_exports.cancel

use App\Modules\DataExports\Controllers\MyDataController;
use Illuminate\Support\Facades\Route;

Route::prefix('account/my-data')->name('account.data_exports.')->middleware('auth')->controller(MyDataController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/exports', 'store')->middleware('throttle:10,1')->name('store');
    Route::post('/exports/{export}/link', 'link')->whereUuid('export')->middleware('throttle:20,1')->name('link');
    Route::get('/exports/{export}/download', 'download')->whereUuid('export')->middleware('signed')->name('download');
    Route::delete('/exports/{export}', 'cancel')->whereUuid('export')->name('cancel');
});
