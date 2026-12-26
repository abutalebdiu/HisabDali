<?php

namespace App\Modules\PoultrySales\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FeedDealers\Support\Dealers;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyBalances;
use App\Modules\Pos\Support\PosSettings;
use App\Modules\PoultryEggs\Controllers\RefusesPoultry;
use App\Modules\PoultryEggs\Support\EggSettings;
use App\Modules\PoultryEggs\Support\EggStore;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultrySales\Models\PoultrySale;
use App\Modules\PoultrySales\Requests\FarmSaleRequest;
use App\Modules\PoultrySales\Support\FarmSales;
use App\Modules\PoultrySales\Support\SaleWords;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M57.04 Sales of eggs, birds, litter and bags: the list, the form, one sale, its receipt, taking it back. Added by hand (batch 35). */
class PoultrySaleController extends Controller
{
    use RefusesPoultry;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $query = LivestockTrade::query()->standing()->where('kind', LivestockTrade::SALE)->whereBetween('done_on', [$period->from->toDateString(), $period->to->toDateString()]);
        $sums = (clone $query)->toBase()->selectRaw('count(*) as n, coalesce(sum(total_paisa), 0)::bigint as paisa')->first();
        $sales = $query->with(['lines', 'party', 'voucher', 'batch.operation', 'batch.unit.asset'])->orderByDesc('done_on')->orderByDesc('created_at')->paginate((int) EggSettings::get('per_page'))->withQueryString();

        return view('poultry_sales::index', [
            'sales' => $sales, 'sums' => $sums, 'period' => $period, 'hand' => EggStore::hand($business)['left'], 'debtors' => $this->debtors($business),
            'notes' => PoultrySale::query()->whereIn('livestock_trade_id', $sales->pluck('id'))->get()->keyBy('livestock_trade_id'), 'maySell' => Access::allows('agri.livestock.money.create'),
        ]);
    }

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $pick = fn (string $key) => is_string($v = old($key, $request->query($key))) ? $v : null;
        $what = in_array($pick('what'), FarmSales::WHATS, true) ? $pick('what') : 'eggs';
        $flocks = $what === 'eggs' ? Flocks::layers($business) : Flocks::running($business);
        $heads = Heads::many('livestock_batch_id', $flocks->map(fn (LivestockBatch $b) => (string) $b->getKey())->all());
        $waits = Records::waitingMany($flocks->map(fn (LivestockBatch $b) => (string) $b->livestock_unit_id)->unique()->values()->all());
        $thing = ['eggs' => 'eggs', 'birds' => 'meat'][$what] ?? null;
        $pays = MoneyAccounts::options();

        return view('poultry_sales::create', [
            'what' => $what, 'of' => $pick('of'), 'party' => $pick('party'), 'priceBy' => FarmSaleRequest::priceBy($what), 'units' => $what === 'eggs' ? array_keys((array) EggSettings::get('units')) : (FarmSales::UNITS[$what] ?? []), 'sizes' => (array) EggSettings::get('units'),
            'flocks' => $flocks->mapWithKeys(fn (LivestockBatch $b) => [(string) $b->getKey() => Flocks::name($b).' ('.__('poultry_sales.n_birds', ['n' => Display::number(($heads[(string) $b->getKey()] ?? null)?->alive ?? 0)]).')'])->all(),
            'wait' => $flocks->map(fn (LivestockBatch $b) => ['name' => Flocks::name($b), 'until' => $thing === null ? null : ($waits['b-'.$b->getKey()][$thing]['until'] ?? null)])->filter(fn (array $w) => $w['until'] !== null)->values()->all(),
            'hand' => $what === 'eggs' ? EggStore::hand($business)['left'] : null, 'since' => $what === 'eggs' ? FarmSales::since($business, EggSettings::today()) : null, 'today' => EggSettings::today(),
            'parties' => $this->parties(), 'mayParty' => Access::allows(TradeRequest::PARTY_KEY), 'payments' => $pays, 'payment' => Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(FarmSaleRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $trade = FarmSales::write(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.poultry_sales.show', $trade)->with('success', __('poultry_sales.done'));
        });
    }

    public function show(LivestockTrade $trade): View
    {
        $business = CurrentBusiness::get();
        $sale = $this->sale($trade);
        $dealer = $trade->party_id !== null && Access::allows('agri.livestock.dealer.view') && Dealers::all($business)->contains(fn ($d) => (string) $d->party_id === (string) $trade->party_id);

        return view('poultry_sales::show', [
            'trade' => $trade, 'sale' => $sale, 'due' => $trade->party_id === null ? 0 : PartyBalances::receivable((string) $business->getKey(), (string) $trade->party_id), 'dealer' => $dealer, 'message' => SaleWords::message($business->name, $trade, $sale),
            'mayUndo' => ! $trade->isUndone() && Access::allows('agri.livestock.money.reverse'), 'maySell' => Access::allows('agri.livestock.money.create'), 'seesProfit' => Access::allows('agri.livestock.profit.view'),
        ]);
    }

    /** The small paper for the buyer. */
    public function receipt(Request $request, LivestockTrade $trade): View
    {
        $sale = $this->sale($trade);
        $paper = in_array($request->query('paper'), PosSettings::papers(), true) ? (string) $request->query('paper') : (string) PosSettings::get('default_paper');
        $layout = PrintLayout::for(CurrentBusiness::get(), 'receipt', null, $paper);

        return view('poultry_sales::receipt', [
            'layout' => $layout, 'title' => __('poultry_sales.receipt.title', [], $layout['language']), 'docNumber' => (string) $trade->voucher?->number, 'docDate' => PrintLayout::num($layout, $trade->done_on->format('d-m-Y')),
            'trade' => $trade, 'sale' => $sale, 'paper' => $paper, 'papers' => PosSettings::papers(),
        ]);
    }

    public function undo(UndoTradeRequest $request, LivestockTrade $trade): RedirectResponse
    {
        $this->sale($trade);

        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $trade) {
            Trades::undo($trade, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.poultry_sales.show', $trade)->with('success', __('poultry_sales.undone'));
        });
    }

    /** Only sales have a page here; buying and the like stay on theirs. */
    private function sale(LivestockTrade $trade): ?PoultrySale
    {
        abort_unless($trade->kind === LivestockTrade::SALE, 404);
        $trade->load(['lines', 'party', 'voucher.lines', 'batch.operation', 'batch.unit.asset', 'unitRow.asset', 'creator:id,name', 'undoer:id,name']);

        return PoultrySale::query()->where('livestock_trade_id', $trade->getKey())->first();
    }

    /** Buyers of this farm who owe the most now, out of the books. @return list<array{id: string, name: string, paisa: int}> */
    private function debtors(Business $business): array
    {
        $names = Party::query()->whereIn('id', LivestockTrade::query()->standing()->where('kind', LivestockTrade::SALE)->whereNotNull('party_id')->select('party_id'))->pluck('name', 'id');
        $owed = array_filter(PartyBalances::receivables((string) $business->getKey(), $names->keys()->map(fn ($id) => (string) $id)->all()), fn (int $p) => $p > 0);
        arsort($owed);

        return array_map(fn (string $id, int $paisa) => ['id' => $id, 'name' => (string) $names[$id], 'paisa' => $paisa], array_keys($owed), $owed);
    }

    /** @return array<string, string> */
    private function parties(): array
    {
        return Party::query()->pickable()->orderBy('name')->limit((int) EggSettings::get('parties_max'))->get(['id', 'name', 'mobile'])
            ->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '')])->all();
    }
}
