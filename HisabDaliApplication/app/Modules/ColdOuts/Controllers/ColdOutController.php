<?php

namespace App\Modules\ColdOuts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ColdLots\Models\ColdLot;
use App\Modules\ColdLots\Support\ColdLots;
use App\Modules\ColdOuts\Requests\ColdOutRequest;
use App\Modules\ColdOuts\Support\OutDesk;
use App\Modules\ColdRents\Support\RentBook;
use App\Modules\ColdRents\Support\Rents;
use App\Modules\ColdRooms\Support\ColdSettings;
use App\Modules\ColdRooms\Support\SaysNo;
use App\Modules\ColdRooms\Support\Seasons;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\SackAdvances\Support\Holds;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M61.03 Sacks going out: find the slip or the farmer, let sacks go with their rent, the gate pass, and taking it back. Written by hand: OutDesk does the work. Added by hand (batch 37). */
class ColdOutController extends Controller
{
    use SaysNo;

    /** Search by slip number or name, and what went out lately. */
    public function index(Request $request): View|RedirectResponse
    {
        $b = CurrentBusiness::get();
        $q = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $season = Seasons::current($b);
        $found = collect();

        if ($q !== '') {
            $digits = preg_match('/^#?\d{1,9}$/', $n = trim((string) BanglaInput::digits($q))) ? (int) ltrim($n, '#') : null;
            $like = '%'.addcslashes(mb_strtolower($q), '\\%_').'%';
            $found = ColdLots::rows($b)->with(['party:id,name', 'season:id,name,starts_on', 'places.room:id,name'])
                ->when($digits !== null, fn ($w) => $w->where('slip_no', $digits), fn ($w) => $w->whereHas('party', fn ($p) => $p->withoutGlobalScope('business')->whereRaw('lower(name) like ?', [$like])))
                ->orderByDesc('in_on')->orderByDesc('slip_no')->limit(60)->get()->filter(fn (ColdLot $l) => $l->getAttribute('left') > 0)->values();
            $one = $found->filter(fn (ColdLot $l) => (string) $l->season_id === (string) $season?->getKey());

            // One slip of this season: straight to the form.
            if ($digits !== null && $one->count() === 1 && Access::allows('agri.rice_mill.storage.record')) {
                return redirect()->route('panel.cold_outs.create', ['party' => $one->first()->party_id, 'lot' => $one->first()->getKey()]);
            }
        }

        return view('cold_outs::index', [
            'q' => $q, 'found' => $found->groupBy('party_id'), 'season' => $season,
            'outs' => OutDesk::query($b)->with('party:id,name')->withSum('lines as sacks_sum', 'sacks')->orderByDesc('out_on')->orderByDesc('created_at')->paginate((int) ColdSettings::get('per_page'))->withQueryString(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $b = CurrentBusiness::get();
        $party = is_string($request->query('party')) ? $request->query('party') : '';
        $all = ColdLots::ofFarmer($b, $party)->filter(fn (ColdLot $l) => $l->getAttribute('left') > 0)->values();

        if ($all->isEmpty()) {
            return redirect()->route('panel.cold_outs.index')->with('error', __('cold_outs.pick'));
        }

        // One going out is of one season: the one of the slip he came with, else the latest.
        $lot = $all->first(fn (ColdLot $l) => (string) $l->getKey() === $request->query('lot'));
        $season = ($lot ?? $all->sortByDesc(fn (ColdLot $l) => $l->season->starts_on->toDateString())->first())->season;
        $lots = $all->where('season_id', $season->getKey())->values();
        $mayRent = Access::allows('agri.rice_mill.rent.manage');
        $rents = $mayRent ? RentBook::rents($lots) : [];

        return view('cold_outs::create', [
            'person' => $all->first()->party()->first(['id', 'name']), 'season' => $season, 'lots' => $lots, 'lot' => $lot?->getKey(), 'other' => $all->count() - $lots->count(), 'held' => $lots->mapWithKeys(fn (ColdLot $l) => [(string) $l->getKey() => Holds::on($l)])->all(), 'whys' => $lots->mapWithKeys(fn (ColdLot $l) => [(string) $l->getKey() => Holds::why($l)])->filter()->all(),
            'mayRent' => $mayRent, 'rents' => $rents, 'open' => $mayRent ? RentBook::unbilled($lots) : [], 'before' => $mayRent ? RentBook::owed($b, $party) : 0, 'free' => $mayRent ? Rents::free($b, $party) : 0, 'first' => ColdSettings::of($b)['rent_first'] === 1,
            'payments' => $mayRent ? SalesBook::paymentAccounts($b) : [], 'payment' => $mayRent ? SalesBook::cashAccountId($b) : null, 'today' => ColdLots::today(), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(ColdOutRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $out = OutDesk::letGo(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey(), Access::allows('agri.rice_mill.rent.manage'));

            return redirect()->route('panel.cold_outs.show', $out)->with('success', __('cold_outs.done.out', ['no' => Display::number($out->out_no)]));
        });
    }

    public function show(string $out): View
    {
        $b = CurrentBusiness::get();
        $row = OutDesk::find($b, $out);
        $mayRent = Access::allows('agri.rice_mill.rent.view');
        $bill = $mayRent ? $row->bills->first(fn ($x) => $x->stands()) : null;

        return view('cold_outs::show', ['out' => $row, 'bill' => $bill, 'money' => $bill === null ? null : (RentBook::money($b, [(string) $bill->voucher_id])[(string) $bill->voucher_id] ?? null), 'mayRent' => $mayRent, 'lefts' => ColdLots::rows($b)->whereIn('cold_lots.id', $row->lines->pluck('lot_id'))->get()->mapWithKeys(fn (ColdLot $l) => [(string) $l->getKey() => $l->getAttribute('left')])->all()]);
    }

    /** Receipt and gate pass in one: what may leave, and for who may see it the rent. */
    public function pass(Request $request, string $out): View
    {
        $b = CurrentBusiness::get();
        $row = OutDesk::find($b, $out);
        $paper = $request->query('paper') === 'a5' ? 'a5' : 'thermal80';
        $layout = PrintLayout::for($b, 'receipt', null, $paper);
        $bill = Access::allows('agri.rice_mill.rent.view') ? $row->bills->first(fn ($x) => $x->stands()) : null;

        return view('cold_outs::print.pass', ['layout' => $layout, 'title' => __('cold_outs.pass.title', [], $layout['language']), 'docNumber' => (string) $row->out_no, 'docDate' => PrintLayout::date($layout, $row->out_on), 'out' => $row, 'paper' => $paper, 'bill' => $bill, 'money' => $bill === null ? null : (RentBook::money($b, [(string) $bill->voucher_id])[(string) $bill->voucher_id] ?? null)]);
    }

    public function destroy(ColdOutRequest $request, string $out): RedirectResponse
    {
        return $this->doing(function () use ($request, $out) {
            $b = CurrentBusiness::get();
            OutDesk::undo($b, OutDesk::find($b, $out), (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.cold_outs.show', $out)->with('success', __('cold_outs.done.undone'));
        });
    }
}
