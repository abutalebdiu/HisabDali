<?php

namespace App\Modules\GarageMechanics\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Budgets\Support\Months;
use App\Modules\GarageMechanics\Models\GarageCommission;
use App\Modules\GarageMechanics\Models\GarageCommissionRule;
use App\Modules\GarageMechanics\Requests\GarageCommissionRuleRequest;
use App\Modules\GarageMechanics\Support\MechanicMonth;
use App\Modules\GarageMechanics\Support\Mechanics;
use App\Modules\GarageMechanics\Support\Rules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M84.04 Rules of commission (/panel/garage_commission), written by who sets wages; and a mechanic's own work and commission (/panel/garage_mine). Added by hand (batch 47). */
class GarageCommissionController extends Controller
{
    use MechanicPages;

    public function index(): View
    {
        $business = self::business();
        $day = Months::today()->toDateString();

        return view('garage_mechanics::rules', ['rules' => Rules::all($business), 'now' => Rules::today($business, $day), 'used' => Rules::used($business), 'names' => Mechanics::options($business), 'manage' => self::mayManage(), 'today' => $day, 'waiting' => GarageCommission::query()->standing()->whereNull('rule_id')->count(), 'since' => GarageCommission::query()->standing()->whereNull('rule_id')->min('bill_on')]);
    }

    public function store(GarageCommissionRuleRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            Rules::add(self::business(), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.garage_commission.index')->with('success', __('garage_commission.done.rule'));
        });
    }

    public function destroy(string $rule): RedirectResponse
    {
        return $this->doing(function () use ($rule) {
            Rules::remove(self::business(), GarageCommissionRule::query()->findOrFail($rule));

            return redirect()->route('panel.garage_commission.index')->with('success', __('garage_commission.done.rule_gone'));
        });
    }

    /** The own work of the person behind the login; nobody else's, whatever is asked. */
    public function mine(Request $request): View
    {
        $business = self::business();
        $me = Mechanics::ofUser($business, (string) $request->user()->getKey());
        $month = self::month($request);

        return view('garage_mechanics::mine', ['me' => $me, 'month' => $month] + ($me === null ? [] : MechanicMonth::of($business, $me, $month)));
    }
}
