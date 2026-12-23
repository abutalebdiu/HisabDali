<?php

namespace App\Modules\MarketPrices\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\MarketPrices\Models\MarketPrice;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceReporter;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Requests\PriceCorrectionRequest;
use App\Modules\MarketPrices\Requests\ReasonRequest;
use App\Modules\MarketPrices\Support\PriceBook;
use App\Modules\MarketPrices\Support\PriceException;
use App\Modules\MarketPrices\Support\Prices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** M29.01 Prices of the markets for the admin: how today stands, what waits, all told prices, and what is done with one. Added by hand (batch 25). */
class MarketPriceController extends Controller
{
    public function index(): View
    {
        $today = PriceBook::today();
        $markets = PriceMarket::query()->active()->with(['upazila', 'district'])->get()->filter(fn (PriceMarket $m) => $m->sitsOn($today));
        $told = MarketPrice::query()->counting()->where('day', $today)->selectRaw("price_market_id, count(*) as n, count(*) filter (where state = 'checked') as checked")->groupBy('price_market_id')->toBase()->get()->keyBy('price_market_id');
        $last = MarketPrice::query()->counting()->where('day', '>=', Carbon::parse($today)->subDays(120)->toDateString())->selectRaw('price_market_id, max(day) as day')->groupBy('price_market_id')->toBase()->pluck('day', 'price_market_id');
        $waiting = MarketPrice::query()->standing()->where('state', MarketPrice::WAITING)->with(['subject', 'market.upazila', 'market.district', 'teller'])->orderBy('created_at')->paginate(config('hisabdali.lists.per_page'));

        return view('market_prices::admin.index', [
            'today' => $today, 'missing' => $markets->reject(fn (PriceMarket $m) => isset($told[$m->getKey()]))->values(), 'told' => $told, 'sitting' => $markets, 'last' => $last,
            'waiting' => $waiting, 'usual' => $this->usual($waiting->getCollection()), 'refusals' => $this->refusals($waiting->pluck('user_id')->filter()->unique()->values()->all()),
            'reporters' => PriceReporter::query()->whereIn('user_id', $waiting->pluck('user_id')->filter())->pluck('user_id')->all(),
            'proposals' => PriceMarket::query()->where('state', PriceMarket::PROPOSED)->count(), 'people' => MarketPrice::query()->standing()->where('state', MarketPrice::NEW)->where('day', '>=', Carbon::parse($today)->subDays(7)->toDateString())->count(),
        ]);
    }

    /** Every told price, with filters. */
    public function list(Request $request): View
    {
        $pick = fn (string $key, array $of) => is_string($request->query($key)) && in_array($request->query($key), $of, true) ? $request->query($key) : null;
        $state = $pick('state', [MarketPrice::WAITING, MarketPrice::NEW, MarketPrice::CHECKED, MarketPrice::REFUSED, 'replaced']);
        $source = $pick('source', [...MarketPrice::OFFICE, ...MarketPrice::PEOPLE]);
        $subjects = PriceSubject::query()->orderBy('position')->orderBy('name_bn')->get();
        $markets = PriceMarket::query()->whereIn('state', [PriceMarket::ACTIVE, PriceMarket::CLOSED])->orderBy('name_bn')->with('upazila')->get();
        $subject = $pick('subject', $subjects->modelKeys());
        $market = $pick('market', $markets->modelKeys());

        $prices = MarketPrice::query()->with(['subject', 'market.upazila', 'market.district', 'teller'])
            ->when($state === 'replaced', fn ($q) => $q->whereNotNull('replaced_at'))
            ->when($state !== 'replaced', fn ($q) => $q->whereNull('replaced_at')->when($state !== null, fn ($w) => $w->where('state', $state)))
            ->when($source !== null, fn ($q) => $q->where('source', $source))
            ->when($subject !== null, fn ($q) => $q->where('price_subject_id', $subject))
            ->when($market !== null, fn ($q) => $q->where('price_market_id', $market))
            ->orderByDesc('day')->orderByDesc('created_at')->orderBy('id')->paginate(config('hisabdali.lists.per_page'))->withQueryString();

        return view('market_prices::admin.list', compact('prices', 'state', 'source', 'subject', 'market', 'subjects', 'markets'));
    }

    /** One price: what it was before, and the form to put it right. */
    public function show(string $price): View
    {
        $row = MarketPrice::query()->with(['subject', 'market.upazila', 'market.district', 'teller'])->findOrFail($price);

        return view('market_prices::admin.show', ['price' => $row, 'next' => $row->replaced_by_id === null ? null : MarketPrice::query()->find($row->replaced_by_id),
            'olds' => MarketPrice::query()->where('replaced_by_id', $row->getKey())->orderBy('created_at')->get(), 'usual' => $this->usual(collect([$row])),
            'refusals' => $this->refusals(array_filter([$row->isByPeople() ? $row->user_id : null])), 'trusted' => $row->user_id !== null && PriceReporter::query()->where('user_id', $row->user_id)->exists()]);
    }

    public function approve(Request $request, string $price): RedirectResponse
    {
        return $this->act($price, fn (MarketPrice $p) => Prices::approve($p, $request->user('admin')), 'approved');
    }

    public function refuse(ReasonRequest $request, string $price): RedirectResponse
    {
        return $this->act($price, fn (MarketPrice $p) => Prices::refuse($p, $request->user('admin'), $request->validated('reason')), 'refused');
    }

    public function correct(PriceCorrectionRequest $request, string $price): RedirectResponse
    {
        [$low, $high] = $request->sums();

        try {
            $new = Prices::correct(MarketPrice::query()->with(['subject', 'market'])->findOrFail($price), $request->user('admin'), $low, $high, $request->validated('unit'), $request->validated('reason'));
        } catch (PriceException $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        return redirect()->route('admin.market_prices.show', $new)->with('success', __('market_prices.done.corrected'));
    }

    /** What this person tells counts as checked, or no longer. */
    public function trust(Request $request, string $price): RedirectResponse
    {
        $row = MarketPrice::query()->whereIn('source', MarketPrice::PEOPLE)->findOrFail($price);
        $person = User::query()->findOrFail($row->user_id);
        $on = $request->boolean('on');
        Prices::trust($person, $on, $request->user('admin'));

        return back()->with('success', __('market_prices.done.'.($on ? 'trusted' : 'untrusted')));
    }

    private function act(string $id, \Closure $do, string $done): RedirectResponse
    {
        try {
            $do(MarketPrice::query()->with(['subject', 'market'])->findOrFail($id));
        } catch (PriceException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('market_prices.done.'.$done));
    }

    /** The usual price beside each row, by row id. @return array<string, int> */
    private function usual(Collection $rows): array
    {
        $out = [];

        foreach ($rows->groupBy(fn (MarketPrice $p) => $p->price_market_id.'|'.$p->day->toDateString().'|'.$p->grade) as $of) {
            $usual = Prices::usual($of[0]->market, $of->pluck('price_subject_id')->unique()->values()->all(), $of[0]->day->toDateString(), $of[0]->grade);

            foreach ($of as $p) {
                if (isset($usual[$p->price_subject_id.'|'.$p->kind])) {
                    $out[$p->getKey()] = $usual[$p->price_subject_id.'|'.$p->kind];
                }
            }
        }

        return $out;
    }

    /** How many prices these people told, and how many were refused. @return array<string, object> */
    private function refusals(array $userIds): array
    {
        return $userIds === [] ? [] : MarketPrice::query()->whereIn('user_id', $userIds)->whereIn('source', MarketPrice::PEOPLE)
            ->selectRaw("user_id, count(*) as told, count(*) filter (where state = 'refused') as refused")->groupBy('user_id')->toBase()->get()->keyBy('user_id')->all();
    }
}
