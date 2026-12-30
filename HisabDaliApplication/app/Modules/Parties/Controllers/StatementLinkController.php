<?php

namespace App\Modules\Parties\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartiesSettings;
use App\Modules\Parties\Support\StatementLinks;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

/**
 * M10.05 The page behind the link of a statement SMS, and "stop the link" on
 * the party's page. No sign-in, no script, nothing to load, never kept by the
 * browser or a search engine; an unknown, old or stopped link is one and the
 * same page. Written by hand (batch 50).
 */
class StatementLinkController extends Controller
{
    public function show(string $code): Response
    {
        $data = StatementLinks::open($code);

        // Batch 51: many people of one phone company have one address, so a right code is never held up by the wrong ones of somebody else.
        // Who guesses is stopped after a few in a minute; the route itself keeps a high limit for all together.
        if ($data === null) {
            $key = 'party-statement-wrong|'.request()->ip();
            abort_if(RateLimiter::tooManyAttempts($key, max(1, (int) PartiesSettings::get('statement_link.wrong_per_minute'))), 429);
            RateLimiter::hit($key, 60);
        }

        return response($data === null ? view('parties::statement_links.gone') : view('parties::statement_links.show', $data), $data === null ? 404 : 200)->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
        ]);
    }

    public function stop(Party $party): RedirectResponse
    {
        // As on his page: the name of somebody the reader may not see is not told.
        abort_unless(Party::query()->shown()->whereKey($party->getKey())->exists(), 404);

        if (StatementLinks::stop($party) > 0) {
            Audit::record('core.party.statement_link.stopped', $party, summary: __('statement_links.audit_stopped', ['name' => $party->name], 'bn'));
        }

        return redirect()->route('panel.parties.show', $party)->with('success', __('statement_links.stopped', ['name' => $party->name]));
    }
}
