<?php

// M31.07 Form schemas (added by hand, batch 8).
// Loaded by routes/panel.php inside its group (auth, business; names panel.*):
//   GET  /panel/api/forms                               panel.api_forms.index
//   GET  /panel/api/forms/{entity}/{type?}              panel.api_forms.show
//   POST /panel/api/forms/validate/{entity}/{type?}     panel.api_forms.validate
// Every member may read: the answer holds only labels and rules.

use App\Modules\Forms\Controllers\FormSchemaController;
use Illuminate\Support\Facades\Route;

Route::controller(FormSchemaController::class)->prefix('api/forms')->name('api_forms.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('validate/{entity}/{type?}', 'validate')
        ->where(['entity' => '[a-z_]{2,40}', 'type' => '[a-z0-9_]{2,40}'])
        ->middleware('throttle:120,1')
        ->name('validate');
    Route::get('{entity}/{type?}', 'show')
        ->where(['entity' => '[a-z_]{2,40}', 'type' => '[a-z0-9_]{2,40}'])
        ->name('show');
});
