<?php

// M03.10 Saved addresses. Added by hand (batch 13): "hisab:crud addresses" makes panel routes; a person's addresses
// belong to their website account, so they are here. Loaded by routes/site.php (Modules::routeFiles('site')); signed in,
// no business needed. Own rows only. Gives /account/addresses (account.addresses.*) and /account/api/me/addresses
// (account.api.addresses*).

use App\Modules\Addresses\Controllers\AddressApiController;
use App\Modules\Addresses\Controllers\AddressController;
use Illuminate\Support\Facades\Route;

Route::prefix('account')->name('account.')->middleware('auth')->whereUuid('address')->group(function () {
    Route::controller(AddressController::class)->prefix('addresses')->name('addresses.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::get('/{address}/edit', 'edit')->name('edit');
        Route::put('/{address}', 'update')->middleware('throttle:30,1')->name('update');
        Route::post('/{address}/default', 'makeDefault')->middleware('throttle:30,1')->name('default');
        Route::delete('/{address}', 'destroy')->middleware('throttle:30,1')->name('destroy');
    });

    Route::controller(AddressApiController::class)->prefix('api/me/addresses')->name('api.')->group(function () {
        Route::get('/', 'index')->name('addresses');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('addresses_store');
        Route::patch('/{address}', 'update')->middleware('throttle:30,1')->name('addresses_update');
        Route::delete('/{address}', 'destroy')->middleware('throttle:30,1')->name('addresses_destroy');
    });
});
