<?php

namespace App\Modules\ShopOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\BuyerEntries\Support\BuyerEntries;
use App\Modules\OnlinePayments\Controllers\PayController;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\SellerOrders\Support\SellerOrderSettings;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOrders\Requests\CheckoutRequest;
use App\Modules\ShopOrders\Support\Checkout;
use App\Modules\ShopOrders\Support\CheckoutException;
use App\Modules\Storefront\Support\BuyerArea;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M17.02 Checkout (PG-P15): who it goes to, where, how each seller's goods
 * come, and what it costs. The part with the money is drawn again by
 * quote() when the place or a way changes; without JavaScript the button
 * brings the new total back first. Added by hand (batch 13).
 */
class CheckoutController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null && ! ShopRules::get('guest_orders')) {
            $request->session()->put('url.intended', route('shop.checkout'));

            return redirect()->route('login')->with('status', __('shop_order.errors.sign_in'));
        }

        // The address fills in from the buyer's own area, else the default saved address (M03.10).
        $addresses = Addresses::of($user);
        $default = $addresses[0] ?? null;
        $district = old('district', BuyerArea::district() ?? $default['district'] ?? null);
        $thana = old('thana', BuyerArea::upazila() ?? ($default !== null && $default['district'] === $district ? $default['upazila'] : null));
        $cart = CheckoutRequest::bagOf($district, $thana, old('method'));

        try {
            Checkout::ready($cart);
        } catch (CheckoutException $e) {
            return $this->toBag($e);
        }

        return view('shop_orders::checkout', [
            'cart' => $cart,
            'user' => $user,
            'addresses' => $addresses,
            'thana' => $thana,
            'line' => collect($addresses)->first(fn ($a) => $a['district'] === $district && $a['upazila'] === $thana)['line'] ?? null,
            'payments' => array_intersect_key((array) __('site.checkout.payments'), array_flip([...(array) SellerOrderSettings::get('payment_methods'), ...Gateways::forOrder($cart['total_paisa'])])),
            'books' => BuyerEntries::choices($user),
            'key' => old('key', (string) Str::uuid()),
        ]);
    }

    /** The sellers, ways and totals for the place chosen now, as a piece of the page. */
    public function quote(Request $request): Response
    {
        $cart = CheckoutRequest::bagOf($request->input('district'), $request->input('thana'), $request->input('method'));

        return response()->view('shop_orders::partials.parts', ['cart' => $cart, 'changed' => false])->header('Cache-Control', 'no-store, private');
    }

    public function store(CheckoutRequest $request): RedirectResponse
    {
        try {
            $order = Checkout::place($request->validated(), $request->bag(), $request->user());
        } catch (CheckoutException $e) {
            return $e->isBag() ? $this->toBag($e) : redirect()->route('shop.checkout')->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        // Asked once (owner's rule): a visitor whose place was not known yet need not pick it again.
        if (BuyerArea::district() === null && $request->filled('district')) {
            BuyerArea::pick($request->validated('district'), $request->validated('thana'));
        }

        if ($order->payment_method !== Gateways::COD) {
            // M18.03 (batch 15): straight on to the payment; the order page has the button too.
            return PayController::go($order);
        }

        return redirect()->route('shop.order', $order->number)->with('placed', true);
    }

    private function toBag(CheckoutException $e): RedirectResponse
    {
        $to = redirect()->route('shop.cart');

        return $e->reason === 'empty' ? $to : $to->withErrors(['slug' => $e->userMessage()]);
    }
}
