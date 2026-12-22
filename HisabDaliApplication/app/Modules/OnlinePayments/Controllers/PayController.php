<?php

namespace App\Modules\OnlinePayments\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Purposes\Purposes;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\OnlinePayments\Support\OnlinePayments;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Modules\ShopOrders\Support\OrderAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * M18.03 The buyer's way to the payment company and back. back() and
 * notify() run without a session: some companies send the browser back with
 * a POST from their own site, which carries no cookie, and a new session
 * then would sign the buyer out. They say nothing about the order; the
 * order page does, to the one it belongs to. Added by hand (batch 15).
 */
class PayController extends Controller
{
    /** The button on the order page. */
    public function pay(string $number): RedirectResponse
    {
        return self::go(OrderAccess::find($number));
    }

    /** To the payment company, or to the order page with what is wrong. */
    public static function go(ShopOrder $order): RedirectResponse
    {
        try {
            return redirect()->away(OnlinePayments::begin($order)[1]);
        } catch (OnlinePaymentException $e) {
            return redirect()->route('shop.order', $order->number)->withErrors(['order' => $e->userMessage()]);
        }
    }

    /** The buyer's browser comes back. */
    public function back(Request $request, string $payment): RedirectResponse
    {
        $row = OnlinePayment::query()->with('shopOrder')->findOrFail($payment);

        try {
            OnlinePayments::settle($row, $request->only(['status', 'paymentID', 'val_id', 'left', 'payment_ref_id', 'order_id']), 'back');
        } catch (OnlinePaymentException $e) {
            // Nobody answered: the order page says that we are still asking, the job asks again.
            Log::info('online_payments.back without an answer', ['payment' => $row->number, 'reason' => $e->reason]);
        }

        return redirect()->to(Purposes::of($row)->backUrl($row), 303);
    }

    /** The company's own server tells us (card company). What it says is only a reason to ask. */
    public function notify(Request $request, string $gateway): Response
    {
        $number = $request->input('tran_id');
        $row = $gateway === 'card' && is_string($number) ? OnlinePayment::query()->where('gateway', $gateway)->where('number', $number)->first() : null;

        if ($row !== null) {
            try {
                OnlinePayments::settle($row, $request->only(['status', 'val_id']), 'notify');
            } catch (OnlinePaymentException) {
                return response('later', 503);
            }
        }

        return response('ok');
    }

    // ----------------------------------------------- the pretend gateway

    public function test(string $payment): View
    {
        return view('online_payments::site.test', ['payment' => $this->testing($payment)]);
    }

    public function testSay(Request $request, string $payment): RedirectResponse
    {
        $row = $this->testing($payment);
        $say = $request->validate(['say' => ['required', 'in:paid,failed,cancelled']])['say'];
        TestGateway::say($row, ['paid' => Outcome::PAID, 'failed' => Outcome::FAILED, 'cancelled' => Outcome::CANCELLED][$say]);

        return redirect()->route('shop.pay.back', $row->getKey());
    }

    private function testing(string $payment): OnlinePayment
    {
        abort_unless(Gateways::usable(Gateways::TEST) || in_array(Gateways::TEST, Gateways::forFees(), true), 404);

        return OnlinePayment::query()->where('gateway', Gateways::TEST)->with('shopOrder')->findOrFail($payment);
    }
}
