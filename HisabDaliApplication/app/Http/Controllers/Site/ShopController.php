<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\CheckoutRequest;
use App\Http\Requests\Site\ContactRequest;
use App\Support\BanglaInput;
use App\Support\Site\Locations;
use App\Support\Site\SampleAccount;
use App\Support\Site\SampleCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Storefront UI (W-STORE, PG-W30–W36) with sample products. The bag lives in
 * the session and checkout makes a sample order number only: nothing is
 * stored, paid or sent. Live ordering comes with Storefront, Cart and Payment
 * (M16–M18) in R2.
 *
 * Buyer location (M16.06): the district is kept in the session, set from the
 * picker in the shop's top bar or at checkout (and, once accounts are live,
 * from the district given at sign-up). Only listings that can reach it are
 * shown unless the buyer asks to see all, and the delivery charge comes from
 * the seller's district and the buyer's, under the admin's shop rules
 * (M19.08, M19.09: App\Support\Settings\ShopRules).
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
        $products = array_values(array_filter(SampleCatalog::search(null, null, ['reach' => $this->district($request)]), [SampleCatalog::class, 'inBag']));

        return view('site.shop.index', [
            'categories' => SampleCatalog::categories(),
            'counts' => SampleCatalog::categoryCounts(),
            'featured' => array_slice($products, 0, 8),
            'deals' => array_slice(array_values(array_filter($products, fn ($p) => SampleCatalog::discount($p) >= 10)), 0, 4),
            'sellers' => array_slice(SampleCatalog::sellers(), 0, 6),
            'vehicles' => array_slice(SampleCatalog::search('vehicles'), 0, 4),
        ]);
    }

    public function products(Request $request): View
    {
        $category = $request->query('category');
        $category = is_string($category) && SampleCatalog::category($category) ? $category : null;
        $query = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $sort = in_array($request->query('sort'), SampleCatalog::SORTS, true) ? $request->query('sort') : 'popular';
        $min = is_numeric($v = BanglaInput::digits((string) $request->query('min'))) ? max(0, (int) $v) : null;
        $max = is_numeric($v = BanglaInput::digits((string) $request->query('max'))) ? max(0, (int) $v) : null;
        $areas = array_values(array_intersect((array) $request->query('area', []), array_keys(SampleCatalog::areas())));
        $district = $this->district($request);
        $showAll = $request->boolean('all');
        $filters = ['sort' => $sort, 'min' => $min, 'max' => $max, 'areas' => $areas];
        $everything = SampleCatalog::search($category, $query, $filters);
        $reaching = SampleCatalog::search($category, $query, [...$filters, 'reach' => $district]);

        return view('site.shop.products', [
            'categories' => SampleCatalog::categories(),
            'counts' => SampleCatalog::categoryCounts(),
            'areas' => SampleCatalog::areas(),
            'current' => $category,
            'query' => $query,
            'filters' => [...$filters, 'all' => $showAll],
            'district' => $district,
            'hidden' => count($everything) - count($reaching),
            'products' => $showAll ? $everything : $reaching,
        ]);
    }

    public function show(Request $request, string $slug): View
    {
        $product = SampleCatalog::find($slug);
        abort_if($product === null, 404);

        $related = array_values(array_filter(
            SampleCatalog::search($product['category']),
            fn (array $p) => $p['slug'] !== $slug,
        ));

        $district = $this->district($request);

        return view($product['kind'] === 'vehicle' ? 'site.shop.vehicle' : 'site.shop.show', [
            'product' => $product,
            'district' => $district,
            'reaches' => SampleCatalog::canReach($product, $district),
            'tier' => $district ? Locations::tier($product['district'], $district, SampleCatalog::seller($product['seller_slug'])['upazila'] ?? null, $request->session()->get(self::UPAZILA)) : null,
            'category' => SampleCatalog::category($product['category']),
            'seller' => SampleCatalog::seller($product['seller_slug']),
            'related' => array_slice($related, 0, 4),
        ]);
    }

    public function seller(string $slug): View
    {
        $seller = SampleCatalog::seller($slug);
        abort_if($seller === null, 404);

        return view('site.shop.seller', [
            'seller' => $seller,
            'products' => SampleCatalog::search(null, null, ['seller' => $slug]),
        ]);
    }

    public function cart(Request $request): View
    {
        return view('site.shop.cart', ['cart' => SampleCatalog::cart($request->session()->get(self::CART, []), $this->district($request), $request->session()->get(self::UPAZILA))]);
    }

    /** Add a product to the bag; "buy now" goes straight to checkout. */
    public function add(Request $request): RedirectResponse
    {
        $request->merge(['qty' => BanglaInput::digits($request->input('qty'))]);
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:100'],
            'qty' => ['nullable', 'integer', 'min:1', 'max:99'],
        ]);
        $product = SampleCatalog::find($data['slug']);
        abort_if($product === null, 404);
        if (! SampleCatalog::inBag($product)) {
            return back()->withErrors(['slug' => __('site.shop.vehicle_no_bag')]);
        }
        if (! SampleCatalog::canReach($product, $this->district($request))) {
            return back()->withErrors(['slug' => __('site.shop.not_your_area')]);
        }

        $cart = $request->session()->get(self::CART, []);
        $cart[$data['slug']] = min(99, ($cart[$data['slug']] ?? 0) + (int) ($data['qty'] ?? 1));
        $request->session()->put(self::CART, $cart);

        return $request->boolean('buy')
            ? redirect()->route('shop.checkout')
            : back()->with('status', __('site.shop.added'));
    }

    /** Change a line's quantity; 0 removes it. */
    public function update(Request $request): RedirectResponse
    {
        $request->merge(['qty' => BanglaInput::digits($request->input('qty'))]);
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:100'],
            'qty' => ['required', 'integer', 'min:0', 'max:99'],
        ]);

        $cart = $request->session()->get(self::CART, []);
        if ($data['qty'] === 0) {
            unset($cart[$data['slug']]);
        } elseif (isset($cart[$data['slug']])) {
            $cart[$data['slug']] = $data['qty'];
        }
        $request->session()->put(self::CART, $cart);

        return redirect()->route('shop.cart');
    }

    public function checkout(Request $request): View|RedirectResponse
    {
        // The address fills in from the person's own district and upazila, else the default saved address (M03.10).
        $addresses = $request->session()->get(AuthPageController::SIGNED_IN) ? SampleAccount::addresses() : [];
        $default = collect($addresses)->firstWhere('default', true);
        $district = old('district', $this->district($request) ?? $default['district'] ?? null);
        $thana = old('thana', $request->session()->get(self::UPAZILA) ?? ($default && $default['district'] === $district ? $default['upazila'] : null));
        $cart = SampleCatalog::cart($request->session()->get(self::CART, []), is_string($district) ? $district : null, is_string($thana) ? $thana : null);

        if ($cart['lines'] === [] || $cart['blocked'] > 0) {
            return redirect()->route('shop.cart');
        }
        $saved = collect($addresses)->first(fn ($a) => $a['district'] === $district && $a['upazila'] === $thana);

        return view('site.shop.checkout', ['cart' => $cart, 'addresses' => $addresses, 'thana' => $thana, 'line' => $saved['line'] ?? null]);
    }

    /** Sample order: checks the form, keeps a summary for the thank-you page and empties the bag. */
    public function placeOrder(CheckoutRequest $request): RedirectResponse
    {
        $request->session()->put(self::LOCATION, $request->input('district'));
        $request->session()->put(self::UPAZILA, $request->input('thana'));
        $cart = SampleCatalog::cart($request->session()->get(self::CART, []), $request->input('district'), $request->input('thana'));
        if ($cart['lines'] === []) {
            return redirect()->route('shop.cart');
        }
        if ($cart['blocked'] > 0) {
            return redirect()->route('shop.cart')->withErrors(['district' => __('site.shop.cart_blocked', ['count' => $cart['blocked']])]);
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

    /** Saved products (M16.04), sample: kept in this browser only. */
    public function wishlist(Request $request): View
    {
        $products = array_values(array_filter(array_map([SampleCatalog::class, 'find'], $request->session()->get(self::WISHLIST, []))));

        return view('site.shop.wishlist', ['products' => $products]);
    }

    /** Save or remove a product from the list. */
    public function wishlistToggle(Request $request): RedirectResponse
    {
        $data = $request->validate(['slug' => ['required', 'string', 'max:100']]);
        abort_if(SampleCatalog::find($data['slug']) === null, 404);

        $list = $request->session()->get(self::WISHLIST, []);
        $saved = in_array($data['slug'], $list, true);
        $list = $saved ? array_values(array_diff($list, [$data['slug']])) : [...$list, $data['slug']];
        $request->session()->put(self::WISHLIST, $list);

        return back()->with('status', __($saved ? 'account.wishlist.removed' : 'account.wishlist.added'));
    }

    /** Vehicle listing (M15.14): ask to see it, send a message, or see how to call (PG-P22). */
    public function contactSeller(string $slug): View
    {
        $product = SampleCatalog::find($slug);
        abort_if($product === null || $product['kind'] !== 'vehicle', 404);

        return view('site.shop.contact-seller', [
            'product' => $product,
            'seller' => SampleCatalog::seller($product['seller_slug']),
            'signedIn' => (bool) session(AuthPageController::SIGNED_IN),
        ]);
    }

    /** Sample: the request is checked, not sent. */
    public function contactSellerStore(ContactRequest $request, string $slug): RedirectResponse
    {
        $product = SampleCatalog::find($slug);
        abort_if($product === null || $product['kind'] !== 'vehicle', 404);

        return redirect()->route('shop.contact', $slug)->with('sent', $request->input('kind', 'message'));
    }
}
