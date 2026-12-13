<?php

// M10.03 Link a party to a platform account: the person's side, on the website's account area.
// Added by hand (batch 8). Loaded by routes/site.php (Modules::routeFiles('site')): web middleware
// and auth; no business permission (it acts only on the person's own verified number and links).
//
//   GET  /account/party-links                       account.party_links.index
//   POST /account/party-links/{link}/accept         account.party_links.accept
//   POST /account/party-links/{link}/refuse         account.party_links.refuse
//   POST /account/party-links/{link}/end            account.party_links.end
//   GET  /account/party-links/{link}/statement      account.party_links.statement

use App\Modules\Parties\Controllers\MyPartyLinkController;
use Illuminate\Support\Facades\Route;

Route::prefix('account/party-links')->name('account.party_links.')->middleware('auth')->controller(MyPartyLinkController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/{link}/accept', 'accept')->whereUuid('link')->middleware('throttle:20,1')->name('accept');
    Route::post('/{link}/refuse', 'refuse')->whereUuid('link')->middleware('throttle:20,1')->name('refuse');
    Route::post('/{link}/end', 'end')->whereUuid('link')->middleware('throttle:20,1')->name('end');
    Route::get('/{link}/statement', 'statement')->whereUuid('link')->middleware('throttle:60,1')->name('statement');
});
