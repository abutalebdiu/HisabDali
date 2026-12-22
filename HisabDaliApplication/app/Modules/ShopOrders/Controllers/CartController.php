<?php

namespace App\Modules\ShopOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ShopOrders\Support\Cart;
use App\Modules\Stock\Support\Num;
use App\Modules\Storefront\Support\BuyerArea;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use App\Support\Site\SampleCatalog;
use App\Support\Site\ShopBag;
use App\Support\Site\ShopCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M17.01 The buyer's bag (PG-P14): look, add, change and take out. Nobody has to sign in. Moved here from the shop's pages and kept per account in batch 13. */
class CartController extends Controller
{
    public function show(): View
    {
        $cart = ShopBag::make(Cart::items(), BuyerArea::district(), BuyerArea::upazila());

        // What is no longer sold is taken out of it.
        if ($cart['gone'] !== []) {
            Cart::remove($cart['gone']);
        }

        return view('shop_orders::cart', ['cart' => $cart, 'gone' => count($cart['gone'])]);
    }

    /** Add a product to the bag; "buy now" goes straight to checkout. */
    public function add(Request $request): RedirectResponse
    {
        $request->merge(['qty' => BanglaInput::number($request->input('qty'))]);
        $request->validate(['slug' => ['required', 'string', 'max:100'], 'variant' => ['nullable', 'uuid']]);
        $slug = (string) $request->input('slug');
        $items = Cart::items();

        if (ShopCatalog::listing($slug) !== null) {
            $found = ShopBag::row($slug, $request->input('variant'));

            if ($found === null) {
                // Several sizes and none chosen (the button of a card), or one the seller took away.
                return redirect()->route('shop.show', $slug)->withErrors(['slug' => __('storefront.bag.choose')]);
            }

            [$listing, $row] = $found;

            if (! ShopCatalog::canReach(ShopCatalog::product($listing), BuyerArea::district())) {
                return back()->withErrors(['slug' => __('site.shop.not_your_area')]);
            }

            $data = $request->validate(['qty' => ['nullable', ...FieldRules::quantity()]], [], ['qty' => __('site.shop.qty')]);
            $key = ShopBag::key($slug, (string) $row->id);
            $qty = Num::parse((string) ($data['qty'] ?? $row->min_order), Num::QTY) + Num::parse((string) ($items[$key] ?? '0'), Num::QTY);

            if (($error = ShopBag::quote($listing, $row, $qty)['error']) !== null) {
                return back()->withInput()->withErrors(['slug' => $error]);
            }

            $new = Num::format($qty, 3);
        } else {
            $data = $request->validate(['qty' => ['nullable', 'integer', 'min:1', 'max:99']]);
            $product = ShopCatalog::find($slug);
            abort_if($product === null, 404);

            if (! SampleCatalog::inBag($product)) {
                return back()->withErrors(['slug' => __('site.shop.vehicle_no_bag')]);
            }
            if (! ShopCatalog::canReach($product, BuyerArea::district())) {
                return back()->withErrors(['slug' => __('site.shop.not_your_area')]);
            }

            $key = $slug;
            $new = min(99, (int) ($items[$key] ?? 0) + (int) ($data['qty'] ?? 1));
        }

        if (! isset($items[$key]) && Cart::full()) {
            return back()->withErrors(['slug' => __('shop_order.cart_full', ['max' => Display::number((int) config('hisabdali.shop_orders.cart_lines'))])]);
        }

        Cart::put($key, $new);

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

        if ((float) $qty === 0.0) {
            Cart::put($key, null);
        } elseif (isset(Cart::items()[$key])) {
            $found = $variantId === null ? null : ShopBag::row($slug, $variantId);

            if ($found !== null && ($error = ShopBag::quote($found[0], $found[1], Num::parse((string) $qty, Num::QTY))['error']) !== null) {
                return redirect()->route('shop.cart')->withErrors(['slug' => $error]);
            }

            Cart::put($key, $variantId === null ? (int) $qty : Num::format(Num::parse((string) $qty, Num::QTY), 3));
        }

        return redirect()->route('shop.cart');
    }
}
