<?php

namespace App\Modules\Coupons\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Coupons\Support\CouponCount;
use App\Modules\Coupons\Support\CouponException;
use App\Modules\ShopOffers\Support\PromotionSettings;
use App\Modules\ShopOrders\Support\Cart;
use App\Modules\Storefront\Support\BuyerArea;
use App\Support\Site\ShopBag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M21.01 A buyer types a code in the bag or at the checkout, or takes it out. One that does nothing is not kept. Added by hand (batch 18). */
class BagCouponController extends Controller
{
    public function add(Request $request): RedirectResponse
    {
        $code = CouponCount::clean($request->input('coupon_code'));
        [$least, $most] = (array) PromotionSettings::get('code');

        if (! preg_match('/^[A-Z0-9]{'.$least.','.$most.'}$/', $code)) {
            return $this->to($request)->withErrors(['coupon_code' => __('coupon.errors.'.($code === '' ? 'empty' : 'unknown'))]);
        }

        try {
            CouponCount::hold($code);
        } catch (CouponException $e) {
            return $this->to($request)->withErrors(['coupon_code' => $e->userMessage()]);
        }

        $said = ShopBag::make(Cart::items(), BuyerArea::district(), BuyerArea::upazila())['codes'][$code] ?? ['ok' => false, 'text' => __('coupon.errors.unknown')];

        if (! $said['ok']) {
            CouponCount::drop([$code]);

            return $this->to($request)->withErrors(['coupon_code' => $said['text']]);
        }

        return $this->to($request)->with('status', $code.': '.$said['text']);
    }

    public function remove(Request $request): RedirectResponse
    {
        CouponCount::drop([CouponCount::clean($request->input('remove_code'))]);

        return $this->to($request);
    }

    /** Back to where the code was typed, with what else was filled in there. */
    private function to(Request $request): RedirectResponse
    {
        return $request->boolean('at_checkout') ? redirect()->route('shop.checkout')->withInput($request->except(['coupon_code', 'remove_code', 'at_checkout', '_token'])) : redirect()->route('shop.cart');
    }
}
