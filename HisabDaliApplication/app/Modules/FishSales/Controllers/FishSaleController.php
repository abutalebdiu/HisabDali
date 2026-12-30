<?php

namespace App\Modules\FishSales\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\FishArots\Models\FishArot;
use App\Modules\FishArots\Support\Arots;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Models\FishSaleSlip;
use App\Modules\FishSales\Requests\FishSaleRequest;
use App\Modules\FishSales\Requests\HarvestCostRequest;
use App\Modules\FishSales\Support\FishSaleReport;
use App\Modules\FishSales\Support\FishSales;
use App\Modules\FishSales\Support\FishSaleSettings;
use App\Modules\FishSales\Support\HarvestCosts;
use App\Modules\FishSales\Support\Slips;
use App\Modules\FishSales\Support\Water;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Modules\Parties\Models\Party;
use App\Modules\Pos\Support\PosSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M85.04 Harvest and sale of fish: the list, the form, one harvest, its paper, its costs, the report, taking it back. Added by hand (batch 47). */
class FishSaleController extends Controller
{
    use RefusesFishSale;

    public function index(Request $request): View
    {
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $with = ['rows.batch.unit.asset', 'party', 'slips' => fn ($q) => $q->standing()];
        $days = [$period->from->toDateString(), $period->to->toDateString()];
        // Fish without a slip for some days stand on top, whatever month is looked at.
        $late = FishSale::query()->standing()->where('state', FishSale::SENT)->where('done_on', '<=', CarbonImmutable::parse(FishSaleSettings::today())->subDays((int) FishSaleSettings::get('late_days'))->toDateString());
        $lateCount = (clone $late)->count();
        $sales = FishSale::query()->standing()->whereBetween('done_on', $days)->with($with)->orderByDesc('done_on')->orderByDesc('serial')->paginate((int) FishSaleSettings::get('per_page'))->withQueryString();

        return view('fish_sales::index', [
            'sales' => $sales, 'period' => $period, 'late' => $late->with($with)->orderBy('done_on')->orderBy('serial')->limit((int) FishSaleSettings::get('late_shown'))->get(), 'lateCount' => $lateCount,
            'total' => (int) FishSaleSlip::query()->standing()->whereHas('sale', fn ($q) => $q->withoutGlobalScope('business')->whereNotIn('kind', [FishSale::HOME, FishSale::GIVEN]))->whereBetween('sold_on', $days)->sum('total_paisa'),
            'maySell' => Access::allows('agri.livestock.money.create'), 'mayReport' => Access::allows('agri.livestock.profit.view'), 'mayArots' => Access::allows('agri.fishery.arot.view'),
        ]);
    }

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $pick = fn (string $key) => is_string($v = old($key, $request->query($key))) ? $v : null;
        $kind = in_array($pick('kind'), FishSale::KINDS, true) ? $pick('kind') : FishSale::AROT;
        $batches = Water::running($business);
        $waits = Records::waitingMany($batches->map(fn ($b) => (string) $b->livestock_unit_id)->values()->all());
        [$pays, $cash] = $this->pays();

        return view('fish_sales::create', [
            'kind' => $kind, 'party' => $pick('party') ?? $pick('party_id'), 'choices' => Water::choices($batches), 'pond' => $pick('of'), 'today' => FishSaleSettings::today(),
            'wait' => $batches->map(fn ($b) => ['name' => Water::name($b), 'until' => max($waits['b-'.$b->getKey()]['fish']['until'] ?? '', $waits['b-'.$b->getKey()]['meat']['until'] ?? '')])->filter(fn (array $w) => $w['until'] !== '')->values()->all(),
            'parties' => $this->parties($business, $kind), 'mayParty' => Access::allows(TradeRequest::PARTY_KEY), 'payments' => $pays, 'payment' => $cash, 'formKey' => (string) Str::uuid(),
            'rows' => [(int) FishSaleSettings::get('rows'), (int) FishSaleSettings::get('rows_max')],
        ]);
    }

    public function store(FishSaleRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $sale = FishSales::write(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route($sale->isArot() && $request->input('then') === 'slip' ? 'panel.fish_sales.slips.create' : 'panel.fish_sales.show', $sale)->with('success', __('fish_sales.done.'.($sale->isArot() ? 'sent' : 'sold')));
        });
    }

    public function show(FishSale $sale): View
    {
        $sale->load(['rows.batch.unit.asset', 'rows.batch.operation', 'party', 'creator:id,name', 'undoer:id,name', 'slips.rows.row', 'slips.trades.trade.voucher', 'slips.undoer:id,name']);
        $names = $sale->rows->mapWithKeys(fn ($r) => [(string) $r->livestock_batch_id => Water::name($r->batch)])->all();
        [$pays, $cash] = $this->pays();
        $live = ! $sale->isUndone();

        return view('fish_sales::show', [
            'sale' => $sale, 'left' => Slips::left($sale), 'costs' => HarvestCosts::standing([(string) $sale->getKey()]), 'names' => $names, 'payments' => $pays, 'payment' => $cash, 'today' => FishSaleSettings::today(), 'formKey' => (string) Str::uuid(),
            'arot' => $sale->isArot() && $sale->party_id !== null && Access::allows('agri.fishery.arot.view') && Arots::of(CurrentBusiness::get(), (string) $sale->party_id) !== null,
            'maySell' => $live && Access::allows('agri.livestock.money.create'), 'mayUndo' => $live && Access::allows('agri.livestock.money.reverse'), 'mayCollect' => Route::has('panel.collections.create') && Access::allows('core.sales.collection.create'),
        ]);
    }

    /** The paper that goes with the fish to the arot (no price), or the small receipt of a buyer. */
    public function receipt(Request $request, FishSale $sale): View
    {
        $sale->load(['rows', 'party', 'creator:id,name', 'slips' => fn ($q) => $q->standing(), 'slips.rows']);
        $papers = array_values(array_diff(PosSettings::papers(), ['a4']));
        $paper = in_array($request->query('paper'), $papers, true) ? (string) $request->query('paper') : (string) ($sale->isArot() ? 'a5' : PosSettings::get('default_paper'));
        $layout = PrintLayout::for(CurrentBusiness::get(), 'receipt', null, $paper);

        return view('fish_sales::receipt', [
            'layout' => $layout, 'title' => __($sale->isArot() ? 'fish_sales.receipt.chalan' : 'fish_sales.receipt.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $sale->serial), 'docDate' => PrintLayout::num($layout, $sale->done_on->format('d-m-Y')),
            'sale' => $sale, 'slip' => $sale->isArot() ? null : $sale->slips->first(), 'paper' => $paper, 'papers' => $papers,
        ]);
    }

    public function cost(HarvestCostRequest $request, FishSale $sale): RedirectResponse
    {
        return $this->doing(function () use ($request, $sale) {
            HarvestCosts::write(CurrentBusiness::get(), $sale, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_sales.show', $sale)->with('success', __('fish_sales.done.cost'));
        });
    }

    public function undo(UndoTradeRequest $request, FishSale $sale): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $sale) {
            FishSales::undo($sale, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_sales.show', $sale)->with('success', __('fish_sales.done.undone'));
        });
    }

    public function report(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $by = in_array($request->query('by'), FishSaleReport::BY, true) ? (string) $request->query('by') : 'kind';
        $report = FishSaleReport::make($business, $period->from->toDateString(), $period->to->toDateString(), $by, Access::allows('agri.fishery.arot.view'));

        if (filled($format = $request->query('export')) && is_string($format)) {
            return FishSaleReport::export($business, $request->user(), $report, $by, $period, $format);
        }

        return view('fish_sales::report', ['report' => $report, 'by' => $by, 'period' => $period, 'formats' => $report['rows'] === [] ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(FishSaleReport::KEY))]);
    }

    /** Arotdars with the name of the arot, or everybody a buyer may be. @return array<string, string> */
    private function parties(Business $business, string $kind): array
    {
        if ($kind === FishSale::AROT) {
            return Arots::all($business)->mapWithKeys(fn (FishArot $a) => [(string) $a->party_id => $a->party->name.($a->place() === '' ? '' : ' ('.$a->place().')')])->all();
        }

        return $kind !== FishSale::WHOLESALE ? [] : Party::query()->pickable()->orderBy('name')->limit((int) FishSaleSettings::get('parties_max'))->get(['id', 'name', 'mobile'])
            ->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '')])->all();
    }
}
