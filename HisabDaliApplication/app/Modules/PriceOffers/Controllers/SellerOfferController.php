<?php

namespace App\Modules\PriceOffers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingPrices;
use App\Modules\Listings\Support\ListingStock;
use App\Modules\PriceOffers\Models\PriceOffer;
use App\Modules\PriceOffers\Models\PriceTalk;
use App\Modules\PriceOffers\Requests\PriceAnswerRequest;
use App\Modules\PriceOffers\Requests\PriceRefuseRequest;
use App\Modules\PriceOffers\Requests\PriceTalkRequest;
use App\Modules\PriceOffers\Support\OfferQuotation;
use App\Modules\PriceOffers\Support\OfferRows;
use App\Modules\PriceOffers\Support\PriceOfferException;
use App\Modules\PriceOffers\Support\PriceOffers;
use App\Modules\PriceOffers\Support\PriceOfferSettings;
use App\Modules\PriceOffers\Support\PriceTalks;
use App\Modules\Stock\Support\Num;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M16.05 Price offers and bulk requests to the open business, and which of its prices can be talked about. Added by hand (batch 17). */
class SellerOfferController extends Controller
{
    public const TABS = ['mine', 'buyer', 'agreed', 'over'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $search = trim((string) $request->query('q', ''));
        $counts = collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($t)->count()])->all();
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : 'mine';

        return view('price_offers::panel.index', [
            'offers' => $this->of($tab)->search($search)->with('lines')->orderBy('opened_at', $tab === 'mine' ? 'asc' : 'desc')->orderBy('id')->paginate((int) PriceOfferSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'counts' => $counts, 'search' => $search,
            'quotes' => (bool) (($business->settings ?? [])[PriceOfferSettings::QUOTES] ?? false),
            'talks' => PriceTalk::query()->where('business_id', $business->getKey())->where('is_on', true)->distinct()->count('online_listing_id'),
        ]);
    }

    public function show(string $offer): View
    {
        $business = CurrentBusiness::get();
        $row = $this->find($offer);
        $row->load(['lines.variant.listing', 'lines.variant.item.baseUnit', 'lines.variant.item.packUnit', 'lines.variant.unit', 'lines.order', 'quotation']);
        $facts = [];

        foreach ($row->lines as $line) {
            if ($line->variant?->listing === null) {
                continue;
            }

            $now = $line->milli() > 0 ? ListingPrices::quote($business, $line->variant, $line->milli())['rate_paisa'] : ListingPrices::base($business, $line->variant);
            $talk = PriceTalks::on((string) $line->variant->id);
            $facts[(string) $line->getKey()] = ['now' => $now, 'stock' => $line->variant->qtyText(Num::format(ListingStock::orderable($business, $line->variant->listing, $line->variant), 3)), 'lowest' => $talk?->lowest_paisa];
        }

        return view('price_offers::panel.show', [
            'offer' => $row, 'steps' => $row->steps()->with('writer')->get(), 'facts' => $facts,
            'products' => $row->waitsOn(PriceOffer::SELLER) && $row->lines->contains('online_listing_variant_id', null) ? OfferRows::options($business) : [],
            'mayTake' => $row->lines->where('can_give', true)->every(fn ($l) => $l->rate_paisa !== null && $l->online_listing_variant_id !== null),
            'mayPaper' => Access::allows('core.sales.quotation.create') && Access::allows('core.sales.quotation.send'),
        ]);
    }

    public function answer(PriceAnswerRequest $request, string $offer): RedirectResponse
    {
        $paper = $request->boolean('quotation') && Access::allows('core.sales.quotation.create') && Access::allows('core.sales.quotation.send');
        $userId = (string) $request->user()->getKey();

        return $this->act($offer, 'answered', fn (PriceOffer $row) => PriceOffers::answer(CurrentBusiness::get(), $row, $request->figures(), $request->validated('note'), $userId,
            $paper ? fn (PriceOffer $done) => OfferQuotation::make(CurrentBusiness::get(), $done, $userId) : null));
    }

    public function take(Request $request, string $offer): RedirectResponse
    {
        return $this->act($offer, 'taken', fn (PriceOffer $row) => PriceOffers::take(CurrentBusiness::get(), $row, (string) $request->user()->getKey()));
    }

    public function refuse(PriceRefuseRequest $request, string $offer): RedirectResponse
    {
        return $this->act($offer, 'refused', fn (PriceOffer $row) => PriceOffers::refuse(CurrentBusiness::get(), $row, (string) $request->validated('why'), (string) $request->user()->getKey()));
    }

    /** Does the shop take requests for several goods? */
    public function quotes(Request $request): RedirectResponse
    {
        PriceOfferSettings::saveQuotes(CurrentBusiness::get(), $request->boolean('on'));

        return redirect()->route('panel.price_offers.index')->with('success', __('price_offer.done.quotes_'.($request->boolean('on') ? 'on' : 'off')));
    }

    /** May the price of this product be talked about? */
    public function talk(string $onlineListing): View
    {
        $listing = $this->listing($onlineListing);

        return view('price_offers::panel.talk', ['listing' => $listing, 'talks' => PriceTalks::of($listing), 'prices' => $listing->variants->mapWithKeys(fn ($v) => [(string) $v->id => ListingPrices::base(CurrentBusiness::get(), $v)])->all()]);
    }

    public function saveTalk(PriceTalkRequest $request, string $onlineListing): RedirectResponse
    {
        $listing = $this->listing($onlineListing);

        try {
            PriceTalks::save(CurrentBusiness::get(), $listing, $request->rows(), (string) $request->user()->getKey());
        } catch (PriceOfferException $e) {
            return redirect()->route('panel.price_offers.talk', $listing)->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.online_listings.show', $listing)->with('success', __('price_offer.done.talk_saved'));
    }

    private function of(string $tab)
    {
        $rows = PriceOffer::query()->ofSeller(CurrentBusiness::get());

        return match ($tab) {
            'mine' => $rows->where('state', PriceOffer::OPEN)->where('waits_on', PriceOffer::SELLER),
            'buyer' => $rows->where('state', PriceOffer::OPEN)->where('waits_on', PriceOffer::BUYER),
            'agreed' => $rows->where('state', PriceOffer::AGREED),
            default => $rows->whereNotIn('state', [PriceOffer::OPEN, PriceOffer::AGREED]),
        };
    }

    private function find(string $number): PriceOffer
    {
        return PriceOffer::query()->ofSeller(CurrentBusiness::get())->where('number', $number)->with('lines')->firstOrFail();
    }

    private function listing(string $id): OnlineListing
    {
        $listing = OnlineListing::query()->with(['variants.unit', 'variants.item.baseUnit', 'variants.item.packUnit', 'variants.tiers'])->findOrFail($id);
        abort_if($listing->isBig(), 404);

        return $listing;
    }

    /** @param Closure(PriceOffer): PriceOffer $step */
    private function act(string $number, string $done, Closure $step): RedirectResponse
    {
        $row = $this->find($number);
        $to = redirect()->route('panel.price_offers.show', $row->number);

        try {
            $step($row);
        } catch (PriceOfferException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('success', __('price_offer.done.'.$done));
    }
}
