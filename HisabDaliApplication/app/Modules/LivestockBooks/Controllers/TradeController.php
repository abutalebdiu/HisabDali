<?php

namespace App\Modules\LivestockBooks\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Units;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Models\LivestockTradeLine;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\LivestockBooks\Support\Waiting;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M30.02 Buying, selling, eating at home and giving away: the list, the form, one of them, taking it back. Added by hand (batch 25). */
class TradeController extends Controller
{
    use RefusesTrade;

    /** Several animals or batches together: key in the form => what. */
    private const TOGETHER = ['all-milk' => 'milk', 'all-eggs' => 'eggs'];

    public function index(Request $request): View
    {
        $this->sees();
        $business = CurrentBusiness::get();
        $kind = in_array($request->query('kind'), LivestockTrade::KINDS, true) ? $request->query('kind') : null;
        $of = Units::resolve($business, is_string($request->query('of')) ? $request->query('of') : null);
        // Of one animal everything, else this month.
        $period = $of !== null && ! $request->has('period') ? null : ReportPeriod::fromRequest($request, 'this_month');
        $query = LivestockTrade::query()->when($period, fn ($q) => $q->whereBetween('done_on', [$period->from->toDateString(), $period->to->toDateString()]))
            ->when($of !== null, fn ($q) => $of[1] !== null ? $q->where('livestock_batch_id', $of[1]->getKey()) : $q->where('livestock_unit_id', $of[0]->getKey()));
        $sums = (clone $query)->standing()->toBase()->groupBy('kind')->selectRaw('kind, sum(total_paisa) as paisa, count(*) as n')->get()->keyBy('kind');

        return view('livestock_books::trades.index', [
            'trades' => $query->when($kind, fn ($q) => $q->where('kind', $kind))->with(['lines', 'unitRow.asset', 'batch.operation', 'batch.unit.asset', 'party', 'voucher'])->orderByDesc('done_on')->orderByDesc('created_at')->paginate((int) LivestockBooksSettings::get('per_page'))->withQueryString(),
            'sums' => $sums, 'kind' => $kind, 'period' => $period, 'of' => $of, 'ofKey' => $of === null ? null : Units::key(...$of), 'mayTrade' => Access::allows('agri.livestock.money.create'),
        ]);
    }

    /** What, of which one, then the form; each step is a link, so that nothing needs javascript. */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $kind = old('kind', $request->query('kind'));
        $kind = in_array($kind, LivestockTrade::KINDS, true) ? $kind : null;
        $key = old('of', $request->query('of'));
        $holders = Units::holders($business);
        $together = $kind !== LivestockTrade::BUY && is_string($key) ? (self::TOGETHER[$key] ?? null) : null;
        $holder = is_string($key) ? ($holders[$key] ?? null) : null;

        if ($kind === null || ($holder === null && $together === null)) {
            return view('livestock_books::trades.pick', ['kind' => $kind, 'of' => $holder?->key, 'holders' => $holders, 'together' => $kind === LivestockTrade::BUY ? [] : $this->together($holders)]);
        }

        [$unit, $batch] = [$holder?->unit, $holder?->batch];
        $whats = $together !== null ? [$together] : $this->whats($unit, $kind);
        $what = old('what', $request->query('what'));
        $what = in_array($what, $whats, true) ? $what : $whats[0];
        $heads = $what === LivestockTradeLine::HEADS;
        $pays = MoneyAccounts::options();
        $fish = $heads && $unit->isPond();

        return view('livestock_books::trades.create', [
            'kind' => $kind, 'key' => $key, 'holder' => $holder, 'unit' => $unit, 'batch' => $batch, 'whats' => $whats, 'what' => $what, 'heads' => $heads, 'fish' => $fish,
            'kinds' => $batch === null || ! $heads ? collect() : $batch->kinds()->get(), 'rows' => $fish ? [(int) LivestockBooksSettings::get('fish_rows'), (int) LivestockBooksSettings::get('fish_rows_max')] : [1, 1],
            'counted' => $kind === LivestockTrade::BUY && $batch !== null ? $this->unpaid($batch) > 0 : null,
            'wait' => $kind === LivestockTrade::BUY ? [] : Waiting::on($business, $unit, $batch, $what, LivestockBooksSettings::today()),
            'parties' => $this->parties(), 'party' => $request->query('party'), 'mayParty' => Access::allows(TradeRequest::PARTY_KEY), 'payments' => $pays,
            'payment' => Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(TradeRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $data = $request->details();
        $key = (string) $request->validated('of');

        return $this->doing(function () use ($business, $request, $data, $key) {
            $of = isset(self::TOGETHER[$key]) && self::TOGETHER[$key] === $data['what'] ? null : (Units::resolve($business, $key) ?? throw new LivestockBooksException('unit', [], 'of'));
            $trade = Trades::write($business, $of === null ? null : ($of[1] ?? $of[0]), $data, (string) $request->user()->getKey());

            return redirect()->route('panel.livestock_books.trades.show', $trade)->with('success', __('livestock_books.done.'.$trade->kind));
        });
    }

    public function show(LivestockTrade $trade): View
    {
        $this->sees();
        $trade->load(['lines', 'unitRow.asset', 'batch.operation', 'batch.unit.asset', 'party', 'voucher.lines', 'creator:id,name', 'undoer:id,name']);

        return view('livestock_books::trades.show', [
            'trade' => $trade, 'of' => $trade->batch ?? $trade->unitRow, 'ofKey' => $trade->unitRow === null ? 'all-'.$trade->lines->first()->what : Units::key($trade->unitRow, $trade->batch),
            'heads' => $trade->unitRow === null || ($trade->batch === null && ! $trade->unitRow->isAnimal()) ? null : Heads::of($trade->batch ?? $trade->unitRow),
            'mayUndo' => ! $trade->isUndone() && Access::allows('agri.livestock.money.reverse'), 'mayTrade' => Access::allows('agri.livestock.money.create'), 'seesProfit' => Access::allows('agri.livestock.profit.view'),
        ]);
    }

    public function undo(UndoTradeRequest $request, LivestockTrade $trade): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $trade) {
            Trades::undo($trade, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.livestock_books.trades.show', $trade)->with('success', __('livestock_books.done.undone'));
        });
    }

    private function sees(): void
    {
        abort_unless(Access::allows('agri.livestock.profit.view') || Access::allows('agri.livestock.money.create'), 403);
    }

    /** What may be sold, eaten or given of one. @return list<string> */
    private function whats(LivestockUnit $unit, string $kind): array
    {
        if ($kind === LivestockTrade::BUY || $unit->isPond()) {
            return [LivestockTradeLine::HEADS];
        }

        return array_values(array_filter([LivestockTradeLine::HEADS, ...array_keys((array) LivestockBooksSettings::get('produce'))], fn (string $w) => match ($w) {
            'milk' => LivestockSettings::givesMilk($unit->kind) && $unit->sex !== 'male',
            'eggs' => ! $unit->isAnimal() && LivestockSettings::givesEggs($unit->kind),
            'wool' => in_array($unit->kind, ['sheep', 'goat', 'other'], true),
            default => true,
        }));
    }

    /** Milk or eggs of several together, when more than one gives them. @return list<string> keys */
    private function together(Collection $holders): array
    {
        $n = fn (string $what) => $holders->filter(fn (object $h) => in_array($what, $this->whats($h->unit, LivestockTrade::SALE), true))->count();

        return array_keys(array_filter(self::TOGETHER, fn (string $what) => $n($what) > 1));
    }

    /** Heads that were counted when the batch began and have no price yet. */
    private function unpaid(LivestockBatch $batch): int
    {
        $paid = LivestockTradeLine::query()->whereIn('livestock_trade_id', LivestockTrade::query()->standing()->where('kind', LivestockTrade::BUY)->where('livestock_batch_id', $batch->getKey())->select('id'))->sum('heads');

        return Heads::of($batch)->in - (int) $paid;
    }

    /** @return array<string, string> */
    private function parties(): array
    {
        return Party::query()->where('status', Party::ACTIVE)->orderBy('name')->limit((int) LivestockBooksSettings::get('parties_max'))->get(['id', 'name', 'mobile'])
            ->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '')])->all();
    }
}
