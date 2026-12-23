<?php

namespace App\Modules\ServiceBills\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\OnlinePayments\Support\OnlinePayments;
use App\Modules\PlatformPay\Support\OwnPayments;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M81.09 A buyer pays what is left of a service bill online: whether it can
 * be, by which ways, and the way to the payment company. The switch
 * (services.online_on) is the admin's; a way needs a gateway that may take
 * buyers' money for sellers, as the shop asks. The sum is always all that is
 * left, never one from the form. A bill is paid online once: what is left
 * after that (the provider took back cash written by mistake) is paid by
 * hand. What follows when the money is there is ServiceBillPurpose; the money
 * waits in Holds and goes to the provider with a payout. Added by hand
 * (batch 23).
 */
final class BillOnline
{
    public const PURPOSE = 'service_bill';

    /** So long after pressing the button somebody may still be at the payment company's page. */
    private const PAYING_MINUTES = 20;

    public static function can(ServiceBill $bill): bool
    {
        return self::ways($bill) !== [];
    }

    /** The ways for what is left of this bill now, in the shop's order. @return list<string> */
    public static function ways(ServiceBill $bill): array
    {
        return self::isPayable($bill) ? Gateways::forOrder($bill->left()) : [];
    }

    /** The pages of online money in the menu of a provider without a shop: while bills can be paid online, or once one was. */
    public static function inPanel(Business $business): bool
    {
        return (bool) ServiceSettings::get('online_on') || PaymentHold::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNotNull('service_bill_id')->exists();
    }

    /** Every try for this bill, the newest first. @return Collection<int, OnlinePayment> */
    public static function of(ServiceBill $bill): Collection
    {
        return OwnPayments::of(self::PURPOSE, (string) $bill->getKey());
    }

    /** Somebody may be paying right now, or an admin has to look at money that came: a provider who takes cash meanwhile makes the buyer pay twice. */
    public static function running(ServiceBill $bill): bool
    {
        return OnlinePayment::query()->where('purpose', self::PURPOSE)->where('about_id', $bill->getKey())->where(fn ($q) => $q->where('state', OnlinePayment::REVIEW)
            ->orWhere(fn ($w) => $w->whereIn('state', [OnlinePayment::STARTED, OnlinePayment::WAITING])->where('created_at', '>', now()->subMinutes(self::PAYING_MINUTES))))->exists();
    }

    /**
     * To the payment company. A try that is still open is asked about first,
     * so that nobody pays a second time what has just arrived; one begun a
     * moment ago for the same sum and way goes on (a button pressed twice).
     *
     * @param  ServiceBill  $bill  the caller has made sure that it is this person's
     * @return string|null the company's page; null when it turned out to be paid
     *
     * @throws OnlinePaymentException in_review, bill_closed, gateway_off, gateway_down, gateway_refused
     */
    public static function begin(ServiceBill $bill, string $gateway, User $user): ?string
    {
        foreach (self::of($bill)->where('state', OnlinePayment::WAITING) as $open) {
            try {
                OnlinePayments::settle($open);
            } catch (Throwable $e) {
                // No answer: the job asks again. Money that comes twice goes back.
                Log::info('service_bills.ask without an answer', ['payment' => $open->number, 'error' => $e::class]);
            }
        }

        $bill = ServiceBill::query()->findOrFail($bill->getKey());

        if (OwnPayments::inReview(self::PURPOSE, (string) $bill->getKey())) {
            throw new OnlinePaymentException('in_review');
        }

        if (! self::isPayable($bill)) {
            if (Holds::ofBill($bill) !== null && ! $bill->isOpen()) {
                return null;
            }

            throw new OnlinePaymentException('bill_closed');
        }

        if (! in_array($gateway, self::ways($bill), true)) {
            throw new OnlinePaymentException('gateway_off');
        }

        $same = self::of($bill)->first(fn (OnlinePayment $p) => $p->state === OnlinePayment::WAITING && $p->gateway === $gateway && $p->amount_paisa === $bill->left()
            && filled($p->pay_url) && $p->created_at->gt(now()->subMinutes(2)));

        return $same?->pay_url ?? OnlinePayments::beginForSeller(self::PURPOSE, (string) $bill->getKey(), $bill->left(), $gateway, (string) $bill->business_id, (string) $user->getKey())[1];
    }

    private static function isPayable(ServiceBill $bill): bool
    {
        return (bool) ServiceSettings::get('online_on') && $bill->isOpen() && $bill->left() > 0 && $bill->business_id !== null && $bill->user_id !== null
            && Holds::ofBill($bill) === null && ! OwnPayments::inReview(self::PURPOSE, (string) $bill->getKey());
    }
}
