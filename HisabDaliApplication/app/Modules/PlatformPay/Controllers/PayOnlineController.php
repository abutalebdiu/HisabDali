<?php

namespace App\Modules\PlatformPay\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AiCredits\Models\AiCreditOrder;
use App\Modules\AiCredits\Models\AiCreditPayment;
use App\Modules\Billing\Models\InvoicePayment;
use App\Modules\Billing\Models\PlatformInvoice;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\PlatformPay\Support\OwnPayments;
use App\Modules\SmsPurchases\Models\PaymentClaim;
use App\Modules\SmsPurchases\Models\SmsOrder;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * M32.05 The "pay now" button on a fee invoice, an SMS order and an AI
 * credit order: to the payment company with the sum of the bill, never with
 * one that came from the form. Added by hand (batch 16).
 */
class PayOnlineController extends Controller
{
    public function invoice(Request $request, PlatformInvoice $platformInvoice): RedirectResponse
    {
        abort_unless($platformInvoice->belongsToOwner($request->user()?->getKey()), 404);

        return $this->go($request, 'invoice', $platformInvoice, route('panel.subscription.invoices.show', $platformInvoice),
            fn (PlatformInvoice $i) => $i->isOpen() && InvoicePayment::query()->where('invoice_id', $i->getKey())->where('status', InvoicePayment::PENDING)->doesntExist());
    }

    public function sms(Request $request, SmsOrder $smsOrder): RedirectResponse
    {
        return $this->go($request, 'sms', $smsOrder, route('panel.sms_purchases.show', $smsOrder),
            fn (SmsOrder $o) => $o->isAwaiting() && PaymentClaim::query()->where('order_id', $o->getKey())->where('status', PaymentClaim::PENDING)->doesntExist());
    }

    public function credit(Request $request, AiCreditOrder $aiCreditOrder): RedirectResponse
    {
        return $this->go($request, 'ai_credit', $aiCreditOrder, route('panel.ai_credits.show', $aiCreditOrder),
            fn (AiCreditOrder $o) => $o->isAwaiting() && AiCreditPayment::query()->where('order_id', $o->getKey())->where('status', AiCreditPayment::PENDING)->doesntExist());
    }

    /** @param Closure(Model): bool $payable */
    private function go(Request $request, string $purpose, Model $bill, string $page, Closure $payable): RedirectResponse
    {
        $gateway = $request->validate(['gateway' => ['required', 'string', 'in:bkash,nagad,card,test']], [], ['gateway' => __('platform_pay.way')])['gateway'];

        try {
            $url = OwnPayments::begin($purpose, $bill, $payable, $gateway, (string) CurrentBusiness::id(), (string) $request->user()?->getKey());
        } catch (OnlinePaymentException $e) {
            $own = 'platform_pay.errors.'.$e->reason;

            return redirect()->to($page)->withErrors(['online' => trans()->has($own) ? __($own) : $e->userMessage()]);
        }

        return $url === null ? redirect()->to($page)->with('success', __('platform_pay.already')) : redirect()->away($url);
    }
}
