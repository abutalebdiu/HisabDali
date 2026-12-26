<?php

namespace App\Modules\PaddyBuys\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Modules\MillRuns\Controllers\RefusesMill;
use App\Modules\MillRuns\Models\MillGood;
use App\Modules\MillRuns\Support\Kilos;
use App\Modules\MillRuns\Support\MillGoods;
use App\Modules\MillRuns\Support\MillPapers;
use App\Modules\MillRuns\Support\MillSettings;
use App\Modules\PaddyBuys\Requests\PaddyBuyRequest;
use App\Modules\PaddyBuys\Support\PaddyBuys;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M61.01 Buying paddy: the list by day with sums, one small form, one purchase with its slip, taking it back. Added by hand (batch 37). */
class PaddyBuyController extends Controller
{
    use RefusesMill;

    public function index(Request $request): View
    {
        $b = CurrentBusiness::get();
        $period = $this->period($request);
        $query = PaddyBuys::vouchers($b, $period->from->toDateString(), $period->to->toDateString());
        // The sum above the list is of all that stand in these days, not only of this page.
        $all = PaddyBuys::add(PaddyBuys::rows($b, (clone $query)->posted()->reorder()->pluck('vouchers.id')->map(strval(...))->all()));
        $buys = $query->with('party')->paginate((int) config('hisabdali.lists.per_page'))->withQueryString();

        return view('paddy_buys::paddy_buys.index', ['buys' => $buys, 'rows' => PaddyBuys::rows($b, $buys->getCollection()->map(fn (Voucher $v) => (string) $v->getKey())->all()), 'all' => $all, 'period' => $period, 'maund' => Kilos::maund($b), 'money' => $this->money(), 'goods' => MillGoods::options($b, MillGood::PADDY) !== []]);
    }

    public function create(): View|RedirectResponse
    {
        $b = CurrentBusiness::get();
        $goods = MillGoods::options($b, MillGood::PADDY);

        // Without paddy on the list there is nothing to buy: first the goods.
        if ($goods === []) {
            return redirect()->route('panel.mill_goods.index')->with('error', __('paddy_buys.no_goods'));
        }

        $stores = Stores::options($b);
        $usual = MillSettings::usualOff($b);

        return view('paddy_buys::paddy_buys.create', $this->payments() + ['formKey' => (string) Str::uuid(), 'today' => MillSettings::today(), 'goods' => $goods, 'maund' => Kilos::maund($b), 'stores' => count($stores) > 1 ? $stores : [], 'store' => (string) Stores::ensureDefault($b)->id,
            'parties' => $this->parties(), 'mayParty' => Access::allows(TradeRequest::PARTY_KEY), 'usualOff' => $usual === null ? null : Kilos::plain($usual)]);
    }

    public function store(PaddyBuyRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $b = CurrentBusiness::get();
            $item = MillGoods::need($b, $request->validated('item_id'), MillGood::PADDY, 'item_id')->item;
            $row = PaddyBuys::write($b, $request->details(Kilos::maund($b, $item, (string) $request->validated('day'))), (string) $request->user()->getKey());

            return redirect()->route('panel.paddy_buys.show', $row)->with('success', __('paddy_buys.done.bought'));
        });
    }

    public function show(string $buy): View
    {
        $b = CurrentBusiness::get();
        $row = PaddyBuys::find($b, $buy);
        $money = $this->money();

        return view('paddy_buys::paddy_buys.show', ['buy' => $row, 'v' => $row->voucher, 'sums' => PaddyBuys::rows($b, [(string) $row->voucher_id])[(string) $row->voucher_id], 'mended' => PaddyBuys::mended($row), 'money' => $money, 'words' => $money ? PaddyBuys::words($b, $row) : null,
            'mayUndo' => $row->voucher->isPosted() && Access::allows('core.purchase.purchase.reverse')]);
    }

    /** The slip for the farmer. */
    public function slip(string $buy): Response
    {
        abort_unless($this->money(), 403);
        $b = CurrentBusiness::get();
        $row = PaddyBuys::find($b, $buy);

        return response()->view('paddy_buys::paddy_buys.slip', ['layout' => MillPapers::layout($b), 'title' => __('paddy_buys.slip'), 'docNumber' => Display::digits((string) $row->voucher->number), 'docDate' => Display::date($row->voucher->voucher_date), 'buy' => $row, 'v' => $row->voucher]);
    }

    public function undo(UndoTradeRequest $request, string $buy): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $buy) {
            $row = PaddyBuys::find(CurrentBusiness::get(), $buy);
            PaddyBuys::undo($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.paddy_buys.show', $row)->with('success', __('paddy_buys.done.undone'));
        });
    }

    public function paper(Request $request): Response
    {
        return $this->file($request, false);
    }

    public function export(Request $request): Response
    {
        return $this->file($request, true);
    }

    // ------------------------------------------------------------------ steps

    private function file(Request $request, bool $excel): Response
    {
        $b = CurrentBusiness::get();
        $period = $this->period($request);
        $vouchers = PaddyBuys::vouchers($b, $period->from->toDateString(), $period->to->toDateString())->posted()->with('party')->limit(5000)->get();

        return MillPapers::buys($b, $request->user(), $period, $vouchers, PaddyBuys::rows($b, $vouchers->map(fn (Voucher $v) => (string) $v->getKey())->all()), $this->money(), $excel);
    }

    /** @return array<string, string> */
    private function parties(): array
    {
        return Party::query()->pickable()->orderBy('name')->limit(1000)->get(['id', 'name', 'mobile'])->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '')])->all();
    }
}
