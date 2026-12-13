<?php

namespace App\Modules\Farm\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Modules\Farm\Requests\LeaseReturnRequest;
use App\Modules\Farm\Requests\LeaseTermsRequest;
use App\Modules\Farm\Support\LeaseTerms;
use App\Support\Access\Access;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * M05.03 Lease rent of a plot (PG-A19 card "লিজের শর্ত"): add or change
 * the rent terms, "নবায়ন" and "জমি ফেরত দিয়েছি". The rent is the plot's
 * lease_due schedule (LeaseTerms). Only for a plot held on lease.
 * Added by hand.
 */
class LeaseController extends Controller
{
    public function edit(Asset $plot): View
    {
        $this->leased($plot);
        $current = LeaseTerms::current($plot);
        abort_unless(Access::allows($current ? 'agri.farm.lease.update' : 'agri.farm.lease.create'), 403);

        $from = (string) $plot->typeAttribute('lease_from', '');
        $timing = (string) $plot->typeAttribute('rent_timing', 'advance');
        $freq = $current ? (((array) $current->getAttribute('attributes'))['rent_freq'] ?? 'yearly') : 'yearly';
        $dates = $from !== '' ? LeaseTerms::periodDates($from, $plot->typeAttribute('lease_to') ?: null, $freq, $timing) : [];

        return view('farm::plots.lease', [
            'plot' => $plot,
            'renew' => false,
            'values' => [
                'rent_amount' => $current ? $current->amount() : null,
                'rent_freq' => $freq,
                'next_due_on' => $current?->starts_on?->toDateString() ?? LeaseTerms::defaultNext($dates),
                'remind_before_days' => $current?->remind_before_days ?? (int) config('hisabdali.farm.lease.remind_before_days', 7),
            ],
            'dates' => $dates,
        ]);
    }

    public function update(LeaseTermsRequest $request, Asset $plot): RedirectResponse
    {
        $this->leased($plot);
        abort_unless(Access::allows(LeaseTerms::current($plot) ? 'agri.farm.lease.update' : 'agri.farm.lease.create'), 403);

        $schedule = LeaseTerms::save($plot, $request->terms());

        return redirect()->route('panel.plots.show', $plot)->with('success', __('plots.lease.terms_saved', [
            'date' => $schedule->next_due_on ? Display::date($schedule->next_due_on) : '—',
            'amount' => Display::money($schedule->amount_paisa / 100),
        ]));
    }

    /** "নবায়ন": defaults are the day after the old lease_to and the same rent and timing (§3 step 6). */
    public function renewForm(Asset $plot): View
    {
        $this->leased($plot);
        $current = LeaseTerms::current($plot);
        $oldTo = $plot->typeAttribute('lease_to');
        $from = $oldTo ? CarbonImmutable::parse($oldTo)->addDay()->toDateString() : CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $to = CarbonImmutable::parse($from)->addYear()->subDay()->toDateString();
        $timing = (string) $plot->typeAttribute('rent_timing', 'advance');
        $freq = $current ? (((array) $current->getAttribute('attributes'))['rent_freq'] ?? 'yearly') : 'yearly';

        return view('farm::plots.lease', [
            'plot' => $plot,
            'renew' => true,
            'values' => [
                'lease_from' => $from,
                'lease_to' => $to,
                'rent_timing' => $timing,
                'rent_amount' => $current?->amount(),
                'rent_freq' => $freq,
                'next_due_on' => LeaseTerms::periodDates($from, $to, $freq, $timing)[0] ?? $from,
                'remind_before_days' => $current?->remind_before_days ?? (int) config('hisabdali.farm.lease.remind_before_days', 7),
            ],
            'dates' => [],
        ]);
    }

    public function renew(LeaseTermsRequest $request, Asset $plot): RedirectResponse
    {
        $this->leased($plot);
        $terms = $request->terms();
        LeaseTerms::renew($plot, $terms);

        return redirect()->route('panel.plots.show', $plot)->with('success', __('plots.lease.renewed', [
            'from' => Display::date(CarbonImmutable::parse($terms['lease_from'])),
            'to' => $terms['lease_to'] ? Display::date(CarbonImmutable::parse($terms['lease_to'])) : '—',
            'amount' => Display::money($terms['rent_amount_paisa'] / 100),
        ]));
    }

    /** "জমি ফেরত দিয়েছি" (MSG-M05.03-07 asked on the page, MSG-M05.03-19). */
    public function returned(LeaseReturnRequest $request, Asset $plot): RedirectResponse
    {
        $this->leased($plot);
        $on = (string) $request->validated('returned_on');
        LeaseTerms::returned($plot, $on);

        return redirect()->route('panel.plots.show', $plot)->with('success', __('plots.lease.returned', ['date' => Display::date(CarbonImmutable::parse($on))]));
    }

    private function leased(Asset $plot): void
    {
        abort_unless($plot->isLand() && $plot->isActive() && $plot->ownership === 'lease' && LeaseTerms::available(), 404);
    }
}
