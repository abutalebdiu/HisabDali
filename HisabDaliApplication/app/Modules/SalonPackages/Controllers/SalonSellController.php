<?php

namespace App\Modules\SalonPackages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SalonPackages\Controllers\Concerns\SaysNo;
use App\Modules\SalonPackages\Models\SalonPlan;
use App\Modules\SalonPackages\Requests\SalonSellRequest;
use App\Modules\SalonPackages\Support\Buyers;
use App\Modules\SalonPackages\Support\Cards;
use App\Modules\SalonPackages\Support\Packages;
use App\Modules\SalonPackages\Support\PlanException;
use App\Modules\SalonPackages\Support\Plans;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M42.03 Sell a package or a card on one page: what, to whom, how paid. Added by hand (batch 26). */
class SalonSellController extends Controller
{
    use SaysNo;

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $party = Str::isUuid($request->query('party')) ? Party::query()->find($request->query('party')) : null;

        return view('salon_packages::sell', [
            'plans' => Plans::active($business), 'planId' => (string) old('plan_id', Str::isUuid($request->query('plan')) ? $request->query('plan') : ''),
            'party' => $party, 'parties' => Buyers::options($business), 'card' => $party === null ? null : Cards::open($business, (string) $party->getKey()),
            'accounts' => SalesBook::paymentAccounts($business), 'cash' => SalesBook::cashAccountId($business), 'key' => (string) old('form_key', Str::uuid()),
        ]);
    }

    public function store(SalonSellRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $business = CurrentBusiness::get();
            $data = $request->details();
            $plan = SalonPlan::query()->find($request->validated('plan_id')) ?? throw new PlanException('plan_gone', [], 'plan_id');
            $userId = (string) $request->user()->getKey();

            $done = DB::transaction(function () use ($business, $plan, $data, $userId) {
                $party = Buyers::of($business, $data) ?? throw new PlanException('who', [], 'party_id');

                return $plan->isCard() ? Cards::sell($business, $plan, $party, $data, $userId) : Packages::sell($business, $plan, $party, $data, $userId);
            });

            $words = isset($done['card'])
                ? __('salon_packages.done.'.($done['renewed'] ? 'renewed' : 'card'), ['number' => Display::digits($done['card']->number), 'date' => Display::date($done['term']->ends_on)])
                : __('salon_packages.done.sold', ['name' => $done['package']->label()]);
            $change = $done['change_paisa'] > 0 ? ' '.__('pos.change_line', ['change' => Money::show($done['change_paisa'])]) : '';

            return redirect()->route(...(isset($done['card']) ? ['panel.salon_packages.cards.show', $done['card']] : ['panel.salon_packages.show', $done['package']]))->with('success', $words.$change);
        });
    }
}
