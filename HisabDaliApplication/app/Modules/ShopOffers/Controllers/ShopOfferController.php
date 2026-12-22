<?php

namespace App\Modules\ShopOffers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\ShopOffers\Models\ShopCampaign;
use App\Modules\ShopOffers\Models\ShopOffer;
use App\Modules\ShopOffers\Requests\ShopOfferRequest;
use App\Modules\ShopOffers\Support\PromotionException;
use App\Modules\ShopOffers\Support\PromotionFigures;
use App\Modules\ShopOffers\Support\PromotionSettings;
use App\Modules\ShopOffers\Support\ShopOffers;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M21.02 The open business's offers, with what each brought. Added by hand (batch 18). */
class ShopOfferController extends Controller
{
    public function index(Request $request): View
    {
        $counts = collect(ShopOffer::STATES)->mapWithKeys(fn (string $s) => [$s => ShopOffer::query()->inState($s)->count()])->all();
        $state = in_array($request->query('status'), ShopOffer::STATES, true) ? (string) $request->query('status') : 'running';
        $offers = ShopOffer::query()->inState($state)->with('campaign')->withCount('listings')->orderByDesc('starts_on')->orderByDesc('id')->paginate((int) PromotionSettings::get('per_page'))->withQueryString();

        return view('shop_offers::panel.index', [
            'offers' => $offers, 'state' => $state, 'counts' => $counts, 'figures' => PromotionFigures::offers($offers->modelKeys()), 'on' => (bool) PromotionSettings::get('offers_on'), 'campaigns' => ShopCampaign::open(),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form((new ShopOffer)->forceFill(['kind' => ShopOffer::PERCENT, 'scope' => ShopOffer::LISTINGS, 'starts_on' => ShopOffer::today(), 'shop_campaign_id' => $request->query('campaign')]));
    }

    public function store(ShopOfferRequest $request): RedirectResponse
    {
        try {
            $offer = ShopOffers::save(CurrentBusiness::get(), null, $request->values(), (string) $request->user()->getKey());
        } catch (PromotionException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.shop_offers.index', ['status' => $offer->stateNow()])->with('success', __('shop_offer.done.saved'));
    }

    public function edit(string $offer): View|RedirectResponse
    {
        $row = ShopOffer::query()->findOrFail($offer);

        return in_array($row->stateNow(), ['over', 'stopped'], true) ? redirect()->route('panel.shop_offers.index', ['status' => $row->stateNow()]) : $this->form($row);
    }

    public function update(ShopOfferRequest $request, string $offer): RedirectResponse
    {
        try {
            $row = ShopOffers::save(CurrentBusiness::get(), ShopOffer::query()->findOrFail($offer), $request->values(), (string) $request->user()->getKey());
        } catch (PromotionException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.shop_offers.index', ['status' => $row->stateNow()])->with('success', __('shop_offer.done.saved'));
    }

    public function stop(Request $request, string $offer): RedirectResponse
    {
        try {
            ShopOffers::stop(ShopOffer::query()->findOrFail($offer), 'seller', null, (string) $request->user()->getKey());
        } catch (PromotionException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.shop_offers.index')->with('success', __('shop_offer.done.stopped'));
    }

    private function form(ShopOffer $offer): View
    {
        return view('shop_offers::panel.form', [
            'offer' => $offer, 'begun' => $offer->exists && $offer->stateNow() === 'running', 'products' => self::products(), 'picked' => $offer->exists ? $offer->listings()->pluck('online_listings.id')->all() : [],
            'campaigns' => ShopCampaign::open(), 'limit' => DiscountLimits::limitFor(CurrentBusiness::get(), (string) request()->user()->getKey()),
        ]);
    }

    /** The shop's own products to pick from, with their usual price. @return array<string, string> */
    public static function products(): array
    {
        return OnlineListing::query()->goods()->whereIn('status', [OnlineListing::LIVE, OnlineListing::PAUSED])->with('variants.unit')->orderBy('name')->limit((int) PromotionSettings::get('pick_products'))->get()
            ->mapWithKeys(function (OnlineListing $l) {
                $row = $l->variants->filter(fn ($v) => ($v->price_before_paisa ?? $v->price_now_paisa) !== null)->sortBy(fn ($v) => $v->price_before_paisa ?? $v->price_now_paisa)->first();

                return [(string) $l->getKey() => $l->title().($row === null ? '' : ', '.Money::show((int) ($row->price_before_paisa ?? $row->price_now_paisa)).' / '.$row->unitLabel())];
            })->all();
    }
}
