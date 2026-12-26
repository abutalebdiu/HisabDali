<?php

namespace App\Modules\ColdLots\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\ColdLots\Models\ColdLot;
use App\Modules\ColdLots\Requests\ColdLotRequest;
use App\Modules\ColdLots\Support\ColdLots;
use App\Modules\ColdLots\Support\Farmers;
use App\Modules\ColdLots\Support\LotDesk;
use App\Modules\ColdOuts\Models\ColdOut;
use App\Modules\ColdRents\Support\RentBook;
use App\Modules\ColdRooms\Support\ColdSettings;
use App\Modules\ColdRooms\Support\SaysNo;
use App\Modules\ColdRooms\Support\Seasons;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\SackAdvances\Support\Holds;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M61.02 Sacks in the storage: the list, coming in with a slip, one lot, the slip, another room, a count, and the page of a farmer. Written by hand: LotDesk does the work. Added by hand (batch 37). */
class ColdLotController extends Controller
{
    use SaysNo;

    public function index(Request $request): View
    {
        $b = CurrentBusiness::get();
        $seasons = Seasons::all($b);
        $ask = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $season = $seasons->firstWhere('id', $ask('season')) ?? Seasons::current($b);
        $rooms = ColdLots::rooms($b, true);
        $room = $rooms->firstWhere('id', $ask('room'));
        $q = $ask('q');
        $by = $ask('by') === 'farmer' ? 'farmer' : 'lot';
        $rows = $lots = null;

        if ($season !== null && $by === 'farmer') {
            $rows = array_values(array_filter(RentBook::farmers($b, $season), fn (array $r) => $q === '' || str_contains(mb_strtolower($r['name']), mb_strtolower($q))));
        } elseif ($season !== null) {
            $digits = preg_match('/^#?\d{1,9}$/', $n = trim((string) BanglaInput::digits($q))) ? (int) ltrim($n, '#') : null;
            $like = '%'.addcslashes(mb_strtolower($q), '\\%_').'%';
            $lots = ColdLots::rows($b)->where('cold_lots.season_id', $season->getKey())->with(['party:id,name', 'places.room:id,name'])
                ->when($q !== '', fn ($w) => $w->where(fn ($w) => $digits !== null ? $w->where('slip_no', $digits)->orWhere('lot_no', $digits) : $w->whereHas('party', fn ($p) => $p->withoutGlobalScope('business')->whereRaw('lower(name) like ?', [$like]))->orWhereRaw("lower(coalesce(mark, '')) like ?", [$like])))
                ->when($room !== null, fn ($w) => $w->whereHas('places', fn ($p) => $p->where('room_id', $room->getKey())->where('sacks', '>', 0)))
                ->orderByDesc('in_on')->orderByDesc('slip_no')->paginate((int) ColdSettings::get('per_page'))->withQueryString();
        }

        return view('cold_lots::index', ['season' => $season, 'seasons' => $seasons->pluck('name', 'id')->all(), 'rooms' => $rooms, 'room' => $room, 'q' => $q, 'by' => $by, 'lots' => $lots, 'rows' => $rows, 'inside' => (int) $rooms->sum('inside'), 'fit' => (int) $rooms->where('is_active', true)->sum('sacks_fit')]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $b = CurrentBusiness::get();
        $seasons = Seasons::all($b);
        $rooms = ColdLots::rooms($b);

        if ($seasons->isEmpty() || $rooms->isEmpty()) {
            return redirect()->route($rooms->isEmpty() ? 'panel.cold_rooms.index' : 'panel.cold_seasons.index')->with('error', __('cold_lots.first.'.($rooms->isEmpty() ? 'room' : 'season')));
        }

        $season = Seasons::current($b);
        $party = is_string($request->query('party')) ? $request->query('party') : null;
        $known = ColdLot::query()->where('season_id', $season->getKey())->whereNull('undone_at');

        return view('cold_lots::create', [
            'seasons' => $seasons, 'season' => $season, 'party' => $party, 'parties' => Farmers::options(), 'mayParty' => Access::allows('core.party.party.create'), 'mayRent' => Access::allows('agri.rice_mill.storage.manage'),
            'rooms' => $rooms->mapWithKeys(fn ($r) => [(string) $r->getKey() => $r->name.($r->free === null ? '' : ' ('.__('cold_lots.free_n', ['n' => Display::number($r->free)]).')')])->all(),
            'goods' => $season->rates->pluck('goods')->merge((clone $known)->distinct()->pluck('goods'))->unique()->values(), 'varieties' => (clone $known)->whereNotNull('variety')->distinct()->limit(50)->pluck('variety'),
            'rates' => $season->rates->whereNull('party_id'), 'today' => ColdLots::today(), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(ColdLotRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $lot = LotDesk::take(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.cold_lots.show', $lot)->with('success', __('cold_lots.done.in', ['no' => Display::number($lot->slip_no)]));
        });
    }

    public function show(string $lot): View
    {
        $b = CurrentBusiness::get();
        $row = (Str::isUuid($lot) ? ColdLots::all($b)->with(['season', 'party', 'room', 'creator:id,name', 'places.room', 'moves.from', 'moves.to', 'counts.room', 'outLines.out'])->find($lot) : null) ?? abort(404);
        $rent = RentBook::rents([$row])[(string) $row->getKey()];
        $perSack = $row->kilos === null ? null : (float) $row->kilos / $row->sacks;

        return view('cold_lots::show', [
            'lot' => $row, 'rent' => $rent, 'billed' => RentBook::billed([$row])[(string) $row->getKey()], 'held' => $row->stands() ? Holds::on($row) : 0, 'why' => $row->stands() ? Holds::why($row) : null, 'perSack' => $perSack,
            'ceiling' => Access::allows('agri.rice_mill.storage.manage') ? Seasons::ceiling($row->goods, $rent, $perSack) : null, 'text' => $this->words($b->name, $row, $rent), 'rooms' => ColdLots::rooms($b), 'today' => ColdLots::today(), 'off' => LotDesk::writtenOff($row),
        ]);
    }

    public function edit(string $lot): View
    {
        $row = ColdLots::find(CurrentBusiness::get(), $lot);

        return view('cold_lots::edit', ['lot' => $row, 'billed' => RentBook::billed([$row])[(string) $row->getKey()] > 0, 'usual' => $row->rent_paisa === null ? RentBook::rents([$row])[(string) $row->getKey()] : null]);
    }

    public function update(ColdLotRequest $request, string $lot): RedirectResponse
    {
        return $this->act($lot, fn ($b, $row) => LotDesk::change($b, $row, $request->details()), 'changed');
    }

    public function destroy(ColdLotRequest $request, string $lot): RedirectResponse
    {
        return $this->act($lot, fn ($b, $row) => LotDesk::undo($b, $row, (string) $request->validated('reason'), (string) $request->user()->getKey()), 'undone');
    }

    public function move(ColdLotRequest $request, string $lot): RedirectResponse
    {
        return $this->act($lot, fn ($b, $row) => LotDesk::move($b, $row, $request->validated(), (string) $request->user()->getKey()), 'moved');
    }

    public function count(ColdLotRequest $request, string $lot): RedirectResponse
    {
        return $this->act($lot, fn ($b, $row) => LotDesk::count($b, $row, $request->validated(), (string) $request->user()->getKey()), 'counted');
    }

    /** The slip on paper: both copies on an A4, or one on an A5. */
    public function slip(Request $request, string $lot): View
    {
        $b = CurrentBusiness::get();
        $row = ColdLots::find($b, $lot);
        $paper = $request->query('paper') === 'a5' ? 'a5' : 'a4';
        $layout = PrintLayout::for($b, 'receipt', null, $paper);
        $lang = $layout['language'];

        return view('cold_lots::print.slip', ['layout' => $layout, 'title' => __('cold_lots.slip.title', [], $lang), 'docNumber' => (string) $row->slip_no, 'docDate' => PrintLayout::date($layout, $row->in_on), 'lot' => $row, 'paper' => $paper, 'rent' => RentBook::rents([$row])[(string) $row->getKey()],
            'copies' => $paper === 'a5' ? ['farmer'] : ['farmer', 'storage']]);
    }

    /** The farmer's slip got lost: counted, then printed with "second copy" on it. */
    public function again(string $lot): RedirectResponse
    {
        return $this->doing(function () use ($lot) {
            $b = CurrentBusiness::get();
            LotDesk::copy($b, ColdLots::find($b, $lot));

            return redirect()->route('panel.cold_lots.slip', $lot);
        });
    }

    /** One farmer: his lots, what went out, and for who may see it the rent. */
    public function farmer(string $party): View
    {
        $b = CurrentBusiness::get();
        $person = Party::query()->find($party) ?? abort(404);
        $lots = ColdLots::ofFarmer($b, $party)->sortByDesc(fn (ColdLot $l) => $l->in_on->toDateString().str_pad((string) $l->slip_no, 8, '0', STR_PAD_LEFT))->values();
        $seasons = $lots->pluck('season')->unique('id')->values();
        $mayRent = Access::allows('agri.rice_mill.rent.view');
        $rents = [];

        foreach ($mayRent ? $seasons : [] as $season) {
            $rents[(string) $season->getKey()] = RentBook::farmers($b, $season, $party)[0] ?? null;
        }

        return view('cold_lots::farmer', ['person' => $person, 'lots' => $lots, 'seasons' => $seasons, 'rents' => array_filter($rents), 'outs' => ColdOut::query()->where('party_id', $party)->whereNull('undone_at')->withSum('lines as sacks_sum', 'sacks')->orderByDesc('out_on')->orderByDesc('out_no')->limit(50)->get(),
            'left' => (int) $lots->sum('left'), 'mayRent' => $mayRent, 'business' => $b]);
    }

    /** @param \Closure(Business, ColdLot): mixed $do */
    private function act(string $lot, \Closure $do, string $word): RedirectResponse
    {
        return $this->doing(function () use ($lot, $do, $word) {
            $b = CurrentBusiness::get();
            $do($b, ColdLots::find($b, $lot));

            return redirect()->route('panel.cold_lots.show', $lot)->with('success', __('cold_lots.done.'.$word));
        });
    }

    /** The slip in words, to send on: no number and no address of the farmer. */
    private function words(string $business, ColdLot $lot, ?int $rent): string
    {
        $t = fn (string $key, array $with = []) => (string) __('cold_lots.slip.'.$key, $with);

        return implode("\n", array_filter([
            $business, $t('title').': '.Display::number($lot->slip_no).' ('.$lot->season->name.')', $t('farmer').': '.$lot->party?->name, $t('goods').': '.$lot->goodsLabel(), $t('sacks').': '.Display::number($lot->sacks).($lot->kilos === null ? '' : ' ('.Display::quantity($lot->kilos).' '.$t('kg').')'),
            $t('room').': '.$lot->room?->name, $t('day').': '.Display::date($lot->in_on), $t('last_day').': '.Display::date($lot->season->ends_on), $rent === null ? null : $t('rent').': '.Money::show($rent).', '.$t('sum').': '.Money::show($rent * $lot->sacks),
        ]));
    }
}
