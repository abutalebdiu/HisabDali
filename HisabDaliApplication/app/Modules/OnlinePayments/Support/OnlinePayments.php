<?php

namespace App\Modules\OnlinePayments\Support;

use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\OnlinePaymentEvent;
use App\Modules\OnlinePayments\Purposes\Purposes;
use App\Modules\PlatformPay\Support\TxnUsed;
use App\Modules\SafeDeals\Support\SafeDealGate;
use App\Modules\SafeDeals\Support\SafeDeals;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Support\Audit\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * M18.03 A buyer pays an order online. begin() makes a payment for every
 * part of the order that still waits for its money and says where the buyer
 * goes; settle() asks the gateway's server how it stands and does what
 * follows, however often and by whomever it is called (the browser that
 * came back, the gateway's notice, the job): the order goes to the sellers
 * once. What the browser says is only a hint. Money that comes for an order
 * called off meanwhile, or twice, goes back to the buyer. Added by hand
 * (batch 15).
 */
final class OnlinePayments
{
    /**
     * @return array{0: OnlinePayment, 1: string} the payment and the gateway's page
     *
     * @throws OnlinePaymentException nothing_to_pay, gateway_off, gateway_down, gateway_refused
     */
    public static function begin(ShopOrder $order): array
    {
        if (! Gateways::usable((string) $order->payment_method)) {
            throw new OnlinePaymentException('gateway_off');
        }

        $payment = DB::transaction(function () use ($order) {
            ShopOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $parts = $order->parts()->where('state', SellerOrder::UNPAID)->where('pay_by', '>', now())->pluck('total_paisa', 'id')->map(fn ($p) => (int) $p);

            if ($parts->isEmpty()) {
                throw new OnlinePaymentException('nothing_to_pay');
            }

            $gateway = Gateways::row((string) $order->payment_method);
            $payment = new OnlinePayment;
            $payment->forceFill([
                'number' => self::nextNumber(), 'shop_order_id' => $order->getKey(), 'user_id' => $order->buyer_user_id, 'gateway' => $gateway->key, 'sandbox' => $gateway->sandbox,
                'amount_paisa' => $parts->sum(), 'parts' => $parts->all(),
            ])->save();

            return $payment;
        });
        $payment->setRelation('shopOrder', $order);

        return self::start($payment);
    }

    /**
     * HisabDali's own income (M32.05, batch 16): the caller has made sure that this may be paid now.
     *
     * @param  string  $purpose  Purposes::OWN
     * @return array{0: OnlinePayment, 1: string} the payment and the gateway's page
     *
     * @throws OnlinePaymentException gateway_off, limits_now, gateway_down, gateway_refused
     */
    public static function beginOwn(string $purpose, string $aboutId, int $paisa, string $gateway, ?string $businessId, ?string $userId): array
    {
        if (! in_array($purpose, Purposes::OWN, true) || $paisa < 1) {
            throw new InvalidArgumentException('Not a payment to HisabDali: '.$purpose);
        }

        if (! in_array($gateway, Gateways::forFees($paisa), true)) {
            throw new OnlinePaymentException('gateway_off');
        }

        return self::beginAbout($purpose, $aboutId, $paisa, $gateway, $businessId, $userId);
    }

    /**
     * Money of a buyer for a seller that is not an order (M81.09, batch 23): only by a gateway that may keep buyers' money for sellers.
     * The caller has made sure that this may be paid now, and that its purpose puts the money into Holds.
     *
     * @param  string  $purpose  Purposes::FOR_SELLER
     * @return array{0: OnlinePayment, 1: string} the payment and the gateway's page
     *
     * @throws OnlinePaymentException gateway_off, gateway_down, gateway_refused
     */
    public static function beginForSeller(string $purpose, string $aboutId, int $paisa, string $gateway, string $businessId, ?string $userId): array
    {
        if (! in_array($purpose, Purposes::FOR_SELLER, true) || $paisa < 1) {
            throw new InvalidArgumentException('Not a payment for a seller: '.$purpose);
        }

        if (! in_array($gateway, Gateways::forOrder($paisa), true)) {
            throw new OnlinePaymentException('gateway_off');
        }

        return self::beginAbout($purpose, $aboutId, $paisa, $gateway, $businessId, $userId);
    }

    /**
     * The money of a safe deal between two people (M80.18, batch 48): only by a gateway that itself keeps it and pays it out.
     * No business is in it, and SafeDeals keeps its own paper of the money. The caller has made sure that this may be paid now.
     *
     * @return array{0: OnlinePayment, 1: string} the payment and the gateway's page
     *
     * @throws OnlinePaymentException gateway_off, gateway_down, gateway_refused
     */
    public static function beginSafeDeal(string $dealId, int $paisa, string $gateway, string $userId): array
    {
        if ($paisa < 1 || ! in_array($gateway, SafeDealGate::ways($paisa), true)) {
            throw new OnlinePaymentException('gateway_off');
        }

        return self::beginAbout(SafeDeals::PURPOSE, $dealId, $paisa, $gateway, null, $userId);
    }

    /** @return array{0: OnlinePayment, 1: string} */
    private static function beginAbout(string $purpose, string $aboutId, int $paisa, string $gateway, ?string $businessId, ?string $userId): array
    {
        $payment = DB::transaction(function () use ($purpose, $aboutId, $paisa, $gateway, $businessId, $userId) {
            $row = Gateways::row($gateway);
            $payment = new OnlinePayment;
            $payment->forceFill([
                'number' => self::nextNumber(), 'purpose' => $purpose, 'about_id' => $aboutId, 'business_id' => $businessId, 'user_id' => $userId,
                'gateway' => $row->key, 'sandbox' => $row->sandbox, 'amount_paisa' => $paisa, 'parts' => [],
            ])->save();

            return $payment;
        });

        return self::start($payment);
    }

    /** @return array{0: OnlinePayment, 1: string} */
    private static function start(OnlinePayment $payment): array
    {
        try {
            $go = Gateways::driver($payment->gateway)->start($payment, route('shop.pay.back', $payment->getKey()), route('shop.pay.notify', $payment->gateway));
        } catch (OnlinePaymentException $e) {
            $payment->forceFill(['state' => OnlinePayment::FAILED, 'problem' => $e->reason, 'closed_at' => now()])->save();
            self::note($payment, 'start', null, array_filter(['problem' => $e->reason, 'why' => $e->values['why'] ?? null]));

            throw $e;
        }

        $payment->forceFill(['state' => OnlinePayment::WAITING, 'gateway_ref' => $go['ref'], 'pay_url' => $go['url']])->save();
        self::note($payment, 'start', null, array_filter(['ref' => $go['ref']]));

        return [$payment, $go['url']];
    }

    /**
     * How does it stand, and what follows from it.
     *
     * @param  array<string, mixed>  $back  what the browser or the gateway's notice brought
     * @param  string  $source  back, notify or check
     *
     * @throws OnlinePaymentException gateway_down: nothing is known, asked again later
     */
    public static function settle(OnlinePayment $payment, array $back = [], string $source = 'check'): OnlinePayment
    {
        if (in_array($payment->state, OnlinePayment::SETTLED, true) || $payment->gateway_ref === null && $payment->state === OnlinePayment::FAILED) {
            return $payment;
        }

        $back = array_filter(array_map(fn ($v) => is_scalar($v) ? mb_substr((string) $v, 0, 200) : null, $back), fn ($v) => $v !== null);
        // Never inside a transaction: the gateway may take its time.
        $said = Gateways::driver($payment->gateway)->check($payment, $back);

        try {
            return self::follow($payment, $said, $source);
        } catch (UniqueConstraintViolationException|TxnUsed) {
            // The transaction ID is another payment's, or was used by hand (M32.05).
            return self::follow($payment, new Outcome(Outcome::RISKY, null, $said->paisa, ['problem' => 'txn_used', 'txn' => $said->txnId] + $said->said), $source);
        }
    }

    /** An admin looked at one in review: it is accepted, or what came goes back to the buyer. @throws OnlinePaymentException decided */
    public static function decide(OnlinePayment $payment, bool $paid, string $note, ?string $adminId): OnlinePayment
    {
        return DB::transaction(function () use ($payment, $paid, $note, $adminId) {
            Purposes::of($payment)->lock($payment);
            $row = OnlinePayment::query()->lockForUpdate()->findOrFail($payment->getKey());

            if ($row->state !== OnlinePayment::REVIEW) {
                throw new OnlinePaymentException('decided');
            }

            if ($paid && (int) $row->received_paisa !== $row->amount_paisa) {
                throw new OnlinePaymentException('other_amount');
            }

            $row->forceFill(['decided_by' => $adminId, 'decision_note' => $note]);
            self::note($row, 'decided', $paid ? 'paid' : 'failed', []);
            Audit::record('platform.online_payment.decided', $row, summary: __('online_payment.audit.'.($paid ? 'accepted' : 'refused'), ['number' => $row->number], 'bn'),
                meta: ['reason' => $note, 'amount_paisa' => $row->amount_paisa, 'received_paisa' => $row->received_paisa], business: false);

            if ($paid) {
                $row->txn_id ??= $row->number;
                self::paid($row);
            } else {
                $row->forceFill(['state' => OnlinePayment::FAILED, 'closed_at' => now()])->save();
                // What the company says it took must not stay there.
                Refunds::owe($row, null, (int) $row->received_paisa, 'refused');
            }

            return $row;
        });
    }

    /**
     * The job, every five minutes: payments nobody came back from are asked
     * about, then orders whose time to pay is over are called off.
     *
     * @return array{asked: int, paid: int, called_off: int}
     */
    public static function run(): array
    {
        $done = ['asked' => 0, 'paid' => 0, 'called_off' => 0];
        $old = now()->subHours((int) OnlinePaymentSettings::get('check_hours'));
        // Those the browser called failed or cancelled are asked about once more half an hour later: that word came from outside (M26.09).
        $ids = OnlinePayment::query()->where(fn ($q) => $q->whereIn('state', [OnlinePayment::WAITING, OnlinePayment::STARTED])
            ->orWhere(fn ($w) => $w->whereIn('state', [OnlinePayment::FAILED, OnlinePayment::CANCELLED])->whereNull('decided_by')->whereNotNull('gateway_ref')->where('closed_at', '<=', now()->subMinutes(30))->whereRaw("checked_at < closed_at + interval '20 minutes'")))
            ->where('created_at', '<=', now()->subMinutes((int) OnlinePaymentSettings::get('check_after')))
            ->orderByRaw('checked_at NULLS FIRST')->limit((int) OnlinePaymentSettings::get('batch'))->pluck('id');

        foreach ($ids as $id) {
            $payment = OnlinePayment::query()->findOrFail($id);
            $done['asked']++;
            $done['paid'] += self::ask($payment)?->isPaid() ? 1 : 0;

            // A day without a word: nobody paid. A notice that comes later is still believed.
            if ($payment->created_at < $old) {
                OnlinePayment::query()->whereKey($id)->whereIn('state', [OnlinePayment::WAITING, OnlinePayment::STARTED])->update(['state' => OnlinePayment::EXPIRED, 'closed_at' => now(), 'updated_at' => now()]);
            }
        }

        $late = SellerOrder::query()->withoutGlobalScope('business')->with('business')->where('state', SellerOrder::UNPAID)->where('pay_by', '<=', now())
            ->orderBy('pay_by')->limit((int) OnlinePaymentSettings::get('batch'))->get();

        foreach ($late->groupBy('shop_order_id') as $shopOrderId => $parts) {
            try {
                // Somebody may be paying this very minute: ask first. While the gateway does not answer, the order waits a little longer.
                $open = OnlinePayment::query()->where('shop_order_id', $shopOrderId)->where('state', OnlinePayment::WAITING)->get();

                if ($open->contains(fn (OnlinePayment $p) => self::ask($p) === null) && $parts->min('pay_by')->diffInMinutes(now()) < 60) {
                    continue;
                }

                foreach ($parts as $part) {
                    if ($part->fresh()?->state === SellerOrder::UNPAID && $part->business !== null) {
                        SellerOrders::cancel($part->business, $part, (string) __('seller_order.system.not_paid', [], 'bn'), null, 'system');
                        $done['called_off']++;
                    }
                }
            } catch (Throwable $e) {
                Log::warning('online_payments.call_off failed', ['shop_order' => (string) $shopOrderId, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    // -------------------------------------------------------------- inside

    /** settle() that never throws; null when the gateway did not answer. */
    private static function ask(OnlinePayment $payment): ?OnlinePayment
    {
        try {
            return self::settle($payment);
        } catch (Throwable $e) {
            $payment->forceFill(['checked_at' => now()])->save();
            Log::warning('online_payments.check failed', ['payment' => $payment->number, 'error' => $e->getMessage()]);

            return null;
        }
    }

    private static function follow(OnlinePayment $payment, Outcome $said, string $source): OnlinePayment
    {
        return DB::transaction(function () use ($payment, $said, $source) {
            // What is paid for first, so that two payments of the same wait for each other.
            Purposes::of($payment)->lock($payment);
            $row = OnlinePayment::query()->lockForUpdate()->findOrFail($payment->getKey());

            if (in_array($row->state, OnlinePayment::SETTLED, true)) {
                return $row;
            }

            $row->checked_at = now();

            if ($source !== 'check' || $said->state !== Outcome::WAITING) {
                self::note($row, $source, $said->state, $said->said);
            }

            if ($said->hasMoney()) {
                $row->forceFill(['txn_id' => $said->txnId, 'received_paisa' => $said->paisa]);

                if ($said->state === Outcome::PAID && $said->paisa === $row->amount_paisa && filled($said->txnId)) {
                    self::paid($row);
                } else {
                    // Another sum than asked, or a warning: nothing goes to the seller before an admin looked.
                    $row->forceFill(['state' => OnlinePayment::REVIEW, 'problem' => $said->said['problem'] ?? ($said->paisa === $row->amount_paisa ? 'risk' : 'amount')])->save();
                    DB::afterCommit(fn () => PaymentNotices::review($row));
                }

                return $row;
            }

            $to = match ($said->state) {
                Outcome::FAILED => OnlinePayment::FAILED,
                Outcome::CANCELLED => OnlinePayment::CANCELLED,
                default => $row->state,
            };
            $row->forceFill(['state' => $to] + ($to === $row->getOriginal('state') ? [] : ['closed_at' => now()]))->save();

            return $row;
        });
    }

    /** The money is at the provider: what waited for it goes on, what has no use any more goes back (Purposes). */
    private static function paid(OnlinePayment $payment): void
    {
        $payment->forceFill(['state' => OnlinePayment::PAID, 'paid_at' => now(), 'closed_at' => now()])->save();
        $lost = Purposes::of($payment)->received($payment);

        Audit::record('commerce.shop.payment.received', $payment, summary: __('online_payment.audit.paid', ['number' => $payment->number], 'bn'),
            meta: array_filter(['gateway' => $payment->gateway, 'txn_id' => $payment->txn_id, 'amount_paisa' => $payment->amount_paisa, 'back_paisa' => $lost]), business: false);
    }

    /** @param array<string, mixed> $data */
    private static function note(OnlinePayment $payment, string $source, ?string $outcome, array $data): void
    {
        (new OnlinePaymentEvent)->forceFill(['online_payment_id' => $payment->getKey(), 'source' => $source, 'outcome' => $outcome, 'data' => $data, 'created_at' => now()])->save();
    }

    /** HP-261222-0001; letters, digits and dashes only, under 30 characters, as the gateways want it. */
    private static function nextNumber(): string
    {
        $stem = OnlinePaymentSettings::get('number_prefix').'-'.Carbon::now('Asia/Dhaka')->format('ymd').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('online_payments.number'))");
        $last = DB::table('online_payments')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) OnlinePaymentSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
