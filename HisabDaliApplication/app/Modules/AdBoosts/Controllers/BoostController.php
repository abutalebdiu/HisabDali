<?php

namespace App\Modules\AdBoosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AdBoosts\Models\AdOrder;
use App\Modules\AdBoosts\Requests\AdPayRequest;
use App\Modules\AdBoosts\Requests\BoostRequest;
use App\Modules\AdBoosts\Support\AdBoostException;
use App\Modules\AdBoosts\Support\AdBoosts;
use App\Modules\AdBoosts\Support\AdOrders;
use App\Modules\Billing\Support\InvoicePayments;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\PlatformPay\Support\OwnPayments;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * M80.10, M80.11 The poster's side of paid ads: what can be bought for one of
 * their own ads (/account/ads/{ad}/boost), the order with the ways to pay, and
 * the receipt (/account/ad_orders). An ad and an order are found only among
 * the signed-in person's own. No business is needed. Added by hand (batch 20).
 */
class BoostController extends Controller
{
    public function show(Request $request, string $ad): Response
    {
        $row = Ads::mine($this->person($request), $ad);

        return $this->own(view('ad_boosts::site.boost', [
            'ad' => $row, 'photo' => $row->photos()->first(), 'offers' => AdBoosts::offers($row), 'marks' => AdBoosts::marks($row),
            'orders' => AdOrder::query()->where('ad_id', $row->getKey())->with('payments')->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get(),
        ]));
    }

    public function store(BoostRequest $request, string $ad): RedirectResponse
    {
        $row = Ads::mine($this->person($request), $ad);
        $data = $request->validated();

        try {
            $order = AdOrders::place($this->person($request), $row, $data['feature'], (int) $data['days'], (int) $data['seen']);
        } catch (AdBoostException $e) {
            return redirect()->route('account.ads.boost', $row)->withErrors(['boost' => $e->userMessage()]);
        }

        return redirect()->route('account.ad_orders.show', $order);
    }

    public function index(Request $request): Response
    {
        return $this->own(view('ad_boosts::site.orders', [
            'orders' => AdOrder::query()->where('user_id', $this->person($request)->getKey())->with('payments')->orderByDesc('created_at')->orderByDesc('id')->paginate(20),
        ]));
    }

    public function order(Request $request, string $order): Response
    {
        $row = AdOrders::mine($this->person($request), $order);

        return $this->own(view('ad_boosts::site.order', [
            'order' => $row, 'tries' => OwnPayments::of('ad', (string) $row->getKey()), 'methods' => SmsPurchaseSettings::methods(), 'payTo' => InvoicePayments::payTo(), 'support' => SmsPurchaseSettings::get('support_mobile'),
        ]));
    }

    /** The money was sent by hand: an admin compares the transaction ID. */
    public function pay(AdPayRequest $request, string $order): RedirectResponse
    {
        return $this->act($request, $order, 'sent', fn (AdOrder $row) => AdOrders::pay($row, $request->safe()->only(['method', 'sender_account', 'txn_id', 'paid_on']), (string) $this->person($request)->getKey()));
    }

    /** To the payment company with the sum of the order, never with one that came from the form. */
    public function online(Request $request, string $order): RedirectResponse
    {
        $row = AdOrders::mine($this->person($request), $order);
        $gateway = $request->validate(['gateway' => ['required', 'string', 'in:bkash,nagad,card,test']], [], ['gateway' => __('platform_pay.way')])['gateway'];
        $page = route('account.ad_orders.show', $row);

        try {
            $url = OwnPayments::begin('ad', $row, fn (AdOrder $o) => $o->load('payments')->canPay(), $gateway, null, (string) $this->person($request)->getKey());
        } catch (OnlinePaymentException $e) {
            $own = 'platform_pay.errors.'.$e->reason;

            return redirect()->to($page)->withErrors(['online' => trans()->has($own) ? __($own) : $e->userMessage()]);
        }

        return $url === null ? redirect()->to($page)->with('status', __('platform_pay.already')) : redirect()->away($url);
    }

    public function cancel(Request $request, string $order): RedirectResponse
    {
        return $this->act($request, $order, 'cancelled', AdOrders::cancel(...));
    }

    public function receipt(Request $request, string $order): Response
    {
        $row = AdOrders::mine($this->person($request), $order);
        abort_unless($row->isPaid(), 404);

        return $this->own(view('ad_boosts::site.receipt', ['order' => $row, 'payment' => $row->approved(), 'person' => $this->person($request), 'support' => SmsPurchaseSettings::get('support_mobile')]));
    }

    // -------------------------------------------------------------- inside

    private function act(Request $request, string $id, string $done, Closure $step): RedirectResponse
    {
        $row = AdOrders::mine($this->person($request), $id);
        $to = redirect()->route('account.ad_orders.show', $row);

        try {
            $step($row);
        } catch (AdBoostException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('status', __('ad_boosts.done.'.$done));
    }

    private function person(Request $request): User
    {
        /** @var User $user the "auth" middleware saw to it */
        $user = $request->user();

        return $user;
    }

    /** Not left behind in the browser for the next one at the same phone. */
    private function own(View $view): Response
    {
        return response($view)->header('Cache-Control', 'no-store, private');
    }
}
