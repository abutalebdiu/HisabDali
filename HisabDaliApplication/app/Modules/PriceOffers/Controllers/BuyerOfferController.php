<?php

namespace App\Modules\PriceOffers\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\PriceOffers\Models\PriceOffer;
use App\Modules\PriceOffers\Models\PriceOfferLine;
use App\Modules\PriceOffers\Requests\PriceAnswerRequest;
use App\Modules\PriceOffers\Requests\PriceAskRequest;
use App\Modules\PriceOffers\Requests\QuoteAskRequest;
use App\Modules\PriceOffers\Support\OfferQuotation;
use App\Modules\PriceOffers\Support\OfferRows;
use App\Modules\PriceOffers\Support\PriceOfferException;
use App\Modules\PriceOffers\Support\PriceOffers;
use App\Modules\PriceOffers\Support\PriceOfferSettings;
use App\Modules\PriceOffers\Support\PriceTalks;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\ShopOrders\Support\Cart;
use App\Modules\Storefront\Support\BuyerArea;
use App\Support\Display;
use App\Support\Site\ShopBag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** M16.05 The buyer's side: name a price, ask for several goods, answer, and put agreed goods into the bag. Added by hand (batch 17). */
class BuyerOfferController extends Controller
{
    /** The form for one product. */
    public function create(Request $request, string $slug): View
    {
        $listing = PublicListings::find($slug) ?? abort(404);
        $rows = PriceTalks::openFor($listing);
        abort_if($rows->isEmpty(), 404);

        return view('price_offers::site.ask', ['listing' => $listing, 'rows' => $rows, 'district' => BuyerArea::district(), 'why' => PriceOffers::whyNot($listing->business, $request->user())]);
    }

    public function store(PriceAskRequest $request, string $slug): RedirectResponse
    {
        $listing = PublicListings::find($slug) ?? abort(404);

        try {
            $offer = PriceOffers::ask($request->user(), $listing, (string) $request->validated('variant'), $request->milli(), $request->ratePaisa(), $request->validated('note'), $request->place());
        } catch (PriceOfferException $e) {
            return redirect()->route('shop.offer.create', $slug)->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $this->done($offer, $offer->isLive() ? 'agreed' : 'sent');
    }

    /** The form for several goods of one shop (?seller=its page, or ?listing=one of its products). */
    public function quote(Request $request): View
    {
        $business = $this->shop($request);

        return view('price_offers::site.quote', [
            'business' => $business, 'products' => OfferRows::options($business), 'district' => BuyerArea::district(), 'query' => $this->query($request),
            'first' => PublicListings::find((string) $request->query('listing'))?->variants->first()?->id, 'why' => PriceOffers::whyNot($business, $request->user()),
        ]);
    }

    public function quoteStore(QuoteAskRequest $request): RedirectResponse
    {
        $business = $this->shop($request);

        try {
            $offer = PriceOffers::askQuote($request->user(), $business, $request->lines(), $request->validated('note'), $request->place());
        } catch (PriceOfferException $e) {
            return redirect()->route('shop.quote', $this->query($request))->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $this->done($offer, 'sent');
    }

    public function index(Request $request): View
    {
        return view('price_offers::site.index', [
            'offers' => PriceOffer::query()->ofBuyer($request->user())->with(['business', 'lines'])->orderByDesc('opened_at')->orderByDesc('number')->paginate((int) PriceOfferSettings::get('per_page')),
        ]);
    }

    public function show(Request $request, string $offer): Response
    {
        $row = $this->find($request->user(), $offer);

        return response()->view('price_offers::site.show', [
            'offer' => $row, 'steps' => $row->steps()->get(), 'paper' => OfferQuotation::link($row), 'left' => max(0, (int) PriceOfferSettings::get('max_rounds') - $row->rounds),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function accept(Request $request, string $offer): RedirectResponse
    {
        $pick = array_filter((array) $request->input('pick', []), is_string(...));

        return $this->act($request, $offer, 'agreed', fn (PriceOffer $row, User $user) => PriceOffers::accept($row, array_values($pick), (string) $user->getKey()));
    }

    public function counter(PriceAnswerRequest $request, string $offer): RedirectResponse
    {
        return $this->act($request, $offer, 'sent', fn (PriceOffer $row, User $user) => PriceOffers::counter($row, $request->figures(), $request->validated('note'), (string) $user->getKey()));
    }

    public function withdraw(Request $request, string $offer): RedirectResponse
    {
        return $this->act($request, $offer, 'withdrawn', fn (PriceOffer $row, User $user) => PriceOffers::withdraw($row, (string) $user->getKey()));
    }

    /** "Buy at this price": exactly the agreed quantity goes into the bag, where Deals gives it its price. */
    public function buy(Request $request, string $offer): RedirectResponse
    {
        $row = $this->find($request->user(), $offer);
        $lines = $row->isLive() ? $row->lines->filter(fn (PriceOfferLine $l) => $l->agreed && $l->used_at === null && $l->online_listing_variant_id !== null) : collect();

        if ($lines->isEmpty()) {
            return $this->back($row)->withErrors(['offer' => __('price_offer.errors.deal_gone')]);
        }

        $gone = [];
        foreach ($lines as $line) {
            $listing = $line->variant?->listing;
            $key = $listing === null || ShopBag::row((string) $listing->slug, (string) $line->online_listing_variant_id) === null ? null : ShopBag::key((string) $listing->slug, (string) $line->online_listing_variant_id);

            if ($key === null) {
                $gone[] = $line->name;

                continue;
            }

            if (! isset(Cart::items()[$key]) && Cart::full()) {
                return $this->back($row)->withErrors(['offer' => __('shop_order.cart_full', ['max' => Display::number((int) config('hisabdali.shop_orders.cart_lines'))])]);
            }

            Cart::put($key, (string) $line->qty);
        }

        return count($gone) === $lines->count() ? $this->back($row)->withErrors(['offer' => __('price_offer.errors.not_on_sale')]) : redirect()->route('shop.cart')
            ->with('status', __('price_offer.done.in_bag').($gone === [] ? '' : ' '.__('price_offer.done.not_all', ['items' => implode(', ', $gone)])));
    }

    /** @param callable(PriceOffer, User): PriceOffer $step */
    private function act(Request $request, string $number, string $done, callable $step): RedirectResponse
    {
        $row = $this->find($request->user(), $number);

        try {
            $row = $step($row, $request->user());
        } catch (PriceOfferException $e) {
            return $this->back($row)->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $this->done($row, $row->isLive() ? 'agreed' : $done);
    }

    private function find(User $user, string $number): PriceOffer
    {
        return PriceOffer::query()->ofBuyer($user)->where('number', $number)->with(['business', 'lines.variant.listing', 'lines.order.shopOrder', 'quotation'])->firstOrFail();
    }

    private function shop(Request $request): Business
    {
        $seller = $request->input('seller');
        $business = is_string($seller) && $seller !== '' ? SellerStores::visible($seller)?->business : PublicListings::find((string) $request->input('listing'))?->business;
        abort_if($business === null || ! PriceOfferSettings::takesQuotes($business), 404);

        return $business;
    }

    /** @return array<string, string> */
    private function query(Request $request): array
    {
        return array_filter(['seller' => (string) $request->input('seller'), 'listing' => (string) $request->input('listing')]);
    }

    private function back(PriceOffer $offer): RedirectResponse
    {
        return redirect()->route('account.offers.show', $offer->number);
    }

    private function done(PriceOffer $offer, string $what): RedirectResponse
    {
        return $this->back($offer)->with('status', __('price_offer.done.'.$what));
    }
}
