<?php

namespace App\Modules\TravelCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\TravelCosts\Requests\CostStepRequest;
use App\Modules\TravelCosts\Support\Cancelling;
use App\Modules\TravelCosts\Support\Costs;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M44.05 "গ্রুপ বাতিল": the steps of a group that does not travel after all, on one page that shows what is left to do. Added by hand (batch 28). */
class GroupCancelController extends Controller
{
    use Tells;

    public function show(TravelGroup $travelGroup): View
    {
        $travelGroup->load(['operation', 'package']);

        return view('travel_costs::cancel', Cancelling::state($travelGroup) + [
            'group' => $travelGroup, 'left' => Costs::left($travelGroup), 'lost' => Costs::figures([$travelGroup])[(string) $travelGroup->getKey()]['lost'], 'accounts' => MoneyAccounts::options(), 'today' => TravelSettings::today(), 'key' => (string) Str::uuid(),
            'call' => Access::allows('service.travel.booking.view') && (Access::allows('service.travel.booking.manage') || Access::allows('service.travel.money.receive')),
        ]);
    }

    public function bookings(CostStepRequest $request, TravelGroup $travelGroup): RedirectResponse
    {
        return $this->step($travelGroup, function () use ($request, $travelGroup) {
            $n = Cancelling::bookings($travelGroup, $request->text('why'), (string) $request->user()->getKey());

            return __('travel_costs.done.bookings', ['n' => Display::number($n)]);
        }, 'bookings');
    }

    public function money(CostStepRequest $request, TravelGroup $travelGroup): RedirectResponse
    {
        return $this->step($travelGroup, function () use ($request, $travelGroup) {
            $shown = (array) $request->validated('held');
            $sums = collect((array) $request->validated('give'))->mapWithKeys(fn (string $id) => [strtolower($id) => (int) ($shown[$id] ?? 0)])->all();
            $done = Cancelling::giveBack($travelGroup, $sums, $request->text('account_id'), $request->text('day'), $request->text('form_key'), (string) $request->user()->getKey());

            return __('travel_costs.done.money', ['n' => Display::number($done['n']), 'amount' => Money::show($done['paisa'])]);
        }, 'money');
    }

    public function group(CostStepRequest $request, TravelGroup $travelGroup): RedirectResponse
    {
        return $this->step($travelGroup, function () use ($request, $travelGroup) {
            Cancelling::group($travelGroup, $request->text('why'), (string) $request->user()->getKey());

            return __('travel_costs.done.group');
        }, 'group');
    }

    /** @param \Closure(): string $do */
    private function step(TravelGroup $group, \Closure $do, string $part): RedirectResponse
    {
        $to = route('panel.travel_costs.cancel', $group);

        return $this->trying(fn () => redirect()->to($to)->with('success', $do()), $to.'#'.$part, 'step_'.$part);
    }
}
