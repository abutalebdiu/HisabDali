<?php

namespace App\Modules\SmsPurchases\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\SmsPacks\Models\SmsPack;
use App\Modules\SmsPurchases\Models\SmsOrder;
use App\Modules\SmsPurchases\Requests\PaymentClaimRequest;
use App\Modules\SmsPurchases\Requests\SmsOrderRequest;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M32.08 Buy an SMS pack, business panel (SRS R1 Part 7 §7.12). Generated
 * by "php artisan hisab:crud sms_purchases" (SmsOrderController), then
 * hand-edited:
 *
 *  - index:   the SMS balance, the admin's active packs (smallest first,
 *             price and price per SMS), the order form, and the order history;
 *  - store:   makes the order (SmsOrders::place: price × quantity on the server);
 *  - show:    one order: how to pay, the payment form (M32.04 claim) while
 *             it waits, earlier claims with the reason of a rejection;
 *  - claim:   saves the payment details; the admin checks them;
 *  - cancel:  the owner cancels an order with no claim waiting;
 *  - receipt: printable money receipt of a paid order (BR-M32.08-02; PDF
 *             later, the VAT invoice is M32.03 in R2).
 * Orders older than 7 days with no claim are cancelled before the list
 * shows (BR-M32.08-01; the daily job does the same).
 */
class SmsPurchaseController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        SmsOrders::cancelStale($business->getKey());

        $search = (string) $request->query('q', '');
        $orders = SmsOrder::query()
            ->with('claims')
            ->search($search)
            ->orderByDesc('created_at')
            ->paginate(config('hisabdali.lists.per_page'))
            ->withQueryString();

        return view('sms_purchases::sms_purchases.index', [
            'packs' => SmsPack::query()->active()->orderBy('sms_count')->get(),
            'orders' => $orders,
            'search' => $search,
            'balance' => class_exists(SmsWallet::class) ? SmsWallet::balance($business) : null,
            'quantityMax' => (int) SmsPurchaseSettings::get('quantity_max'),
        ]);
    }

    public function store(SmsOrderRequest $request): RedirectResponse
    {
        try {
            $order = SmsOrders::place(CurrentBusiness::get(), $request->pack(), (int) $request->validated()['quantity'], $request->user()?->getKey());
        } catch (\DomainException) {
            return back()->withInput()->withErrors(['pack_id' => __('sms_purchases.msg.pack_not_active')]);
        }

        return redirect()
            ->route('panel.sms_purchases.show', $order)
            ->with('success', __('sms_purchases.msg.ordered', ['number' => $order->number]));
    }

    public function show(SmsOrder $smsOrder): View
    {
        SmsOrders::cancelStale(CurrentBusiness::id());
        $smsOrder->refresh()->load('claims');

        return view('sms_purchases::sms_purchases.show', [
            'order' => $smsOrder,
            'payTo' => (array) SmsPurchaseSettings::get('pay_to'),
            'support' => SmsPurchaseSettings::get('support_mobile'),
            'methods' => SmsPurchaseSettings::methods(),
        ]);
    }

    public function claim(PaymentClaimRequest $request, SmsOrder $smsOrder): RedirectResponse
    {
        try {
            $claim = SmsOrders::claim($smsOrder, $request->claimData(), $request->file('screenshot'), $request->user()?->getKey());
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['txn_id' => __('sms_payments.msg.txn_used')]);
        }

        if ($claim === null) {
            return redirect()->route('panel.sms_purchases.show', $smsOrder)->with('error', __('sms_purchases.msg.no_claim_now'));
        }

        return redirect()
            ->route('panel.sms_purchases.show', $smsOrder)
            ->with('success', __('sms_purchases.msg.claimed'));
    }

    public function cancel(Request $request, SmsOrder $smsOrder): RedirectResponse
    {
        $done = SmsOrders::cancel($smsOrder, $request->user()?->getKey());

        return redirect()
            ->route('panel.sms_purchases.show', $smsOrder)
            ->with($done ? 'success' : 'error', $done ? __('sms_purchases.msg.cancelled', ['number' => $smsOrder->number]) : __('sms_purchases.msg.cannot_cancel'));
    }

    public function receipt(SmsOrder $smsOrder): View
    {
        abort_unless($smsOrder->isPaid(), 404);

        $smsOrder->load('claims');

        return view('sms_purchases::sms_purchases.receipt', [
            'order' => $smsOrder,
            'business' => CurrentBusiness::get(),
            'claim' => $smsOrder->claims->firstWhere('status', 'approved'),
            'support' => SmsPurchaseSettings::get('support_mobile'),
        ]);
    }
}
