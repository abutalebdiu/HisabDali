<?php

namespace App\Modules\MillCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\HomeMoney\Models\HomeReceipt;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\MillCosts\Requests\MillCostRequest;
use App\Modules\MillCosts\Support\CostReport;
use App\Modules\MillCosts\Support\Costs;
use App\Modules\MillCosts\Support\MillCostException;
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

/** M61.05 "মিল ও হিমাগারের খরচ": the short form with big buttons, the sums of a time, taking back, and last month's bill once more. Written by hand (batch 37). */
class MillCostController extends Controller
{
    public function index(Request $request): View|Response
    {
        $business = $this->business();
        $period = ReportPeriod::fromRequest($request, 'this_month');
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $parts = Costs::parts($business);
        $part = in_array($request->query('part'), [...$parts, Costs::BOTH], true) ? (string) $request->query('part') : null;
        $kind = is_string($request->query('kind')) && isset(Costs::KINDS[$request->query('kind')]) ? $request->query('kind') : null;
        $figures = Costs::figures($business, $from, $to);
        $query = Costs::list($business, $from, $to, $part, $kind);
        $rooms = Costs::rooms($business);

        if (is_string($format = $request->query('export')) && $format !== '') {
            return CostReport::respond($business, $request->user(), $period, $query->get(), $figures, $rooms, array_filter([
                __('mill_costs.fields.part') => $part === null ? null : __('mill_costs.parts.'.$part), __('mill_costs.fields.kind') => $kind === null ? null : __('mill_costs.kinds.'.$kind),
            ]), $format);
        }

        $costs = $query->paginate(config('hisabdali.lists.per_page'))->withQueryString();
        $may = Access::allows('agri.rice_mill.cost.record');

        return view('mill_costs::mill_costs.index', [
            'period' => $period, 'part' => $part, 'kind' => $kind, 'parts' => $parts, 'f' => $figures, 'each' => Costs::each($business, $figures['parts'], $from, $to), 'costs' => $costs, 'rooms' => $rooms, 'may' => $may,
            'last' => $may ? Costs::lastMonth($business) : collect(), 'photos' => HomeReceipt::query()->withoutGlobalScope('business')->whereIn('voucher_id', $costs->getCollection()->map(fn ($v) => (string) $v->getKey())->all())->pluck('voucher_id')->map(strval(...))->flip()->all(),
            'formats' => $costs->isEmpty() ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(CostReport::KEY)), 'mill' => in_array('mill', $parts, true),
        ]);
    }

    public function create(Request $request): View
    {
        $business = $this->business();
        $parts = Costs::parts($business);
        $accounts = MoneyAccounts::options();

        return view('mill_costs::mill_costs.create', [
            'kind' => is_string($request->query('kind')) && isset(Costs::KINDS[$request->query('kind')]) ? $request->query('kind') : null, 'parts' => $parts, 'part' => in_array($request->query('part'), $parts, true) ? $request->query('part') : (count($parts) === 1 ? $parts[0] : null),
            'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'headings' => CategoryVouchers::categoryOptions('expense'), 'names' => Costs::names($business), 'rooms' => Costs::rooms($business), 'runs' => Costs::runs($business), 'today' => Costs::today(), 'key' => (string) Str::uuid(),
        ]);
    }

    public function store(MillCostRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $voucher = Costs::write($this->business(), $request->values(), (string) $request->user()->getKey(), $request->photo());
            $to = $request->boolean('more') ? route('panel.mill_costs.create', ['part' => $request->validated('part')]) : route('panel.mill_costs.index');

            return redirect()->to($to)->with('success', __('mill_costs.done.written', ['sum' => Money::show((int) $voucher->total_paisa)]));
        });
    }

    public function again(Request $request, string $cost): RedirectResponse
    {
        $data = $request->validate(['form_key' => ['required', 'uuid']]);

        return $this->trying(function () use ($request, $cost, $data) {
            $voucher = Costs::again($this->business(), Costs::find($this->business(), $cost), $data['form_key'], (string) $request->user()->getKey());

            return redirect()->route('panel.mill_costs.index')->with('success', __('mill_costs.done.written', ['sum' => Money::show((int) $voucher->total_paisa)]));
        });
    }

    public function undo(Request $request, string $cost): RedirectResponse
    {
        $data = $request->validate(['why' => ['required', ...FieldRules::oneOf(Costs::WHY)]], attributes: ['why' => __('mill_costs.fields.why')]);

        return $this->trying(function () use ($request, $cost, $data) {
            Costs::undo(Costs::find($this->business(), $cost), $data['why'], (string) $request->user()->getKey());

            return redirect()->route('panel.mill_costs.index')->with('success', __('mill_costs.done.undone'));
        });
    }

    public function photo(string $cost): Response
    {
        return Receipts::show(Costs::find($this->business(), $cost));
    }

    private function business(): Business
    {
        return CurrentBusiness::get();
    }

    private function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (MillCostException $e) {
            return back()->withInput(request()->except('photo'))->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput(request()->except('photo'))->withErrors(['form' => $message])->with('error', $message);
        }
    }
}
