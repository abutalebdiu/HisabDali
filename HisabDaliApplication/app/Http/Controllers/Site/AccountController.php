<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Site\SampleAccount;
use App\Support\Site\SampleAds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "আমার অ্যাকাউন্ট" on the website (PG-P20, PG-P21): one place after log-in
 * for a person who buys, owns a business or both. Shows their businesses
 * (open the panel), their orders and saved addresses. Sample data in MS1a;
 * without the sample sign-in flag it sends the person to log in first.
 */
class AccountController extends Controller
{
    private function signedIn(Request $request): bool
    {
        return (bool) $request->session()->get(AuthPageController::SIGNED_IN);
    }

    public function home(Request $request): View|RedirectResponse
    {
        if (! $this->signedIn($request)) {
            return $this->toLogin($request);
        }

        return view('site.account.home', [
            'person' => SampleAccount::person($request->session()->get(AuthPageController::SIGNUP, [])),
            'businesses' => SampleAccount::businesses($request->session()->get(AuthPageController::SETUP)),
            'orders' => array_slice(SampleAccount::orders($request->session()->get('shop.last_order')), 0, 3),
            'addresses' => SampleAccount::addresses(),
            'saved' => count($request->session()->get(ShopController::WISHLIST, [])),
        ]);
    }

    public function orders(Request $request): View|RedirectResponse
    {
        if (! $this->signedIn($request)) {
            return $this->toLogin($request);
        }

        $status = in_array($request->query('status'), SampleAccount::ORDER_STATUSES, true) ? $request->query('status') : null;
        $orders = SampleAccount::orders($request->session()->get('shop.last_order'));

        return view('site.account.orders', [
            'status' => $status,
            'all' => $orders,
            'orders' => $status ? array_values(array_filter($orders, fn (array $o) => $o['status'] === $status)) : $orders,
        ]);
    }

    /** My ads (PG-P28, M80.09): live, under review, sold and expired, with views and chats. */
    public function ads(Request $request): View|RedirectResponse
    {
        if (! $this->signedIn($request)) {
            return $this->toLogin($request);
        }

        return view('site.account.ads', ['ads' => SampleAds::mine(), 'posted' => $request->session()->get('ad_title')]);
    }

    private function toLogin(Request $request): RedirectResponse
    {
        $request->session()->put('url.intended', $request->fullUrl());

        return redirect()->route('login')->with('status', __('account.notice.login_first'));
    }
}
