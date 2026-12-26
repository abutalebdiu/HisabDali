<?php

namespace App\Modules\FatSales\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\BuyerAdvances\Support\Advances;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatSales\Models\FatSale;
use App\Modules\FatSales\Requests\FatSaleRequest;
use App\Modules\FatSales\Support\FatSaleReport;
use App\Modules\FatSales\Support\FatSales;
use App\Modules\FatSales\Support\FatSaleSettings;
use App\Modules\FatSales\Support\FatSaleWords;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyBalances;
use App\Modules\Pos\Support\PosSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M59.04 Sales of fattened animals: the list, the form, one sale with its receipt, handing over, taking it back. Written by hand (batch 36): a sale is a process, not a row of a table. */
class FatSaleController extends Controller
{
    use RefusesFatSale;

    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $place = in_array($request->query('place'), FatSaleSettings::PLACES, true) ? $request->query('place') : null;
        $party = is_string($request->query('party')) && Str::isUuid($request->query('party')) ? $request->query('party') : null;
        $sales = FatSale::query()->with(['trade.lines', 'trade.party', 'trade.voucher', 'trade.unitRow.asset'])->when($place, fn ($q) => $q->where('place', $place))
            ->whereHas('trade', fn ($q) => $q->standing()->whereBetween('done_on', [$period->from->toDateString(), $period->to->toDateString()])->when($party, fn ($p) => $p->where('party_id', $party)))->get()
            ->sortBy(fn (FatSale $s) => [$s->trade->done_on->toDateString(), (string) $s->created_at, -$s->line_no], descending: true)->values();
        $used = FatSales::used($sales);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return FatSaleReport::make($business, $request->user(), $sales, $used, $period, $format);
        }

        return view('fat_sales::index', [
            'sales' => $sales, 'used' => $used, 'sums' => FatSaleWords::sums($sales), 'period' => $period, 'place' => $place, 'party' => $party, 'buyers' => $this->buyers($business), 'maySell' => Access::allows('agri.livestock.money.create'),
            'stay' => FatSale::query()->whereNull('handed_on')->whereHas('trade', fn ($q) => $q->standing())->with(['trade.party', 'trade.unitRow.asset'])->orderBy('keep_until')->get(),
            'byPlace' => $sales->groupBy('place')->map(fn (Collection $g) => ['n' => $g->count(), 'paisa' => (int) $g->sum(fn (FatSale $s) => $s->trade->total_paisa)]),
            'formats' => $sales->isEmpty() ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(FatSaleReport::KEY)),
        ]);
    }

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $units = FatCattle::all($business);
        $booked = Advances::onUnits($business);
        $first = array_filter([...array_keys((array) old('rows', [])), is_string($request->query('animal')) ? $request->query('animal') : null], fn ($id) => is_string($id) && Str::isUuid($id));
        [$picked, $others] = $units->partition(fn (LivestockUnit $u) => in_array((string) $u->getKey(), $first, true));
        $one = $picked->count() === 1 ? $booked->get((string) $picked->first()->getKey()) : null;

        return view('fat_sales::create', [
            'picked' => $picked, 'others' => $others, 'booked' => $booked, 'left' => $booked->map(Advances::left(...)), 'waits' => $this->waits($units), 'party' => $one?->party_id, 'price' => $one?->agreed_paisa, 'today' => FatSaleSettings::today(), 'formKey' => (string) Str::uuid(),
            'parties' => $this->parties(), 'mayParty' => Access::allows(TradeRequest::PARTY_KEY), 'ad' => $this->adUrl($picked->first()),
        ] + $this->payments());
    }

    public function store(FatSaleRequest $request): RedirectResponse
    {
        return $this->doing(fn () => redirect()->route('panel.fat_sales.show', FatSales::write(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey()))->with('success', __('fat_sales.done')));
    }

    public function show(string $sale): View
    {
        $business = CurrentBusiness::get();
        $sales = FatSales::of($business, $sale);
        $party = $sales->first()->trade->party;

        return view('fat_sales::show', [
            'key' => $sale, 'sales' => $sales, 'first' => $sales->first(), 'party' => $party, 'sums' => FatSaleWords::sums($sales), 'used' => FatSales::used($sales), 'undone' => $sales->every(fn (FatSale $s) => $s->trade->isUndone()), 'owes' => $party === null ? 0 : PartyBalances::receivable((string) $business->getKey(), (string) $party->getKey()),
            'message' => FatSaleWords::message($business->name, $sales), 'mayUndo' => Access::allows('agri.livestock.money.reverse'), 'maySell' => Access::allows('agri.livestock.money.create'), 'mayTake' => Access::allows('core.sales.collection.create'), 'today' => FatSaleSettings::today(),
        ]);
    }

    /** The paper for the buyer. */
    public function receipt(Request $request, string $sale): View
    {
        $sales = FatSales::of(CurrentBusiness::get(), $sale);
        $paper = in_array($request->query('paper'), PosSettings::papers(), true) ? (string) $request->query('paper') : (string) PosSettings::get('default_paper');
        $layout = PrintLayout::for(CurrentBusiness::get(), 'receipt', null, $paper);

        return view('fat_sales::receipt', [
            'layout' => $layout, 'title' => __('fat_sales.receipt.title', [], $layout['language']), 'docNumber' => (string) $sales->first()->trade->voucher?->number, 'docDate' => PrintLayout::num($layout, $sales->first()->trade->done_on->format('d-m-Y')),
            'key' => $sale, 'sales' => $sales, 'sums' => FatSaleWords::sums($sales), 'undone' => $sales->every(fn (FatSale $s) => $s->trade->isUndone()), 'paper' => $paper, 'papers' => PosSettings::papers(),
        ]);
    }

    /** An animal that stayed was taken. */
    public function hand(Request $request, FatSale $row): RedirectResponse
    {
        $request->merge(['handed_on' => is_string($request->input('handed_on')) ? trim((string) BanglaInput::digits($request->input('handed_on'))) : null]);
        $day = $request->validate(['handed_on' => ['required', ...FieldRules::businessDate()]], [], ['handed_on' => __('fat_sales.fields.handed_on')])['handed_on'];

        return $this->doing(function () use ($row, $day) {
            FatSales::hand($row, (string) $day);

            return redirect()->route('panel.fat_sales.show', $row->sale_key)->with('success', __('fat_sales.handed_done'));
        });
    }

    public function undo(UndoTradeRequest $request, string $sale): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $sale) {
            FatSales::undo(CurrentBusiness::get(), $sale, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.fat_sales.show', $sale)->with('success', __('fat_sales.undone'));
        });
    }

    /** The ad form of the site with the right category and a title to begin with; nothing is sent from here. */
    public static function adUrl(?LivestockUnit $unit): string
    {
        $title = $unit === null ? '' : trim(implode(', ', array_filter([$unit->breed, $unit->kindName(), FatCattle::sortName($unit), $unit->colour])).' '.__('fat_sales.ad_title'));

        return route('ads.create', array_filter(['category' => in_array($unit?->kind, ['goat', 'sheep'], true) ? null : 'cows', 'title' => mb_substr($title, 0, 70)]));
    }

    /** Animals in their days after a medicine: unit id => last day. @param Collection<int, LivestockUnit> $units @return array<string, string> */
    private function waits(Collection $units): array
    {
        $out = [];

        foreach (Records::waitingMany($units->map(fn (LivestockUnit $u) => (string) $u->getKey())->all()) as $key => $of) {
            if (($until = $of['meat']['until'] ?? null) !== null) {
                $out[preg_replace('/^[a-z]-/', '', (string) $key)] = (string) $until;
            }
        }

        return $out;
    }

    /** Buyers of animals with what they owe now, the most first. @return list<array{id: string, name: string, paisa: int}> */
    private function buyers(Business $business): array
    {
        $names = Party::query()->whereIn('id', LivestockTrade::query()->standing()->whereIn('id', FatSale::query()->select('livestock_trade_id'))->whereNotNull('party_id')->select('party_id'))->pluck('name', 'id');
        $owed = PartyBalances::receivables((string) $business->getKey(), $names->keys()->map(fn ($id) => (string) $id)->all());

        return $names->map(fn (string $name, string $id) => ['id' => $id, 'name' => $name, 'paisa' => (int) ($owed[$id] ?? 0)])->sortByDesc('paisa')->values()->all();
    }
}
