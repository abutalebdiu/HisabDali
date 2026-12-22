<?php

namespace App\Modules\OnlinePayments\Support;

use App\Modules\OnlinePayments\Gateways\PaidBack;
use App\Modules\OnlinePayments\Gateways\PaysBack;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Purposes\Purposes;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Settings\ShopRules;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M18.04, M18.06 Money that must go back to somebody who paid online. It is
 * written down as due at once:
 *
 *     due ─(an admin had the company send it, and writes the reference)─▶ done
 *      └─(the company's server is asked)─▶ sent ─(it says so)─▶ done
 *                                           ├─(it says no)─▶ due, with the reason
 *                                           └─(no answer)─▶ stays sent: asked about, never sent a second time by itself
 *
 * "sent" is saved before the company is asked, so that a stop in the middle
 * can never pay twice. Asking is off until the admin switches it on for the
 * gateway (refunds_by_api), and by itself only with refunds_auto. Added by
 * hand (batch 15, 16).
 */
final class Refunds
{
    /**
     * Inside the step that made it necessary.
     *
     * @param  string  $reason  called_off, came_back, less, returned, dispute (HisabDali decided it), late (paid when there was nothing to pay any more),
     *                          double, refused (an admin did not accept it)
     */
    public static function owe(OnlinePayment $payment, ?SellerOrder $order, int $paisa, string $reason): ?PaymentRefund
    {
        if ($paisa < 1) {
            return null;
        }

        $refund = new PaymentRefund;
        $refund->forceFill([
            'online_payment_id' => $payment->getKey(), 'seller_order_id' => $order?->getKey(), 'amount_paisa' => $paisa, 'reason' => $reason,
            'due_by' => now()->addHours((int) ShopRules::get('refund_hours')),
        ])->save();

        DB::afterCommit(fn () => self::tell($refund, 'refund_due'));

        return $refund;
    }

    /** Can the company's server be asked for refunds of this payment? */
    public static function byGateway(OnlinePayment $payment): bool
    {
        return Gateways::row($payment->gateway)->refunds_by_api && is_a(Gateways::DRIVERS[$payment->gateway] ?? '', PaysBack::class, true)
            && $payment->isPaid() && filled($payment->txn_id) && $payment->gateway_ref !== null;
    }

    /**
     * M18.06 Have the company send it. Never inside a transaction.
     *
     * @throws OnlinePaymentException refund_state, refund_by_hand, refund_too_much
     */
    public static function send(PaymentRefund $refund, ?string $adminId): PaymentRefund
    {
        $payment = $refund->payment;

        $row = DB::transaction(function () use ($refund, $payment, $adminId) {
            // One refund of a payment at a time.
            OnlinePayment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            $row = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->getKey());

            if ($row->state !== PaymentRefund::DUE) {
                throw new OnlinePaymentException('refund_state');
            }

            if (! self::byGateway($payment)) {
                throw new OnlinePaymentException('refund_by_hand');
            }

            $gone = (int) PaymentRefund::query()->where('online_payment_id', $payment->getKey())->whereIn('state', [PaymentRefund::SENT, PaymentRefund::DONE])->sum('amount_paisa');

            if ($gone + $row->amount_paisa > (int) $payment->received_paisa) {
                throw new OnlinePaymentException('refund_too_much');
            }

            $row->forceFill(['state' => PaymentRefund::SENT, 'via' => 'gateway', 'tries' => $row->tries + 1, 'asked_at' => now(), 'checked_at' => now(), 'gateway_ref' => null, 'problem' => null])->save();
            Audit::record('platform.online_payment.refund_asked', $row, summary: __('online_payment.audit.refund_asked', ['number' => $row->auditLabel()], 'bn'),
                meta: ['amount_paisa' => $row->amount_paisa, 'try' => $row->tries, 'admin' => $adminId], business: false);

            return $row;
        });

        return self::hear($row, fn (PaysBack $company) => $company->payBack($payment, $row), $adminId);
    }

    /** How one that was asked for stands. @throws OnlinePaymentException refund_state */
    public static function check(PaymentRefund $refund, ?string $adminId = null): PaymentRefund
    {
        if ($refund->state !== PaymentRefund::SENT) {
            throw new OnlinePaymentException('refund_state');
        }

        return self::hear($refund, fn (PaysBack $company) => $company->askPaidBack($refund->payment, $refund), $adminId);
    }

    /** An admin looked at the company's own page: it did not go. It may be sent again. @throws OnlinePaymentException refund_state */
    public static function notSent(PaymentRefund $refund, string $note, ?string $adminId): PaymentRefund
    {
        return DB::transaction(function () use ($refund, $note, $adminId) {
            $row = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->getKey());

            if ($row->state !== PaymentRefund::SENT) {
                throw new OnlinePaymentException('refund_state');
            }

            $row->forceFill(['state' => PaymentRefund::DUE, 'problem' => mb_substr($note, 0, 200)])->save();
            Audit::record('platform.online_payment.refund_not_sent', $row, summary: __('online_payment.audit.refund_not_sent', ['number' => $row->auditLabel()], 'bn'), meta: ['reason' => $note, 'admin' => $adminId], business: false);

            return $row;
        });
    }

    /**
     * The job: those asked for are asked about, and where the admin wants it the due ones are sent. One with a problem waits for a person.
     *
     * @return array{asked: int, sent: int, done: int}
     */
    public static function run(): array
    {
        $done = ['asked' => 0, 'sent' => 0, 'done' => 0];
        $most = (int) OnlinePaymentSettings::get('batch');
        $auto = PaymentGateway::query()->where('refunds_auto', true)->where('refunds_by_api', true)->pluck('key')->all();
        $lists = [
            'asked' => PaymentRefund::query()->where('state', PaymentRefund::SENT)->where('checked_at', '<=', now()->subMinutes((int) OnlinePaymentSettings::get('refund_check_after'))),
            'sent' => PaymentRefund::query()->where('state', PaymentRefund::DUE)->whereNull('problem')->whereHas('payment', fn ($q) => $q->whereIn('gateway', $auto === [] ? [''] : $auto)),
        ];

        foreach ($lists as $what => $query) {
            foreach ($query->orderBy('created_at')->limit($most)->pluck('id') as $id) {
                try {
                    $row = PaymentRefund::query()->findOrFail($id);
                    $row = $what === 'sent' ? self::send($row, null) : self::check($row);
                    $done[$what]++;
                    $done['done'] += $row->state === PaymentRefund::DONE ? 1 : 0;
                } catch (Throwable $e) {
                    Log::warning('online_payments.refund job failed', ['refund' => (string) $id, 'error' => $e->getMessage()]);
                }
            }
        }

        return $done;
    }

    /** Written down by an admin, or said by the company's server ($via gateway). @throws OnlinePaymentException refund_done */
    public static function done(PaymentRefund $refund, string $reference, string $sentOn, ?string $adminId, string $via = 'manual'): PaymentRefund
    {
        return DB::transaction(function () use ($refund, $reference, $sentOn, $adminId, $via) {
            $row = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->getKey());

            if ($row->state === PaymentRefund::DONE) {
                throw new OnlinePaymentException('refund_done');
            }

            $row->forceFill(['state' => PaymentRefund::DONE, 'via' => $via, 'problem' => null, 'reference' => $reference, 'sent_on' => $sentOn, 'done_at' => now(), 'done_by' => $adminId])->save();
            Audit::record('platform.online_payment.refunded', $row, summary: __('online_payment.audit.refunded', ['number' => $row->auditLabel()], 'bn'),
                meta: ['amount_paisa' => $row->amount_paisa, 'reference' => $reference], business: $row->order?->business_id === null ? false : (string) $row->order->business_id);

            DB::afterCommit(fn () => self::tell($row, 'refunded'));

            return $row;
        });
    }

    /** @param \Closure(PaysBack): PaidBack $ask */
    private static function hear(PaymentRefund $refund, \Closure $ask, ?string $adminId): PaymentRefund
    {
        $driver = Gateways::driver($refund->payment->gateway);

        try {
            $said = $driver instanceof PaysBack ? $ask($driver) : new PaidBack(PaidBack::WAITING);
        } catch (OnlinePaymentException $e) {
            // Nobody answered, so nobody knows whether it went.
            $said = new PaidBack(PaidBack::WAITING, null, $e->reason);
        }

        if ($said->state === PaidBack::DONE) {
            return self::done($refund, (string) ($said->ref ?? $refund->gateway_ref ?? $refund->payment->number), now('Asia/Dhaka')->toDateString(), $adminId, 'gateway');
        }

        return DB::transaction(function () use ($refund, $said) {
            $row = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->getKey());

            if ($row->state !== PaymentRefund::SENT) {
                return $row;
            }

            $row->forceFill(['checked_at' => now(), 'gateway_ref' => $said->ref ?? $row->gateway_ref, 'problem' => $said->why === null ? null : mb_substr($said->why, 0, 200)]
                + ($said->state === PaidBack::REFUSED ? ['state' => PaymentRefund::DUE, 'problem' => mb_substr($said->why ?? 'refused', 0, 200)] : []))->save();

            return $row;
        });
    }

    private static function tell(PaymentRefund $refund, string $what): void
    {
        try {
            Purposes::of($refund->payment)->tellRefund($refund, $what);
        } catch (Throwable $e) {
            Log::warning('online_payments.refund notice failed', ['refund' => (string) $refund->getKey(), 'error' => $e->getMessage()]);
        }
    }
}
