<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\ContactRequest;
use App\Modules\HomeContent\Support\HomeContent;
use App\Modules\Listings\Support\ListingStock;
use App\Modules\SellerOrders\Support\DeliveryOptions;
use App\Modules\SellerOrders\Support\ParcelWeight;
use App\Modules\Stock\Support\Num;
use App\Modules\Storefront\Support\Banners;
use App\Modules\Storefront\Support\BuyerArea;
use App\Modules\Storefront\Support\ProductFacts;
use App\Modules\Storefront\Support\ShopFilters;
use App\Modules\Storefront\Support\StorefrontSettings;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use App\Support\Site\ShopBag;
use App\Support\Site\ShopCatalog;
use App\Support\Site\Upazilas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The shop for visitors (W-STORE, PG-W30–W36; M16.01). Products come from
 * App\Support\Site\ShopCatalog: the sellers' own online products, and the
 * sample ones after them while those are switched on. Nobody has to sign in
 * to look around. The bag, the checkout and the buyer's orders are in
 * App\Modules\ShopOrders (M17, batch 13).
 *
 * The buyer's area (M16.06) is App\Modules\Storefront\Support\BuyerArea:
 * the account's district and upazila, or what was picked in the top bar.
 * Only products that reach it are shown unless the buyer asks to see all.
 */
class ShopController extends Controller
{
    /** Saved products (M16.04 wishlist), a list of slugs in the session. */
    public const WISHLIST = 'shop.wishlist';

    /** The top bar's pick; an empty district means all districts. */
    public function location(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'district' => ['nullable', 'string', 'in:'.implode(',', array_keys(Locations::districts()))],
            'upazila' => ['nullable', 'string', 'max:80'],
        ]);
        $district = $data['district'] ?? null ?: null;
        // The upazila of the district that was there before the change is not one of the new one's.
        $upazila = $district !== null && Upazilas::valid($district, $data['upazila'] ?? null) ? $data['upazila'] : null;
        BuyerArea::pick($district, $upazila);

        return back()->with('status', $district === null
            ? __('storefront.area.cleared')
            : __('storefront.area.saved', ['place' => BuyerArea::label()]));
    }

    public function index(): View
    {
        return view('site.shop.index', [
            'banners' => Banners::running(),
            // M24.06 (batch 15): parts, words, picks and questions the admin set.
            'content' => HomeContent::page('shop'),
            'picked' => HomeContent::picked(),
            'categories' => ShopCatalog::categories(),
            'counts' => ShopCatalog::counts($district = BuyerArea::district()),
            // Nothing reaches the buyer, but there are products elsewhere.
            'elsewhere' => $district !== null && array_sum(ShopCatalog::counts()) > 0,
        ] + ShopCatalog::home($district));
    }

    public function products(Request $request): View
    {
        $filters = ShopFilters::read($request);
        $products = $filters->products();

        return view('site.shop.products', [
            'categories' => ShopCatalog::categories(),
            'counts' => ShopCatalog::counts($filters->all ? null : $filters->district),
            'current' => $filters->category,
            'filters' => $filters,
            'hidden' => $filters->notReaching($products->total()),
            'products' => $products,
        ]);
    }

    public function show(string $slug): View
    {
        $district = BuyerArea::district();
        $listing = ShopCatalog::listing($slug);

        if ($listing !== null) {
            $product = ShopCatalog::product($listing);
            $facts = ProductFacts::of($listing);
            $rows = $listing->variants->map(fn ($v) => ['row' => $v, 'quote' => ShopBag::quote($listing, $v, Num::parse((string) $v->min_order, Num::QTY))]);

            // The row that is ticked first: the one the card showed, when it can be bought.
            $chosen = $rows->first(fn ($r) => (string) $r['row']->id === $product['variant_id'] && $r['quote']['error'] === null)
                ?? $rows->first(fn ($r) => $r['quote']['error'] === null);

            return view('site.shop.listing', [
                'product' => $product,
                'listing' => $listing,
                'rows' => $rows,
                'facts' => $facts,
                'chosen' => $chosen['row']->id ?? null,
                'district' => $district,
                'reaches' => ShopCatalog::canReach($product, $district),
                // The ways to get it, with the charge of the smallest order (M15.06).
                'ways' => DeliveryOptions::for($listing->business, $listing, $district, BuyerArea::upazila(), (int) ($chosen['quote']['amount_paisa'] ?? 0),
                    $chosen === null ? 0 : ParcelWeight::ofLine($listing->business, $listing, $chosen['row']->item, $chosen['quote']['qty'], ListingStock::toBase($listing->business, $chosen['row'], $chosen['quote']['qty']))),
                'whyNoDelivery' => DeliveryOptions::whyNoDelivery($listing->business, [$listing], $district),
                'category' => ShopCatalog::category($product['category']),
                'related' => $this->related($product, $district),
            ]);
        }

        $product = ShopCatalog::find($slug);
        abort_if($product === null, 404);
        $seller = ShopCatalog::sampleSeller(SampleCatalog::seller($product['seller_slug']));

        return view($product['kind'] === 'vehicle' ? 'site.shop.vehicle' : 'site.shop.show', [
            'product' => $product,
            'district' => $district,
            'reaches' => ShopCatalog::canReach($product, $district),
            'tier' => $district ? Locations::tier($product['district'], $district, $seller['upazila'] ?? null, BuyerArea::upazila()) : null,
            'category' => ShopCatalog::category($product['category']),
            'seller' => $seller,
            'related' => $this->related($product, $district),
        ]);
    }

    /** Others of the same category that reach the buyer. */
    private function related(array $product, ?string $district): array
    {
        return $product['category'] === null ? []
            : ShopCatalog::some((int) StorefrontSettings::get('related'), $product['category'], ['reach' => $district], $product['slug']);
    }

    /** A sample seller's page. Real sellers have their own (shop.store, M15.03). */
    public function seller(string $slug): View
    {
        $seller = StorefrontSettings::samples() ? SampleCatalog::seller($slug) : null;
        abort_if($seller === null, 404);

        return view('site.shop.seller', [
            'seller' => $seller,
            'products' => ShopCatalog::samples(null, null, ['seller' => $slug]),
        ]);
    }

    /** Saved products (M16.04): kept in this browser only. */
    public function wishlist(Request $request): View
    {
        $products = array_values(array_filter(array_map(ShopCatalog::find(...), (array) $request->session()->get(self::WISHLIST, []))));

        return view('site.shop.wishlist', ['products' => $products]);
    }

    /** Save or remove a product from the list. */
    public function wishlistToggle(Request $request): RedirectResponse
    {
        $data = $request->validate(['slug' => ['required', 'string', 'max:100']]);
        $list = (array) $request->session()->get(self::WISHLIST, []);
        $saved = in_array($data['slug'], $list, true);
        // A saved one that is no longer sold can still be taken off.
        abort_if(! $saved && ShopCatalog::find($data['slug']) === null, 404);

        $list = $saved ? array_values(array_diff($list, [$data['slug']])) : [...$list, $data['slug']];
        $request->session()->put(self::WISHLIST, $list);

        return back()->with('status', __($saved ? 'account.wishlist.removed' : 'account.wishlist.added'));
    }

    /** Vehicle listing (M15.14): ask to see it, send a message, or see how to call (PG-P22). */
    public function contactSeller(string $slug): View
    {
        $product = ShopCatalog::find($slug);
        abort_if($product === null || $product['kind'] !== 'vehicle', 404);

        return view('site.shop.contact-seller', [
            'product' => $product,
            'seller' => SampleCatalog::seller($product['seller_slug']),
            'signedIn' => auth()->check(),
        ]);
    }

    /** Sample: the request is checked, not sent. */
    public function contactSellerStore(ContactRequest $request, string $slug): RedirectResponse
    {
        $product = ShopCatalog::find($slug);
        abort_if($product === null || $product['kind'] !== 'vehicle', 404);

        return redirect()->route('shop.contact', $slug)->with('sent', $request->input('kind', 'message'));
    }
}
