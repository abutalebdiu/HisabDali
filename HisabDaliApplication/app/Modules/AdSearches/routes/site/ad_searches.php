<?php

// M80.15 Kept searches of the ads. Added by hand (batch 24). Loaded by routes/site.php (Modules::routeFiles('site')).
// The button of a list leads to /account/ad_searches/new with the filters in the address, so signing in comes back to it.

use App\Modules\AdSearches\Controllers\AdSearchController;
use Illuminate\Support\Facades\Route;

Route::prefix('account/ad_searches')->name('account.ad_searches.')->controller(AdSearchController::class)->middleware('auth')->whereUuid('search')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/new', 'create')->name('create');
    Route::get('/{search}/open', 'open')->name('open');
    Route::middleware('throttle:30,1,ad_searches')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::put('/{search}', 'update')->name('update');
        Route::post('/{search}/set', 'set')->name('set');
        Route::post('/{search}/go_on', 'goOn')->name('go_on');
        Route::delete('/{search}', 'destroy')->name('destroy');
    });
});
