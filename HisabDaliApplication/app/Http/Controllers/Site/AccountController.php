<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Modules\Wishlists\Support\Wishlist;
use App\Support\Site\SampleAds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "আমার অ্যাকাউন্ট" on the website (PG-P20, PG-P21): one place after log-in
 * for a person who buys, owns a business or both. Shows their businesses
 * (open the panel), staff invites waiting for them, their orders (M17.03)
 * and saved addresses (M03.10). Signed out, it sends the person to log in first.
 */
class AccountController extends Controller
{
    private function signedIn(Request $request): bool
    {
        return auth()->check();
    }

    public function home(Request $request): View|RedirectResponse
    {
        if (! $this->signedIn($request)) {
            return $this->toLogin($request);
        }

        return view('site.account.home', [
            'person' => $this->person($request),
            'businesses' => $this->businesses($request),
            'invites' => $this->invites($request)->get(),
            'orders' => ShopOrder::ofBuyer($request->user())->limit(3)->get(),
            'addresses' => Addresses::of($request->user()),
            'saved' => Wishlist::count(),
        ]);
    }

    public function orders(Request $request): View|RedirectResponse
    {
        if (! $this->signedIn($request)) {
            return $this->toLogin($request);
        }

        $status = in_array($request->query('status'), ShopOrder::STATUSES, true) ? (string) $request->query('status') : null;
        $mine = fn (?string $which) => ShopOrder::ofBuyer($request->user())->when($which !== null, fn ($q) => $q->withStatus($which));

        return view('site.account.orders', [
            'status' => $status,
            'counts' => ['all' => $mine(null)->count()] + collect(ShopOrder::STATUSES)->mapWithKeys(fn (string $s) => [$s => $mine($s)->count()])->all(),
            'orders' => $mine($status)->paginate((int) config('hisabdali.shop_orders.per_page'))->withQueryString(),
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

    /** The signed-in person, for the account page header. */
    private function person(Request $request): array
    {
        $user = $request->user();

        return ['name' => $user->name, 'mobile' => $user->localMobile(), 'district' => $user->district, 'upazila' => $user->upazila];
    }

    /** Businesses the person owns or works in, each with a link to its panel. */
    private function businesses(Request $request): array
    {
        return $request->user()->activeMemberships()->with(['business', 'role'])->get()
            ->map(fn ($m) => [
                'id' => $m->business_id,
                'name' => ['bn' => $m->business->name, 'en' => $m->business->name],
                'type' => $m->business->type,
                'role' => $m->isOwner() ? 'owner' : 'staff',
                'plan' => ['bn' => $m->business->trialDaysLeft() !== null ? 'ফ্রি ট্রায়াল' : 'চালু', 'en' => $m->business->trialDaysLeft() !== null ? 'Free trial' : 'Active'],
                'trial_days' => $m->business->trialDaysLeft(),
            ])
            ->all();
    }

    /** Accept a staff invite (M02.02): only for the number it was sent to, once that number is verified (FR-M02.02-01). */
    public function acceptInvite(Request $request, string $invite): RedirectResponse
    {
        $membership = $this->invites($request)->findOrFail($invite);

        if ($request->user()->mobile_verified_at === null) {
            return back()->with('status', __('account.invites.verify_first'));
        }

        $membership->forceFill([
            'status' => Membership::ACTIVE,
            'user_id' => $request->user()->getKey(),
            'joined_at' => now(),
            'invite_expires_at' => null,
        ])->save();

        return redirect()->route('panel.home', ['business' => $membership->business_id])
            ->with('success', __('account.invites.joined', ['name' => $membership->business->name]));
    }

    /** Say no to a staff invite: the row goes, the owner can invite again later. */
    public function declineInvite(Request $request, string $invite): RedirectResponse
    {
        $this->invites($request)->findOrFail($invite)->delete();

        return back()->with('status', __('account.invites.declined'));
    }

    /** Invites to this person's number that are still open, from any business. */
    private function invites(Request $request)
    {
        return Membership::withoutGlobalScope('business')
            ->with(['business', 'role'])
            ->where('mobile', $request->user()->mobile)
            ->where('status', Membership::INVITED)
            ->where('invite_expires_at', '>', now());
    }
}
