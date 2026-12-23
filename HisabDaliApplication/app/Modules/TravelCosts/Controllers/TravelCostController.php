<?php

namespace App\Modules\TravelCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\TravelCosts\Models\TravelCost;
use App\Modules\TravelCosts\Models\TravelCostBack;
use App\Modules\TravelCosts\Requests\CostRequest;
use App\Modules\TravelCosts\Requests\CostStepRequest;
use App\Modules\TravelCosts\Support\CostReport;
use App\Modules\TravelCosts\Support\Costs;
use App\Modules\TravelCosts\Support\Profit;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Models\TravelPackage;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M44.05 Costs and profit of the groups of a travel agency (/panel/travel_costs). Added by hand (batch 28). */
class TravelCostController extends Controller
{
    use Tells;

    /** What air tickets earned shows their buying price: only with that permission. */
    private static function air(): bool
    {
        return Access::allows('service.travel.ticket.cost');
    }

    public function index(Request $request): View
    {
        $business = self::business();
        $show = in_array($request->query('show'), Profit::SHOW, true) ? (string) $request->query('show') : 'open';
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 80) : '';
        $packages = TravelPackage::query()->orderBy('name')->pluck('name', 'id')->all();
        $package = is_string($request->query('package')) && isset($packages[$request->query('package')]) ? (string) $request->query('package') : null;
        $groups = Profit::groups($business, $show, $package, $search)->paginate((int) TravelSettings::get('per_page'))->withQueryString();

        return view('travel_costs::index', ['groups' => $groups, 'rows' => Profit::of($groups->items(), self::air()), 'show' => $show, 'search' => $search, 'package' => $package, 'packages' => $packages, 'any' => $groups->total() > 0 || TravelGroup::query()->exists()]);
    }

    public function show(Request $request, TravelGroup $travelGroup): View|Response
    {
        $business = self::business();
        $travelGroup->load(['operation', 'package']);
        $row = Profit::of([$travelGroup], self::air())[(string) $travelGroup->getKey()];
        $entry = ReportRegistry::find(CostReport::GROUP);
        $plan = Costs::planOf($travelGroup);

        if (is_string($format = $request->query('export')) && $format !== '') {
            [$columns, $rows, $totals] = CostReport::sheet($travelGroup, $row, $plan);

            return ReportExport::respond($business, $request->user(), $entry, ReportPeriod::make('today'), $columns, $rows, $totals, $format, true, [(string) __('travel_costs.fields.group_id') => $travelGroup->label()]);
        }

        return view('travel_costs::show', [
            'group' => $travelGroup, 'row' => $row, 'air' => self::air(), 'airTickets' => Profit::airTickets($travelGroup), 'plan' => $plan, 'formats' => ReportAccess::exportFormats($business, $request->user(), $entry),
            'costs' => TravelCost::query()->where('group_id', $travelGroup->getKey())->with(['voucher', 'party', 'backs.voucher'])->orderByDesc('spent_on')->orderByDesc('created_at')->get(),
            'left' => Costs::left($travelGroup),
        ]);
    }

    /** ?group= is chosen already; ?again= starts with what another cost says. */
    public function create(Request $request): View
    {
        $groups = TravelGroup::query()->inState(TravelGroup::PLANNED, TravelGroup::ACTIVE, TravelGroup::TRAVELLING)->orderBy('departs_on')->get();
        $again = Str::isUuid($request->query('again')) ? TravelCost::query()->find($request->query('again')) : null;
        $chosen = $again?->group_id ?? $request->query('group');

        // One that is over may still get a late bill, when its page asked for it.
        if (Str::isUuid($chosen) && ! $groups->contains('id', $chosen) && ($old = TravelGroup::query()->find($chosen)) !== null) {
            $groups->push($old);
        }

        $accounts = MoneyAccounts::options();

        return view('travel_costs::create', [
            'groups' => $groups->mapWithKeys(fn (TravelGroup $g) => [(string) $g->getKey() => $g->label()])->all(), 'group' => $groups->firstWhere('id', $chosen) ?? ($groups->count() === 1 ? $groups->first() : null), 'again' => $again,
            'suppliers' => Suppliers::options()['suppliers'], 'accounts' => $accounts, 'today' => TravelSettings::today(), 'key' => (string) old('form_key', Str::uuid()),
        ]);
    }

    public function store(CostRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $group = TravelGroup::query()->findOrFail($request->validated('group_id'));
            $cost = Costs::add($group, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.travel_costs.show', $group)->with('success', __('travel_costs.done.added', ['amount' => Money::show($cost->total_paisa)]));
        });
    }

    public function plan(CostStepRequest $request, TravelGroup $travelGroup): RedirectResponse
    {
        $plan = collect(TravelCost::KINDS)->mapWithKeys(fn (string $k) => [$k => ['each_paisa' => $request->paisa('plan.'.$k.'.each'), 'fixed_paisa' => $request->paisa('plan.'.$k.'.fixed')]])->all();
        Costs::plan($travelGroup, $plan);

        return redirect()->to(route('panel.travel_costs.show', $travelGroup).'#plan')->with('success', __('travel_costs.done.planned'));
    }

    public function cost(TravelCost $travelCost): View
    {
        $travelCost->load(['group.operation', 'voucher', 'party', 'creator:id,name', 'backs.voucher', 'backs.creator:id,name']);

        return view('travel_costs::cost', [
            'cost' => $travelCost, 'group' => $travelCost->group, 'sums' => $travelCost->sums(), 'accounts' => MoneyAccounts::options(), 'today' => TravelSettings::today(), 'key' => (string) old('form_key', Str::uuid()),
            'blocked' => VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner() ? __('vouchers.owner_must_reverse') : null,
        ]);
    }

    /** Something comes back, or is lost; ?rest_lost: all that does not come back is lost (the page of a cancelled group). */
    public function back(CostStepRequest $request, TravelCost $travelCost): RedirectResponse
    {
        $cancel = $request->text('from') === 'cancel';
        $to = $cancel ? route('panel.travel_costs.cancel', $travelCost->group_id).'#costs' : route('panel.travel_costs.cost', $travelCost).'#back';

        return $this->trying(function () use ($request, $travelCost, $to) {
            $back = $request->paisa('back');
            $lost = $request->validated('rest_lost') ? max(0, $travelCost->load(['voucher', 'backs.voucher'])->sums()['open'] - $back) : $request->paisa('lost');
            $made = Costs::back($travelCost, $back, $lost, $request->text('account_id'), $request->text('day'), $request->text('reason'), $request->text('form_key'), (string) $request->user()->getKey());

            return redirect()->to($to)->with('success', __('travel_costs.done.back', ['back' => Money::show($made->back_paisa), 'lost' => Money::show($made->lost_paisa)]));
        }, $to);
    }

    public function reverse(CostStepRequest $request, TravelCost $travelCost): RedirectResponse
    {
        return $this->trying(function () use ($request, $travelCost) {
            VoucherAccess::assertMayTakeBack();
            Vouchers::reverse($travelCost->voucher, $request->text('why'), (string) $request->user()->getKey());

            return redirect()->route('panel.travel_costs.cost', $travelCost)->with('success', __('travel_costs.done.reversed'));
        }, route('panel.travel_costs.cost', $travelCost).'#reverse', 'why');
    }

    public function undo(CostStepRequest $request, TravelCostBack $travelCostBack): RedirectResponse
    {
        $to = route('panel.travel_costs.cost', $travelCostBack->cost_id).'#backs';

        return $this->trying(function () use ($request, $travelCostBack, $to) {
            VoucherAccess::assertMayTakeBack();
            Vouchers::reverse($travelCostBack->voucher, $request->text('why'), (string) $request->user()->getKey());

            return redirect()->to($to)->with('success', __('travel_costs.done.undone'));
        }, $to, 'why');
    }

    /** Who the costs were bought from: what is owed or lies with each, whatever it is for. */
    public function suppliers(): View
    {
        $business = self::business();
        $rows = DB::table('travel_costs as c')->join('vouchers as v', 'v.id', '=', 'c.voucher_id')->join('parties as p', 'p.id', '=', 'c.party_id')->where('c.business_id', $business->getKey())->where('v.status', 'posted')
            ->groupBy('p.id', 'p.name')->orderBy('p.name')->selectRaw('p.id, p.name, count(*) as n, count(distinct c.group_id) as groups')->get();

        return view('travel_costs::suppliers', ['rows' => $rows, 'owed' => Suppliers::owedAll($business)]);
    }

    /** Groups by their day of departure: each, or together by package. */
    public function report(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $by = in_array($request->query('by'), CostReport::BY, true) ? (string) $request->query('by') : CostReport::BY[0];
        $ahead = $request->query('ahead') === '1';
        $entry = ReportRegistry::find(CostReport::PROFIT);
        $found = CostReport::rows($business, $period->from->toDateString(), $ahead ? null : $period->to->toDateString(), $by, self::air());
        $rows = array_map(CostReport::cells(...), $found['rows']);
        $totals = $rows === [] ? null : CostReport::cells($found['sums']);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return ReportExport::respond($business, $request->user(), $entry, $period, CostReport::columns($by, self::air()), $rows, $totals, $format, true, $ahead ? [(string) __('travel_costs.report.ahead') => (string) __('ui.yes')] : []);
        }

        return view('travel_costs::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'ahead' => $ahead, 'air' => self::air(), 'columns' => CostReport::columns($by, self::air()), 'rows' => $rows, 'totals' => $totals, 'links' => $found['links']]);
    }

    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }
}
