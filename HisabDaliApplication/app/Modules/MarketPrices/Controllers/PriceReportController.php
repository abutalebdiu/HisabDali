<?php

namespace App\Modules\MarketPrices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MarketPrices\Models\MarketPrice;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Requests\MarketProposalRequest;
use App\Modules\MarketPrices\Requests\PriceReportRequest;
use App\Modules\MarketPrices\Support\Markets;
use App\Modules\MarketPrices\Support\PriceBook;
use App\Modules\MarketPrices\Support\PriceException;
use App\Modules\MarketPrices\Support\Prices;
use App\Modules\MarketPrices\Support\PriceSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M29.01 A person tells what something cost at a market, or proposes a market that is not in the list. Added by hand (batch 25). */
class PriceReportController extends Controller
{
    /** What I told. */
    public function index(Request $request): View
    {
        return view('market_prices::panel.index', [
            'prices' => MarketPrice::query()->standing()->where('user_id', $request->user()->getKey())->whereIn('source', MarketPrice::PEOPLE)->with(['subject', 'market.upazila', 'market.district'])->orderByDesc('created_at')->orderBy('id')->paginate(config('hisabdali.lists.per_page')),
            'markets' => PriceMarket::query()->where('proposed_by', $request->user()->getKey())->with(['upazila', 'district'])->latest()->limit(20)->get(), 'left' => $this->left($request), 'on' => (bool) PriceSettings::get('reports_on'),
        ]);
    }

    /** First the thing (?subject=), then the market and the sum. */
    public function create(Request $request): View
    {
        $subjects = PriceSubject::query()->active()->get();
        $subject = is_string($request->query('subject')) ? $subjects->firstWhere('id', $request->query('subject')) : null;
        $data = ['subjects' => $subjects, 'subject' => $subject, 'left' => $this->left($request), 'on' => (bool) PriceSettings::get('reports_on')];

        if ($subject === null) {
            return view('market_prices::panel.pick', $data + ['own' => $this->own($subjects)]);
        }

        $place = PriceBook::placeOf(CurrentBusiness::get());
        // Only markets where it is sold, near ones first.
        $markets = PriceMarket::query()->active()->with(['upazila', 'district'])->where(fn ($q) => $q->whereDoesntHave('subjects')->orWhereHas('subjects', fn ($s) => $s->whereKey($subject->getKey())))->get();

        return view('market_prices::panel.create', $data + ['groups' => $this->near($markets, $place), 'market' => is_string($request->query('market')) ? $request->query('market') : null, 'today' => PriceBook::today(), 'formKey' => (string) Str::uuid(), 'back' => PriceSettings::get('back_days')]);
    }

    public function store(PriceReportRequest $request): RedirectResponse
    {
        $data = $request->validated();
        [$low, $high] = $request->sums();
        $subject = PriceSubject::query()->findOrFail($data['subject']);

        try {
            $price = Prices::tell($request->user(), PriceMarket::query()->findOrFail($data['market']), $subject, $data['kind'], $data['day'], $low, $high, $data['unit'], $data['grade'] ?? null, $data['note'] ?? null, $data['form_key']);
        } catch (PriceException $e) {
            return redirect()->route('panel.price_reports.create', ['subject' => $subject->getKey()])->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        return redirect()->route('panel.price_reports.index')->with('success', __('market_prices.told.'.($price->state === MarketPrice::WAITING ? 'waits_'.($price->waits_for === 'far' ? 'far' : 'first') : 'thanks')));
    }

    public function market(): View
    {
        return view('market_prices::panel.market', ['place' => PriceBook::placeOf(CurrentBusiness::get()), 'on' => (bool) PriceSettings::get('reports_on')]);
    }

    public function marketStore(MarketProposalRequest $request): RedirectResponse
    {
        try {
            Markets::propose($request->user(), $request->validated());
        } catch (PriceException $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        return redirect()->route('panel.price_reports.index')->with('success', __('market_prices.told.market'));
    }

    private function left(Request $request): int
    {
        return max(0, PriceSettings::get('daily_max') - Prices::toldToday($request->user()));
    }

    /** Things this business grows now: they stand first. */
    private function own(Collection $subjects): Collection
    {
        $crops = DB::table('operations')->where('business_id', CurrentBusiness::id())->where('status', 'active')->whereNotNull('crop_id')->distinct()->pluck('crop_id');

        return $subjects->whereIn('crop_id', $crops)->values();
    }

    /** @return array<string, array<string, string>> words of the area => market id => name */
    private function near(Collection $markets, array $place): array
    {
        $groups = [];

        foreach (['upazila', 'district', 'division', 'country'] as $area) {
            [$here, $markets] = $area === 'country' ? [$markets, collect()] : $markets->partition(fn (PriceMarket $m) => $place[$area.'_id'] !== null && $m->{$area.'_id'} === $place[$area.'_id']);

            if ($here->isNotEmpty()) {
                $groups[(string) __('market_prices.areas.'.$area)] = $here->sortBy('name_bn')->mapWithKeys(fn (PriceMarket $m) => [$m->getKey() => $m->label().', '.$m->placeLabel()])->all();
            }
        }

        return $groups;
    }
}
