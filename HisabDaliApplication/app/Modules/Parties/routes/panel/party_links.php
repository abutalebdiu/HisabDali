<?php

// M10.03 Link a party to a platform account: business side (PG-A37 section "অ্যাপে যুক্ত").
// Added by hand (batch 8). Loaded inside the panel group (auth, business, "panel." names).
// Key core.party.party.link (Owner, Manager) is asked for in the batch 8 report.

use App\Modules\Parties\Controllers\PartyLinkController;
use Illuminate\Support\Facades\Route;

Route::prefix('parties/{party}/link')->name('party_links.')->controller(PartyLinkController::class)
    ->whereUuid('party')->middleware('permission:core.party.party.link')->group(function () {
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::post('/confirm', 'confirm')->name('confirm');
        Route::post('/same', 'same')->name('same');
        Route::patch('/', 'update')->name('update');
        Route::delete('/', 'destroy')->name('destroy');
    });
