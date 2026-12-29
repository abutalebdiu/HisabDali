<?php

namespace App\Modules\BrickSales\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\BrickGoods\Models\BrickGood;
use App\Modules\BrickGoods\Support\Classes;
use App\Modules\BrickSales\Models\BrickSale;
use App\Modules\BrickSales\Requests\BrickSaleRequest;
use App\Modules\BrickSales\Support\BrickSales;
use App\Modules\BrickSales\Support\SalePapers;
use App\Modules\BrickSales\Support\SoldBricks;
use App\Modules\BrickSeasons\Support\BrickException;
use App\Modules\BrickSeasons\Support\BrickSettings;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Quotations\Support\Bridges;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M72.04 "ইট বিক্রি": trucks sold, a new one, one with its paper for the driver, and the report by class, month and buyer. Written by hand (batch 43): a sale is an ordinary sale of the app, there is no table to make pages for. */
class BrickSaleController extends Controller
{
    public function index(Request $request): View
    {
        $b = CurrentBusiness::get();

        if (! BrickSales::isOn($b)) {
            return view('brick_sales::off');
        }

        $period = ReportPeriod::fromRequest($request, 'this_month');
        $sales = BrickSales::query($b)->select('brick_sales.*')->join('vouchers as v', 'v.id', '=', 'brick_sales.voucher_id')->whereBetween('v.voucher_date', [$period->from->toDateString(), $period->to->toDateString()])->with(['voucher.party', 'voucher.lines'])
            ->orderByDesc('v.voucher_date')->orderByDesc('brick_sales.created_at')->orderBy('brick_sales.id')->paginate((int) BrickSettings::get('per_page'))->withQueryString();

        return view('brick_sales::index', ['sales' => $sales, 'period' => $period, 'names' => $this->names($b), 'maySell' => Access::allows('core.sales.sale.create')]);
    }

    public function create(): View|RedirectResponse
    {
        $b = CurrentBusiness::get();

        if (! BrickSales::isOn($b)) {
            return redirect()->route('panel.brick_sales.index');
        }

        $ahead = BrickSales::aheadOfAll($b);
        $accounts = MoneyAccounts::options();

        return view('brick_sales::create', [
            'classes' => Classes::all($b), 'stores' => Stores::options($b, withField: false), 'store' => (string) Stores::ensureDefault($b)->getKey(), 'accounts' => $accounts, 'account' => SalesBook::cashAccountId($b) ?? array_key_first($accounts), 'today' => Seasons::today(), 'ahead' => $ahead,
            // No mobile in the list; who gave money ahead shows it.
            'parties' => Party::query()->pickable()->orderBy('name')->get()->mapWithKeys(fn (Party $p) => [(string) $p->id => $p->name.($p->village ? ' ('.$p->village.')' : '').(isset($ahead[(string) $p->id]) ? ' · '.__('brick_sales.ahead_of', ['sum' => Money::show($ahead[(string) $p->id])]) : '')])->all(),
            'mayParty' => Access::allows(BrickSaleRequest::PARTY_KEY), 'formKey' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid(),
        ]);
    }

    public function store(BrickSaleRequest $request): RedirectResponse
    {
        try {
            $sale = BrickSales::write(CurrentBusiness::get(), $request->sale(), (string) $request->user()->getKey());
        } catch (BrickException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (SalesException $e) {
            // The common sale names its own fields; here the words go beside the field of this form, and on top.
            $field = ['bill_discount_value' => 'discount', 'payments' => 'paid'][$e->field] ?? (str_starts_with($e->field, 'items') ? 'rows' : $e->field);

            return back()->withInput()->withErrors([$field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }

        return redirect()->route('panel.brick_sales.show', $sale)->with('success', __('brick_sales.done', ['number' => $sale->voucher->number, 'total' => Money::show((int) $sale->voucher->total_paisa)]));
    }

    public function show(string $sale): View
    {
        $b = CurrentBusiness::get();
        $row = BrickSales::find($b, $sale);
        $v = $row->voucher;
        [$lines, $others] = $this->lines($b, $row);

        return view('brick_sales::show', [
            'sale' => $row, 'v' => $v, 'lines' => $lines, 'others' => $others, 'covered' => BrickSales::covered($v), 'open' => SalesBook::openOn($v), 'owes' => $v->party_id === null ? 0 : max(0, SalesBook::receivable((string) $b->getKey(), (string) $v->party_id)), 'returns' => SalesBook::returnsOf($v),
            'mayTake' => Access::allows('core.sales.collection.create'), 'mayReturn' => Access::allows('core.sales.sale_return.create'),
        ]);
    }

    /** For the driver: classes and numbers, no price and no mobile. */
    public function slip(string $sale): View
    {
        $b = CurrentBusiness::get();
        $row = BrickSales::find($b, $sale);
        $layout = Bridges::layout($b, 'challan');
        App::setLocale($lang = (string) $layout['language']); // names of the classes in the language of the paper

        return view('brick_sales::print.slip', ['sale' => $row, 'lines' => $this->lines($b, $row)[0], 'layout' => $layout, 'lang' => $lang, 'title' => __('brick_sales.slip.title', [], $lang), 'docNumber' => Bridges::num($layout, (string) $row->voucher->number), 'docDate' => Bridges::num($layout, $row->voucher->voucher_date->format('d-m-Y'))]);
    }

    /** ?by=class|month|buyer&period=…, ?export=pdf|xlsx */
    public function report(Request $request): View|Response
    {
        $b = CurrentBusiness::get();

        if (! BrickSales::isOn($b)) {
            return view('brick_sales::off');
        }

        $period = ReportPeriod::fromRequest($request, 'this_year');
        $by = in_array($request->query('by'), SoldBricks::BY, true) ? (string) $request->query('by') : SoldBricks::BY[0];
        $f = SoldBricks::figures($b, $period->from->toDateString(), $period->to->toDateString(), $by);
        $costs = Access::allows('commerce.brick.cost.view');

        if (is_string($format = $request->query('export')) && $format !== '') {
            return SalePapers::respond($b, $request->user(), $period, $by, $f, $costs, $format);
        }

        return view('brick_sales::report', ['period' => $period, 'by' => $by, 'f' => $f, 'costs' => $costs, 'columns' => SalePapers::columns($by, $costs), 'formats' => $f['rows'] === [] ? [] : ReportAccess::exportFormats($b, $request->user(), ReportRegistry::find(SalePapers::KEY))]);
    }

    // ------------------------------------------------------------------ steps

    /** Bricks of the bill by class, and its other lines (the hire). @return array{0: list<array<string, mixed>>, 1: Collection<int, VoucherLine>} */
    private function lines(Business $b, BrickSale $sale): array
    {
        $names = $this->names($b);
        [$bricks, $others] = SalesBook::lines($sale->voucher, 'item')->partition(fn (VoucherLine $l) => isset($names[(string) $l->item_id]));

        return [$bricks->map(fn (VoucherLine $l) => ['name' => $names[(string) $l->item_id], 'pieces' => intdiv(Num::parse((string) $l->qty_base, Num::QTY), 1000), 'rate' => (int) $l->rate_paisa, 'paisa' => (int) $l->amount_paisa])->values()->all(), $others->values()];
    }

    /** Names of the classes by item, those out of use too. @return array<string, string> */
    private function names(Business $b): array
    {
        return BrickGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->get()->mapWithKeys(fn (BrickGood $g) => [(string) $g->item_id => $g->label()])->all();
    }
}
