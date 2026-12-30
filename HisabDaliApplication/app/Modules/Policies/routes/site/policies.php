<?php

// M24.04 The public pages of the policies (PG-W23, batch 49). Written by hand. Terms and privacy keep their short
// addresses (/terms, /privacy: site.terms, site.privacy in routes/site.php); every published or old version of all has its own.

use App\Modules\Policies\Controllers\PolicyPageController;
use App\Modules\Policies\Models\PolicyDocument;
use Illuminate\Support\Facades\Route;

Route::controller(PolicyPageController::class)->prefix('policies')->name('site.policy')->group(function () {
    Route::get('/{type}', 'show')->whereIn('type', PolicyDocument::TYPES);
    Route::get('/{type}/{version}', 'version')->whereIn('type', PolicyDocument::TYPES)->where('version', '[0-9]{1,2}\.[0-9]{1,2}')->name('.version');
});
