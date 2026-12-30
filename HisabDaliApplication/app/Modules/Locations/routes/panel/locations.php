<?php

// M03.06 Dependent drop-down and search API for panel pages (any member of the open business;
// locations are platform data, BR-M03-01). Added by hand.
// Loaded by routes/panel.php: URL /panel/locations/api/..., route names panel.locations.api_children
// and panel.locations.api_search. Rate limit: config hisabdali.locations.api_per_minute (BR-M03.06-02).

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
