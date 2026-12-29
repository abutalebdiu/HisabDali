<?php

namespace App\Modules\FactoryCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FactoryCosts\Requests\FactoryCostRequest;
use App\Modules\FactoryCosts\Support\CostReport;
use App\Modules\FactoryCosts\Support\Costs;
use App\Modules\FactoryCosts\Support\FactoryCostException;
use App\Modules\FactoryCosts\Support\ProductCosts;
use App\Modules\FactoryGoods\Support\FactoryBook;
use App\Modules\FactoryGoods\Support\FactorySettings;
use App\Modules\FactoryOrders\Support\FactoryFigures;
use App\Modules\FactoryOrders\Support\Orders;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M70.04 "পণ্য ধরে খরচ": what one piece costs with materials, wages and the rest, by product, by order; and the short form for other costs of production. Written by hand (batch 42): the figures are read from the books and an entry is an ordinary expense, so there is no table to generate a page from. */
class FactoryCostController extends Controller
{
    public function index(Request $request): View|Response
    {
        $b = $this->business();
        [$period, $from, $to] = $this->days($request, false);
        $r = ProductCosts::report($b, $from, $to);

        if (is_string($format = $request->query('export')) && $format !== '') {
            return CostReport::products($b, $request->user(), $period, $r, $format);
        }

        return view('factory_costs::index', ['r' => $r, 'period' => $period, 'mayRecord' => $this->mayRecord(), 'formats' => $r['products'] === [] && $r['pool'] === 0 ? [] : ReportAccess::exportFormats($b, $request->user(), ReportRegistry::find(CostReport::KEY))]);
    }

    /** One product, over all time unless days are asked for. */
    public function show(Request $request, string $item): View
    {
        $b = $this->business();
        $good = FactoryBook::find($b, $item) ?? abort(404);
        [$period, $from, $to] = $this->days($request, true);

        return view('factory_costs::show', ['item' => $good->item, 'p' => ProductCosts::product($b, $good->item, $from, $to), 'period' => $period, 'share' => ProductCosts::sharing($b)]);
    }

    /** One production order: planned and used materials, wages, other costs. */
    public function order(string $order): View
    {
        $b = $this->business();
        $row = Orders::find($b, $order);

        return view('factory_costs::order', ['order' => $row, 'c' => ProductCosts::order($b, $row), 'f' => FactoryFigures::order($row), 'costs' => Costs::list($b, null, null, (string) $row->operation_id)->limit(100)->get(), 'sees' => FactorySettings::seesBom(), 'mayRecord' => $this->mayRecord(), 'me' => (string) auth()->id()]);
    }

    /** What was written with the buttons, to look at and to take back. */
    public function costs(Request $request): View
    {
        $b = $this->business();
        [$period, $from, $to] = $this->days($request, false);
        $costs = Costs::list($b, $from, $to)->paginate(config('hisabdali.lists.per_page'))->withQueryString();

        return view('factory_costs::costs', ['costs' => $costs, 'sum' => (int) Costs::list($b, $from, $to)->reorder()->sum('total_paisa'), 'period' => $period, 'codes' => $this->codes($b, $costs->getCollection()->pluck('operation_id')->filter()->all()), 'mayRecord' => $this->mayRecord(), 'me' => (string) auth()->id()]);
    }

    public function create(Request $request): View
    {
        $b = $this->business();
        $accounts = MoneyAccounts::options();
        $order = is_string($request->query('order')) ? $request->query('order') : null;

        return view('factory_costs::create', [
            'kind' => is_string($request->query('kind')) && isset(Costs::KINDS[$request->query('kind')]) ? $request->query('kind') : null, 'orders' => $orders = Costs::orders($b, $order), 'order' => $order !== null && isset($orders[$order]) ? $order : null,
            'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'headings' => CategoryVouchers::categoryOptions('expense'), 'names' => Costs::names($b), 'today' => Costs::today(), 'key' => (string) Str::uuid(), 'mayView' => $this->mayView(),
        ]);
    }

    public function store(FactoryCostRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $voucher = Costs::write($this->business(), $request->values(), (string) $request->user()->getKey());
            // Who writes costs but may not see them stays with the form.
            $to = $request->boolean('more') || ! $this->mayView() ? route('panel.factory_costs.create', array_filter(['order' => $request->validated('order')])) : route('panel.factory_costs.costs');

            return redirect()->to($to)->with('success', __('factory_costs.done.written', ['sum' => Money::show((int) $voucher->total_paisa)]));
        });
    }

    public function undo(Request $request, string $cost): RedirectResponse
    {
        $data = $request->validate(['why' => ['required', ...FieldRules::oneOf(Costs::WHY)]], attributes: ['why' => __('factory_costs.fields.why')]);

        return $this->trying(function () use ($request, $cost, $data) {
            Costs::undo(Costs::find($this->business(), $cost), $data['why'], (string) $request->user()->getKey());

            return back()->with('success', __('factory_costs.done.undone'));
        });
    }

    /** How common costs are shared among the products. */
    public function sharing(Request $request): RedirectResponse
    {
        $data = $request->validate(['share' => ['required', ...FieldRules::oneOf(ProductCosts::SHARES)]], attributes: ['share' => __('factory_costs.fields.share')]);
        ProductCosts::setSharing($this->business(), $data['share']);

        return back()->with('success', __('factory_costs.done.sharing'));
    }

    // ------------------------------------------------------------------ steps

    private function business(): Business
    {
        return CurrentBusiness::get();
    }

    private function mayRecord(): bool
    {
        return Access::allows('commerce.factory.cost.record');
    }

    private function mayView(): bool
    {
        return Access::allows('commerce.factory.cost.view');
    }

    /** "period=all", or nothing where $all: every day. @return array{0: ?ReportPeriod, 1: ?string, 2: ?string} */
    private function days(Request $request, bool $all): array
    {
        if ($request->query('period') === 'all' || ($all && ! is_string($request->query('period')))) {
            return [null, null, null];
        }

        $p = ReportPeriod::fromRequest($request, 'this_month');

        return [$p, $p->from->toDateString(), $p->to->toDateString()];
    }

    /** Production order of an operation: id and code. @param list<string> $operationIds @return array<string, array{id: string, code: string}> */
    private function codes(Business $b, array $operationIds): array
    {
        return Orders::query($b)->whereIn('operation_id', $operationIds)->with('operation')->get()->mapWithKeys(fn ($o) => [(string) $o->operation_id => ['id' => (string) $o->getKey(), 'code' => (string) $o->operation->code]])->all();
    }

    private function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (FactoryCostException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->withErrors(['form' => $message])->with('error', $message);
        }
    }
}
