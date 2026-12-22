<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\CheckoutRequest;
use App\Http\Requests\Site\ContactRequest;
use App\Modules\Stock\Support\Num;
use App\Modules\Storefront\Support\Banners;
use App\Modules\Storefront\Support\StorefrontSettings;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\SampleAccount;
use App\Support\Site\SampleCatalog;
use App\Support\Site\ShopBag;
use App\Support\Site\ShopCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The shop for visitors (W-STORE, PG-W30–W36; M16.01). Products come from
 * App\Support\Site\ShopCatalog: the sellers' own online products, and the
 * sample ones after them while those are switched on. Nobody has to sign in
 * to look around. The bag lives in the session (ShopBag). Checkout still
 * makes a sample order number only, so it takes sample products only: a
 * seller's own product is never "ordered" without the seller knowing. Real
 * orders come with M17.
 *
 * Buyer location (M16.06): the district is kept in the session, set from the
 * picker in the shop's top bar or at checkout (and, once accounts are live,
 * from the district given at sign-up). Only listings that can reach it are
 * shown unless the buyer asks to see all, and the delivery charge comes from
 * the seller's district and the buyer's, under the admin's shop rules
 * (M19.08, M19.09: App\Modules\Settings\ShopRules).
 */
class ShopController extends Controller
{
    private const CART = 'shop.cart';

    private const LOCATION = 'shop.location';

    /** Saved products (M16.04 wishlist), a list of slugs in the session. */
    public const WISHLIST = 'shop.wishlist';

    /** The upazila the buyer typed at checkout, for the same-upazila rate when the admin turned it on. */
    private const UPAZILA = 'shop.upazila';

    private function district(Request $request): ?string
    {
        $district = $request->session()->get(self::LOCATION);

        return is_string($district) && Locations::district($district) ? $district : null;
    }

    /** Set or clear the buyer's district from the top-bar picker. */
    public function location(Request $request): RedirectResponse
    {
        $data = $request->validate(['district' => ['nullable', 'string', 'in:'.implode(',', array_keys(Locations::districts()))]]);

        empty($data['district'])
            ? $request->session()->forget(self::LOCATION)
            : $request->session()->put(self::LOCATION, $data['district']);

        return back()->with('status', empty($data['district'])
            ? __('site.shop.location_cleared')
            : __('site.shop.location_set', ['district' => SampleCatalog::t(Locations::district($data['district']))]));
    }

    public function index(Request $request): View
    {
        return view('site.shop.index', [
            'banners' => Banners::running(),
            'categories' => ShopCatalog::categories(),
            'counts' => ShopCatalog::counts(),
        ] + ShopCatalog::home($this->district($request)));
    }

    public function products(Request $request): View
    {
        $category = $request->query('category');
        // An old address ("books") opens the category that stands for it now.
        $category = is_string($category) ? ShopCatalog::category($category)['slug'] ?? null : null;
        $query = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $sort = in_array($request->query('sort'), ShopCatalog::sorts(), true) ? $request->query('sort') : 'popular';
        $areas = ShopCatalog::areas();
        $district = $this->district($request);
        $showAll = $request->boolean('all');
        $filters = [
            'sort' => $sort,
            'min' => $this->taka($request, 'min'),
            'max' => $this->taka($request, 'max'),
            'areas' => array_values(array_intersect(array_filter((array) $request->query('area', []), is_string(...)), array_keys($areas))),
        ];
        $products = ShopCatalog::search($category, $query, $filters + ['reach' => $showAll ? null : $district]);

        return view('site.shop.products', [
            'categories' => ShopCatalog::categories(),
            'counts' => ShopCatalog::counts(),
            'areas' => $areas,
            'sorts' => ShopCatalog::sorts(),
            'current' => $category,
            'query' => $query,
            'filters' => [...$filters, 'all' => $showAll],
            'district' => $district,
            'hidden' => $district === null ? 0 : ($showAll
                ? $products->total() - ShopCatalog::total($category, $query, $filters + ['reach' => $district])
                : ShopCatalog::total($category, $query, $filters) - $products->total()),
            'products' => $products,
        ]);
    }

    /** A price typed in a filter, whole taka; null when there is none. */
    private function taka(Request $request, string $key): ?int
    {
        $value = BanglaInput::number((string) (is_string($request->query($key)) ? $request->query($key) : ''));

        return is_numeric($value) ? (int) min(9999999, max(0, (int) $value)) : null;
    }

    public function show(Request $request, string $slug): View
    {
        $district = $this->district($request);
        $listing = ShopCatalog::listing($slug);

        if ($listing !== null) {
            $product = ShopCatalog::product($listing);
            $rows = $listing->variants->map(fn ($v) => ['row' => $v, 'quote' => ShopBag::quote($listing, $v, Num::parse((string) $v->min_order, Num::QTY))]);

            return view('site.shop.listing', [
                'product' => $product,
                'listing' => $listing,
                'rows' => $rows,
                // The row that is ticked first: the one the card showed, when it can be bought.
                'chosen' => $rows->first(fn ($r) => (string) $r['row']->id === $product['variant_id'] && $r['quote']['error'] === null)['row']->id
                    ?? $rows->first(fn ($r) => $r['quote']['error'] === null)['row']->id ?? null,
                'district' => $district,
                'reaches' => ShopCatalog::canReach($product, $district),
                'tier' => $district && $product['scope'] !== 'pickup'
                    ? Locations::tier((string) $product['district'], $district, $product['seller_upazila'], $request->session()->get(self::UPAZILA)) : null,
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
            'tier' => $district ? Locations::tier($product['district'], $district, $seller['upazila'] ?? null, $request->session()->get(self::UPAZILA)) : null,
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

    public function cart(Request $request): View
    {
        $cart = $this->bag($request, $this->district($request));

        return view('site.shop.cart', ['cart' => $cart, 'gone' => count($cart['gone'])]);
    }

    /** The bag as it stands now; what is no longer sold is taken out of it. */
    private function bag(Request $request, ?string $district, ?string $upazila = null): array
    {
        $items = (array) $request->session()->get(self::CART, []);
        $cart = ShopBag::make($items, $district, $upazila ?? $request->session()->get(self::UPAZILA));

        if ($cart['gone'] !== []) {
            $request->session()->put(self::CART, array_diff_key($items, array_flip($cart['gone'])));
        }

        return $cart;
    }

    /** Add a product to the bag; "buy now" goes straight to checkout. */
    public function add(Request $request): RedirectResponse
    {
        $request->merge(['qty' => BanglaInput::number($request->input('qty'))]);
        $request->validate(['slug' => ['required', 'string', 'max:100'], 'variant' => ['nullable', 'uuid']]);
        $slug = (string) $request->input('slug');
        $cart = (array) $request->session()->get(self::CART, []);

        if (ShopCatalog::listing($slug) !== null) {
            $found = ShopBag::row($slug, $request->input('variant'));

            if ($found === null) {
                // Several sizes and none chosen (the button of a card), or one the seller took away.
                return redirect()->route('shop.show', $slug)->withErrors(['slug' => __('storefront.bag.choose')]);
            }

            [$listing, $row] = $found;
            $product = ShopCatalog::product($listing);

            if (! ShopCatalog::canReach($product, $this->district($request))) {
                return back()->withErrors(['slug' => __('site.shop.not_your_area')]);
            }

            $data = $request->validate(['qty' => ['nullable', ...FieldRules::quantity()]], [], ['qty' => __('site.shop.qty')]);
            $key = ShopBag::key($slug, (string) $row->id);
            $qty = Num::parse((string) ($data['qty'] ?? $row->min_order), Num::QTY) + Num::parse((string) ($cart[$key] ?? '0'), Num::QTY);

            if (($error = ShopBag::quote($listing, $row, $qty)['error']) !== null) {
                return back()->withInput()->withErrors(['slug' => $error]);
            }

            $cart[$key] = Num::format($qty, 3);
        } else {
            $data = $request->validate(['qty' => ['nullable', 'integer', 'min:1', 'max:99']]);
            $product = ShopCatalog::find($slug);
            abort_if($product === null, 404);

            if (! SampleCatalog::inBag($product)) {
                return back()->withErrors(['slug' => __('site.shop.vehicle_no_bag')]);
            }
            if (! ShopCatalog::canReach($product, $this->district($request))) {
                return back()->withErrors(['slug' => __('site.shop.not_your_area')]);
            }

            $cart[$slug] = min(99, (int) ($cart[$slug] ?? 0) + (int) ($data['qty'] ?? 1));
        }

        $request->session()->put(self::CART, $cart);

        return $request->boolean('buy')
            ? redirect()->route('shop.checkout')
            : back()->with('status', __('site.shop.added'));
    }

    /** Change a line's quantity; 0 removes it. */
    public function update(Request $request): RedirectResponse
    {
        $request->merge(['qty' => BanglaInput::number($request->input('qty'))]);
        $key = (string) $request->validate(['slug' => ['required', 'string', 'max:'.ShopBag::KEY_MAX]])['slug'];
        [$slug, $variantId] = ShopBag::split($key);
        $qty = $request->validate(
            ['qty' => ['required', ...($variantId === null ? ['integer', 'min:0', 'max:99'] : ['numeric', 'decimal:0,3', 'min:0', 'max:99999999'])]],
            [], ['qty' => __('site.shop.qty')],
        )['qty'];
        $cart = (array) $request->session()->get(self::CART, []);

        if ((float) $qty === 0.0) {
            unset($cart[$key]);
        } elseif (isset($cart[$key])) {
            $found = $variantId === null ? null : ShopBag::row($slug, $variantId);

            if ($found !== null && ($error = ShopBag::quote($found[0], $found[1], Num::parse((string) $qty, Num::QTY))['error']) !== null) {
                return redirect()->route('shop.cart')->withErrors(['slug' => $error]);
            }

            $cart[$key] = $variantId === null ? (int) $qty : Num::format(Num::parse((string) $qty, Num::QTY), 3);
        }
        $request->session()->put(self::CART, $cart);

        return redirect()->route('shop.cart');
    }

    public function checkout(Request $request): View|RedirectResponse
    {
        // The address fills in from the person's own district and upazila, else the default saved address (M03.10).
        $addresses = auth()->check() ? SampleAccount::addresses() : [];
        $default = collect($addresses)->firstWhere('default', true);
        $district = old('district', $this->district($request) ?? $default['district'] ?? null);
        $thana = old('thana', $request->session()->get(self::UPAZILA) ?? ($default && $default['district'] === $district ? $default['upazila'] : null));
        $cart = $this->bag($request, is_string($district) ? $district : null, is_string($thana) ? $thana : null);

        if (($stop = $this->notReady($cart)) !== null) {
            return $stop;
        }
        $saved = collect($addresses)->first(fn ($a) => $a['district'] === $district && $a['upazila'] === $thana);

        return view('site.shop.checkout', ['cart' => $cart, 'addresses' => $addresses, 'thana' => $thana, 'line' => $saved['line'] ?? null]);
    }

    /** Back to the bag while it is empty or something in it cannot be ordered here. */
    private function notReady(array $cart): ?RedirectResponse
    {
        $back = redirect()->route('shop.cart');

        return match (true) {
            $cart['lines'] === [] => $back,
            $cart['blocked'] > 0 => $back->withErrors(['district' => __('site.shop.cart_blocked', ['count' => Display::number($cart['blocked'])])]),
            $cart['problems'] > 0 => $back->withErrors(['slug' => __('storefront.bag.fix_first')]),
            $cart['live'] > 0 => $back->withErrors(['slug' => __('storefront.bag.ask_seller')]),
            default => null,
        };
    }

    /** Sample order: checks the form, keeps a summary for the thank-you page and empties the bag. */
    public function placeOrder(CheckoutRequest $request): RedirectResponse
    {
        $request->session()->put(self::LOCATION, $request->input('district'));
        $request->session()->put(self::UPAZILA, $request->input('thana'));
        $cart = $this->bag($request, $request->input('district'), $request->input('thana'));

        if (($stop = $this->notReady($cart)) !== null) {
            return $stop;
        }

        $number = 'HD-'.now()->format('ymd').'-'.random_int(1000, 9999);
        $request->session()->put('shop.last_order', [
            'number' => $number,
            'name' => $request->input('name'),
            'mobile' => $request->input('mobile'),
            'district' => $request->input('district'),
            'thana' => $request->input('thana'),
            'address' => $request->input('address'),
            'payment' => $request->input('payment'),
            'cart' => $cart,
        ]);
        $request->session()->forget(self::CART);

        return redirect()->route('shop.order', $number);
    }

    public function order(Request $request, string $number): View
    {
        $order = $request->session()->get('shop.last_order');
        abort_if(! is_array($order) || $order['number'] !== $number, 404);

        return view('site.shop.order', ['order' => $order]);
    }

    /** Order tracking with sample steps (live status comes from M17.03 and M19.04). A number not in HD-yymmdd-nnnn form is "not found". */
    public function track(Request $request): View
    {
        $number = mb_strtoupper(mb_substr(trim((string) BanglaInput::digits((string) $request->query('number', ''))), 0, 30));
        $valid = (bool) preg_match('/^HD-[0-9]{6}-[0-9]{4}$/', $number);

        return view('site.shop.track', ['number' => $number, 'found' => $valid, 'notFound' => $number !== '' && ! $valid]);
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
