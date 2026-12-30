<?php

// M10.05 The account of one party behind the link of an SMS. Added by hand (batch 50). Loaded by routes/site.php: URL /h/{code}, route name
// party_statement.short; short, because an SMS is paid by its letters. Nobody signs in; limited for each network address: high for all codes together, low for wrong ones (batch 51, in the controller).

use App\Modules\Parties\Controllers\StatementLinkController;
use App\Modules\Parties\Support\PartiesSettings;
use App\Modules\Parties\Support\StatementLinks;
use Illuminate\Support\Facades\Route;

Route::get('/h/{code}', [StatementLinkController::class, 'show'])->name('party_statement.short')->where('code', '[A-Za-z0-9]{'.StatementLinks::LENGTH.'}')
    ->middleware('throttle:'.(int) PartiesSettings::get('statement_link.per_minute').',1,party-statement');
