<?php

namespace App\Modules\SalonCommission\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SalonCommission\Models\CommissionRule;
use App\Modules\SalonCommission\Requests\CommissionRuleRequest;
use App\Modules\SalonCommission\Support\Rules;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonServices\Support\Staff;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** M42.04 Who gets what for which service, from a day on. Added by hand (batch 26). */
class CommissionRuleController extends Controller
{
    use RefusesCommission;

    public function index(): View
    {
        $business = CurrentBusiness::get();
        $rules = Rules::all($business)->load(['service', 'staff', 'creator:id,name']);
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        // Of the same thing for the same person only the latest that has begun is in force; the older ones are history.
        $now = $rules->filter(fn (CommissionRule $r) => $r->starts_on->toDateString() <= $today)->unique(fn (CommissionRule $r) => $r->key())->map->getKey()->all();

        return view('salon_commission::rules.index', [
            'rules' => $rules->groupBy(fn (CommissionRule $r) => $r->starts_on->toDateString() > $today ? 'later' : (in_array($r->getKey(), $now, true) ? 'now' : 'before')), 'today' => $today,
            'services' => Services::active($business)->mapWithKeys(fn (SalonService $s) => [(string) $s->getKey() => $s->label().' · '.$s->priceText()])->all(), 'staff' => Staff::active($business)->mapWithKeys(fn (SalonStaff $s) => [(string) $s->getKey() => $s->name])->all(),
            'kinds' => collect((array) SalonSettings::get('kinds'))->mapWithKeys(fn (string $k) => [$k => __('salon_services.kinds.'.$k)])->all(),
        ]);
    }

    public function store(CommissionRuleRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            Rules::add(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.salon_commission.rules')->with('success', __('salon_commission.done.rule'));
        });
    }

    public function takeBack(Request $request, CommissionRule $rule): RedirectResponse
    {
        return $this->doing(function () use ($request, $rule) {
            Rules::takeBack($rule, (string) $request->user()->getKey());

            return redirect()->route('panel.salon_commission.rules')->with('success', __('salon_commission.done.rule_back'));
        });
    }
}
