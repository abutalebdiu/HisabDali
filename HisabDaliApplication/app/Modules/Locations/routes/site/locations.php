<?php

// M03.06 Dependent drop-down and search API for public pages (registration, checkout, the
// shop's district filter). Added by hand. NOT LOADED YET: routes/site.php does not load module
// route files. Once it does (Modules::routeFiles('site')), this gives URL /locations/api/...,
// route names locations.api_children and locations.api_search. Active place names only.

use App\Modules\Locations\Controllers\LocationApiController;
use App\Modules\Locations\Support\Levels;
use Illuminate\Support\Facades\Route;

Route::prefix('locations/api')->name('locations.')->controller(LocationApiController::class)
    ->middleware('throttle:'.config('hisabdali.locations.api_per_minute').',1')
    ->group(function () {
        Route::get('/search', 'search')->name('api_search');
        Route::get('/{level}', 'children')->where('level', Levels::PATTERN)->name('api_children');
        Route::get('/{level}/{id}', 'show')->where('level', Levels::PATTERN)->whereUuid('id')->name('api_show');
    });
