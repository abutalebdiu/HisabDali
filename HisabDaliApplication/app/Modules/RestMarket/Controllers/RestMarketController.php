<?php

namespace App\Modules\RestMarket\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Unit;
use App\Models\VoucherLine;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\EventCosts\Support\Costs;
use App\Modules\Items\Models\Item;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\RestMarket\Models\RestBuyRow;
use App\Modules\RestMarket\Requests\MarketRequest;
use App\Modules\RestMarket\Support\BuyRows;
use App\Modules\RestMarket\Support\MarketException;
use App\Modules\RestMarket\Support\MarketReport;
use App\Modules\RestMarket\Support\Markets;
use App\Modules\RestMarket\Support\MarketSettings;
use App\Modules\RestMarket\Support\Things;
use App\Modules\Sales\Support\SalesForms;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M82.04 "রোজকার বাজার": the days, a new market, one market, the list to take along, the report. Added by hand (batch 46): one press writes two papers, so no form of the generator fits. */
class RestMarketController extends Controller
{
    /** ?period= as every report */
    public function index(Request $request): View
    {
        $b = self::business();
        $period = ReportPeriod::fromRequest($request);
        $markets = Markets::query($b)->whereBetween('day', [$period->from->toDateString(), $period->to->toDateString()])->with(['purchase.party:id,name', 'expense.party:id,name', 'purchase.lines', 'expense.lines'])->orderByDesc('day')->orderByDesc('created_at')->orderByDesc('id')->paginate((int) MarketSettings::get('per_page'))->withQueryString();

        return view('rest_market::index', ['markets' => $markets, 'period' => $period, 'total' => Markets::sum($b, $period->from->toDateString(), $period->to->toDateString()), 'today' => Markets::sum($b, MarketSettings::today(), MarketSettings::today()), 'record' => Access::allows('service.restaurant.market.record'), 'low' => BuyRows::low($b)->count()]);
    }

    /** ?from=last (things of the last market, without sums), ?from=list (what is ticked on the list), ?rows=20 */
    public function create(Request $request): View
    {
        $b = self::business();
        $things = Things::all($b);
        $units = Things::units($things);
        [$rows, $buy] = match ($request->query('from')) {
            'last' => [self::last($b), []],
            'list' => self::ticked($b, $units),
            default => [[], []],
        };
        $n = is_string($v = $request->query('rows')) && ctype_digit($v) ? (int) $v : 0;
        $accounts = MoneyAccounts::options();

        return view('rest_market::create', [
            'things' => $things, 'units' => $units->mapWithKeys(fn (Unit $u) => [(string) $u->getKey() => app()->getLocale() === 'en' ? $u->name_en : $u->name_bn])->all(), 'last' => Things::last($b), 'rows' => is_array(old('goods')) ? old('goods') : $rows, 'loose' => is_array(old('loose')) ? old('loose') : [],
            'buy' => is_array(old('buy')) ? array_filter(old('buy'), is_string(...)) : $buy, 'n' => min((int) MarketSettings::get('rows_max'), max((int) MarketSettings::get('rows'), $n, count(is_array(old('goods')) ? old('goods') : $rows) + 2)), 'suppliers' => Costs::suppliers($b),
            'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => MarketSettings::today(), 'key' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid(), 'hasLast' => Markets::query($b)->standing()->exists(), 'hasList' => BuyRows::of($b)->whereNotNull('bought_at')->isNotEmpty(),
        ]);
    }

    public function store(MarketRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $row = Markets::write(self::business(), $request->market(), (string) $request->user()->getKey());

            return redirect()->route('panel.rest_market.show', $row)->with('success', __('rest_market.done.saved'));
        });
    }

    public function show(string $market): View
    {
        $row = Markets::find(self::business(), $market);
        $row->load(['purchase.lines.item.baseUnit', 'purchase.lines.item.packUnit', 'purchase.lines.unit', 'purchase.party:id,name', 'purchase.reverser:id,name', 'expense.lines.account', 'expense.party:id,name', 'expense.reverser:id,name', 'creator:id,name']);

        return view('rest_market::show', ['market' => $row, 'mayUndo' => Markets::mayUndo($row), 'pay' => $row->stands() && $row->owed() > 0 && Access::allows('core.purchase.supplier_payment.create') && Route::has('panel.supplier_payments.create')]);
    }

    public function undo(MarketRequest $request, string $market): RedirectResponse
    {
        $row = Markets::find(self::business(), $market);

        return $this->doing(function () use ($request, $row) {
            Markets::undo($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.rest_market.show', $row)->with('success', __('rest_market.done.undone'));
        });
    }

    public function list(): View
    {
        $b = self::business();
        $rows = BuyRows::of($b);

        return view('rest_market::list', ['rows' => $rows, 'low' => BuyRows::low($b)->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => ['name' => $i->name, 'left' => BuyRows::left($b, $i)]])->all(), 'text' => BuyRows::text($rows), 'n' => (int) MarketSettings::get('buy_rows'), 'record' => Access::allows('service.restaurant.market.record')]);
    }

    public function storeList(MarketRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            BuyRows::save(self::business(), (array) $request->validated('list', []), array_values((array) $request->validated('new', [])), array_values((array) $request->validated('low', [])), (string) $request->user()->getKey());

            return redirect()->route('panel.rest_market.list')->with('success', __('rest_market.done.list'));
        });
    }

    /** ?by=day|thing|price, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $b = self::business();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), MarketReport::BY, true) ? (string) $request->query('by') : MarketReport::BY[0];
        $entry = ReportRegistry::find(MarketReport::REPORT);
        $report = MarketReport::report($b, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return MarketReport::respond($b, $request->user(), $entry, $period, $by, $report, $format);
        }

        return view('rest_market::report', ['entry' => $entry, 'period' => $period, 'by' => $by] + $report);
    }

    // ------------------------------------------------------------------ steps

    /** The things of the last market before today, or of an earlier one today, without sums; how much it was stands behind the field. @return list<array<string, ?string>> */
    private static function last(Business $b): array
    {
        $day = Markets::query($b)->standing()->whereNotNull('purchase_id')->where('day', '<', MarketSettings::today())->max('day') ?? Markets::query($b)->standing()->whereNotNull('purchase_id')->max('day');

        if ($day === null) {
            return [];
        }

        return VoucherLine::query()->withoutGlobalScope('business')->whereIn('voucher_id', Markets::query($b)->standing()->where('day', $day)->whereNotNull('purchase_id')->select('purchase_id'))->where('line_kind', VoucherLine::ITEM)->with('item')->orderBy('line_no')->get()
            ->filter(fn (VoucherLine $l) => $l->item !== null && ! $l->item->isArchived())->unique('item_id')->map(fn (VoucherLine $l) => ['name' => $l->item->name, 'unit_id' => (string) $l->unit_id, 'was' => Display::quantity($l->qty)])->values()->all();
    }

    /** What is ticked on the list; "5 kg" goes into the fields, other words stay beside them. @return array{0: list<array<string, ?string>>, 1: list<string>} rows, ids of the list */
    private static function ticked(Business $b, Collection $units): array
    {
        $rows = BuyRows::of($b)->whereNotNull('bought_at');

        return [$rows->map(function (RestBuyRow $r) use ($units) {
            $read = filled($r->qty) ? Things::read((string) $r->qty, $units) : null;

            return ['name' => $r->words, 'qty' => $read === null ? null : Display::number($read[0]), 'unit_id' => $read[1] ?? null, 'was' => $read === null ? $r->qty : null];
        })->values()->all(), $rows->map(fn (RestBuyRow $r) => (string) $r->getKey())->values()->all()];
    }

    /** Does it, or goes back to the form with the words of a refusal. @param Closure(): RedirectResponse $do */
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (MarketException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }

    private static function business(): Business
    {
        $b = CurrentBusiness::get();
        assert($b instanceof Business);

        return $b;
    }
}
