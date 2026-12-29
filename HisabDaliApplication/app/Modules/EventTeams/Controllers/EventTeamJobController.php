<?php

namespace App\Modules\EventTeams\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EventCosts\Controllers\CostPages;
use App\Modules\EventCosts\Requests\EventCostRequest;
use App\Modules\EventCosts\Support\CostSettings;
use App\Modules\EventTeams\Models\EventTeamJob;
use App\Modules\EventTeams\Support\Teams;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M68.04 A team is asked for an event, its state, and its bill. Added by hand (batch 40). */
class EventTeamJobController extends Controller
{
    use CostPages;

    public function store(EventCostRequest $request): RedirectResponse
    {
        $booking = self::bookingOf($request->validated('event'));

        return $this->doing(function () use ($request, $booking) {
            $job = Teams::job($booking, null, $request->job(), (string) $request->user()->getKey());
            $other = Teams::twice(collect([$job]))[(string) $job->getKey()] ?? null;
            $words = __('event_teams.done.asked', ['name' => $job->team->party?->name]).($other === null ? '' : ' '.__('event_teams.twice', ['name' => $job->team->party?->name, 'other' => $other]));

            return redirect()->route('panel.event_costs.event', $booking)->with('success', $words);
        });
    }

    public function update(EventCostRequest $request, EventTeamJob $eventTeamJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $eventTeamJob) {
            Teams::job(self::bookingOf($eventTeamJob->operation_id), $eventTeamJob, $request->job(), (string) $request->user()->getKey());

            return redirect()->route('panel.event_costs.event', $eventTeamJob->operation_id)->with('success', __('ui.updated', ['item' => __('event_teams.job')]));
        });
    }

    public function bill(EventTeamJob $eventTeamJob): View
    {
        return view('event_teams::bill', self::money() + ['job' => $eventTeamJob->load(['team.party', 'voucher']), 'booking' => self::bookingOf($eventTeamJob->operation_id), 'today' => CostSettings::today(), 'key' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid()]);
    }

    public function storeBill(EventCostRequest $request, EventTeamJob $eventTeamJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $eventTeamJob) {
            $voucher = Teams::bill($eventTeamJob, $request->cost(), (string) $request->user()->getKey(), $request->file('photo'));

            return redirect()->route('panel.event_costs.event', $eventTeamJob->operation_id)->with('success', __('event_teams.done.billed', ['number' => $voucher->number]));
        });
    }
}
