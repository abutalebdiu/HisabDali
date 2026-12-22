<?php

namespace App\Modules\AiCredits\Support;

use App\Models\Business;
use App\Modules\AiCredits\Models\AiCreditEntry;
use App\Modules\AiCredits\Models\AiCreditOrder;
use App\Modules\AiCredits\Models\AiCreditPack;
use App\Modules\AiCredits\Models\AiCreditPayment;
use App\Modules\Notifications\Support\Notify;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\PlatformPay\Support\OwnPayments;
use App\Modules\PlatformPay\Support\Txns;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M32.07 AI credit orders and their payments: the only place that makes or
 * changes ai_credit_orders and ai_credit_payments rows. Added by hand, on
 * the pattern of the SMS orders (SmsOrders, M32.08 and M32.04):
 *
 *  - place():   the pack is read under a row lock and copied onto the order;
 *               the total is worked out here; number AC-<YY>-<SEQ>;
 *  - pay():     the business says how it paid; one waiting payment per order;
 *               a transaction ID is used once per method on the whole
 *               platform, SMS and fee payments included;
 *  - approve(): payment approved, order paid and the credit added in ONE
 *               transaction with the rows locked, so it is there at once and
 *               only once;
 *  - reject():  with a reason the owner sees; the order waits for another;
 *  - reverse(): the money of a paid order turned out not to be there: the
 *               credit still left of it is taken back, with a reason. No
 *               money is paid back here;
 *  - cancel(), cancelStale(): by the owner, or after cancel_after_days days
 *               with no payment waiting.
 *
 * No payment API is called: the admin checks the bKash, Nagad or bank
 * statement by hand (automatic payment is M32.05). Buying does not depend on
 * the fee switch, and a business in limited mode may buy.
 */
final class AiCreditOrders
{
    /** DomainException: selling_off or pack_not_active. */
    public static function place(Business $business, AiCreditPack $pack, int $quantity, ?string $userId): AiCreditOrder
    {
        if (! AiCreditSettings::selling()) {
            throw new \DomainException('selling_off');
        }

        return DB::transaction(function () use ($business, $pack, $quantity, $userId) {
            $pack = AiCreditPack::query()->lockForUpdate()->findOrFail($pack->getKey());

            if (! $pack->isActive()) {
                throw new \DomainException('pack_not_active');
            }

            $order = new AiCreditOrder;
            $order->forceFill([
                'business_id' => $business->getKey(),
                'number' => self::nextNumber(),
                'pack_id' => $pack->getKey(),
                'pack_name_bn' => $pack->name_bn,
                'pack_name_en' => $pack->name_en,
                'credits_per_pack' => (int) $pack->credits,
                'bonus_per_pack' => (int) $pack->bonus_credits,
                'unit_price_paisa' => (int) $pack->price_paisa,
                'quantity' => $quantity,
                'credits_total' => $pack->totalCredits() * $quantity,
                'total_paisa' => (int) $pack->price_paisa * $quantity,
                'status' => AiCreditOrder::AWAITING,
                'created_by' => $userId,
            ])->save();

            Audit::record('core.billing.ai_credit_order.created', $order,
                summary: __('ai_credits.audit.created', ['number' => $order->number, 'credits' => $order->credits_total, 'total' => $order->totalText()]),
                meta: ['pack_id' => $pack->getKey(), 'quantity' => $quantity, 'total_paisa' => $order->total_paisa],
                business: $business);

            return $order;
        });
    }

    /**
     * Next AC-<YY>-<SEQ> from one platform sequence. YY is the calendar year
     * in Asia/Dhaka. Call inside the transaction that saves the order: on
     * PostgreSQL an advisory lock keeps two orders from getting the same
     * number; the unique index is the last guard.
     */
    public static function nextNumber(): string
    {
        $stem = AiCreditSettings::get('number_prefix').'-'.Carbon::now('Asia/Dhaka')->format('y').'-';

        if (DB::getDriverName() === 'pgsql') {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('ai_credit_orders.number'))");
        }

        $max = 0;
        foreach (DB::table('ai_credit_orders')->where('number', 'like', $stem.'%')->pluck('number') as $number) {
            if (preg_match('/-(\d+)$/', (string) $number, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $stem.str_pad((string) ($max + 1), (int) AiCreditSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }

    /**
     * The business's payment details for an order. Returns null when the
     * order no longer takes a payment (paid, cancelled, or one is waiting).
     *
     * @param  array{method: string, sender_account: string, txn_id: string, amount_paid_paisa: int, paid_on: string}  $data
     */
    public static function pay(AiCreditOrder $order, array $data, ?UploadedFile $screenshot, ?string $userId): ?AiCreditPayment
    {
        $path = $screenshot ? self::storeScreenshot($screenshot, (string) $order->business_id) : null;

        try {
            return DB::transaction(function () use ($order, $data, $path, $userId) {
                $row = AiCreditOrder::query()->withoutGlobalScope('business')->lockForUpdate()->find($order->getKey());

                if (! $row || ! $row->isAwaiting() || AiCreditPayment::query()->where('order_id', $row->id)->where('status', AiCreditPayment::PENDING)->exists()
                    || OwnPayments::inReview('ai_credit', (string) $row->id)) {
                    return null;
                }

                $account = (string) $data['sender_account'];
                $payment = new AiCreditPayment;
                $payment->forceFill([
                    'business_id' => $row->business_id,
                    'order_id' => $row->id,
                    'method' => $data['method'],
                    'sender_account' => $account,
                    'sender_last4' => substr(preg_replace('/\D/', '', $account), -4) ?: null,
                    'txn_id' => $data['txn_id'],
                    'amount_paid_paisa' => (int) $data['amount_paid_paisa'],
                    'paid_on' => $data['paid_on'],
                    'screenshot_path' => $path,
                    'status' => AiCreditPayment::PENDING,
                    'created_by' => $userId,
                ])->save();

                Audit::record('core.billing.ai_credit_payment.sent', $payment,
                    summary: __('ai_credits.audit.sent', ['number' => $row->number, 'method' => __('sms_payments.options.method.'.$payment->method)]),
                    meta: ['txn_id' => $payment->txn_id, 'amount_paid_paisa' => $payment->amount_paid_paisa],
                    business: $row->business_id);

                return $payment;
            });
        } catch (\Throwable $e) {
            if ($path) {
                self::disk()->delete($path);
            }

            throw $e;
        }
    }

    /**
     * The admin approves a waiting payment: order paid and the credit added
     * at once. False when the payment or the order was already decided, or a
     * corrected ID is in use.
     */
    public static function approve(AiCreditPayment $payment, int $receivedPaisa, bool $mismatch, ?string $note, ?string $txnCorrected, ?string $adminId): bool
    {
        return DB::transaction(function () use ($payment, $receivedPaisa, $mismatch, $note, $txnCorrected, $adminId) {
            $row = AiCreditPayment::query()->lockForUpdate()->find($payment->getKey());
            $order = $row ? AiCreditOrder::query()->withoutGlobalScope('business')->lockForUpdate()->find($row->order_id) : null;

            if (! $row || ! $row->isPending() || ! $order || ! $order->isAwaiting()) {
                return false;
            }

            // M32.05: money that came through a payment company pays for one thing.
            if (Txns::online((string) ($txnCorrected ?: $row->txn_id), $row->online_payment_id) !== null) {
                return false;
            }

            $txnCorrected = $txnCorrected !== null && $txnCorrected !== '' && $txnCorrected !== $row->txn_id ? $txnCorrected : null;

            if ($txnCorrected !== null && self::txnUsed($row->method, $txnCorrected, $row->getKey())) {
                return false;
            }

            $fill = [
                'status' => AiCreditPayment::APPROVED,
                'amount_received_paisa' => $receivedPaisa,
                'amount_mismatch' => $mismatch,
                'mismatch_note' => $mismatch ? $note : null,
                'decided_by' => $adminId,
                'decided_at' => now(),
            ];

            // The admin typed the ID from the provider statement; the business's one is kept.
            if ($txnCorrected !== null) {
                $fill['txn_id_claimed'] = $row->txn_id;
                $fill['txn_id'] = $txnCorrected;
            }

            $row->forceFill($fill)->save();

            $business = Business::query()->findOrFail($order->business_id);
            $balance = AiCreditWallet::add($business, (int) $order->credits_total, AiCreditEntry::BUY, $order, $adminId, $order->number);

            $order->forceFill(['status' => AiCreditOrder::PAID, 'paid_at' => now(), 'balance_after' => $balance])->save();

            Audit::record('platform.billing.ai_credit_payment.approved', $row,
                summary: __('ai_credit_payments.audit.approved', ['number' => $order->number, 'credits' => $order->credits_total]),
                meta: array_filter([
                    'order' => $order->number,
                    'amount_received_paisa' => $receivedPaisa,
                    'order_total_paisa' => $order->total_paisa,
                    'mismatch_note' => $mismatch ? $note : null,
                    'txn_id_claimed' => $txnCorrected !== null ? $row->txn_id_claimed : null,
                    'balance_after' => $balance,
                ], fn ($v) => $v !== null),
                business: $business);

            self::tell($business, 'ai.credit_added', 'added', $order, ['credits' => (int) $order->credits_total, 'count' => $balance]);

            return true;
        });
    }

    /**
     * M32.05 (batch 16): the row of a payment that came through a payment company, for approve() right after. Only
     * PlatformPay\Purposes\AiCreditPurpose calls it, with the order locked and awaiting payment.
     */
    public static function online(AiCreditOrder $order, OnlinePayment $online, string $txn): AiCreditPayment
    {
        $payment = new AiCreditPayment;
        $payment->forceFill([
            'business_id' => $order->business_id, 'order_id' => $order->getKey(), 'method' => $online->gateway, 'txn_id' => $txn, 'amount_paid_paisa' => (int) $online->amount_paisa,
            'paid_on' => now('Asia/Dhaka')->toDateString(), 'status' => AiCreditPayment::PENDING, 'online_payment_id' => $online->getKey(), 'created_by' => $online->user_id,
        ])->save();

        return $payment;
    }

    /** The admin rejects a waiting payment with a reason the business sees. */
    public static function reject(AiCreditPayment $payment, string $reason, ?string $adminId): bool
    {
        return DB::transaction(function () use ($payment, $reason, $adminId) {
            $row = AiCreditPayment::query()->lockForUpdate()->find($payment->getKey());

            if (! $row || ! $row->isPending()) {
                return false;
            }

            $row->forceFill([
                'status' => AiCreditPayment::REJECTED,
                'reject_reason' => $reason,
                'decided_by' => $adminId,
                'decided_at' => now(),
            ])->save();

            $order = AiCreditOrder::query()->withoutGlobalScope('business')->findOrFail($row->order_id);

            Audit::record('platform.billing.ai_credit_payment.rejected', $row,
                summary: __('ai_credit_payments.audit.rejected', ['number' => $order->number]),
                meta: ['reason' => $reason, 'txn_id' => $row->txn_id],
                business: $row->business_id);

            self::tell(Business::query()->find($row->business_id), 'ai.credit_payment_problem', 'rejected', $order, ['reason' => $reason, '_dedupe' => (string) $row->getKey()]);

            return true;
        });
    }

    /**
     * The money of a paid order is not there after all (the transfer was
     * undone or belonged to someone else): the order is marked and the credit
     * still left of it is taken back; what was used already is only noted.
     * Null when the order is not paid.
     *
     * @return array{taken: int, used: int}|null
     */
    public static function reverse(AiCreditOrder $order, string $reason, ?string $adminId): ?array
    {
        return DB::transaction(function () use ($order, $reason, $adminId) {
            $row = AiCreditOrder::query()->withoutGlobalScope('business')->lockForUpdate()->find($order->getKey());

            if (! $row || ! $row->isPaid()) {
                return null;
            }

            $business = Business::query()->findOrFail($row->business_id);
            $taken = AiCreditWallet::take($business, (int) $row->credits_total, AiCreditEntry::PACK_CANCEL, $row, $adminId, $row->number);

            $row->forceFill([
                'status' => AiCreditOrder::REVERSED,
                'reversed_at' => now(),
                'reversed_by' => $adminId,
                'reverse_reason' => $reason,
                'credits_taken_back' => $taken,
            ])->save();

            Audit::record('platform.billing.ai_credit_order.reversed', $row,
                summary: __('ai_credit_payments.audit.reversed', ['number' => $row->number, 'credits' => $taken]),
                meta: ['reason' => $reason, 'credits_total' => $row->credits_total, 'credits_taken_back' => $taken],
                business: $business);

            self::tell($business, 'ai.credit_payment_problem', 'reversed', $row, ['reason' => $reason, 'credits' => $taken]);

            return ['taken' => $taken, 'used' => (int) $row->credits_total - $taken];
        });
    }

    /** The owner cancels an order that has no payment waiting. */
    public static function cancel(AiCreditOrder $order, ?string $userId): bool
    {
        return DB::transaction(function () use ($order, $userId) {
            $row = AiCreditOrder::query()->withoutGlobalScope('business')->lockForUpdate()->find($order->getKey());

            if (! $row || ! $row->isAwaiting() || AiCreditPayment::query()->where('order_id', $row->id)->where('status', AiCreditPayment::PENDING)->exists() || OwnPayments::inReview('ai_credit', (string) $row->id)) {
                return false;
            }

            $row->forceFill(['status' => AiCreditOrder::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => 'owner'])->save();

            Audit::record('core.billing.ai_credit_order.cancelled', $row,
                summary: __('ai_credits.audit.cancelled', ['number' => $row->number]),
                meta: ['by' => 'owner', 'user_id' => $userId],
                business: $row->business_id);

            return true;
        });
    }

    /**
     * Orders waiting longer than cancel_after_days with no payment waiting are
     * cancelled. Run daily by the scheduler and before the order lists are
     * shown. Returns how many.
     */
    public static function cancelStale(?string $businessId = null): int
    {
        $before = now()->subDays((int) AiCreditSettings::get('cancel_after_days'));

        $ids = AiCreditOrder::query()->withoutGlobalScope('business')
            ->where('status', AiCreditOrder::AWAITING)
            ->where('created_at', '<', $before)
            ->when($businessId, fn ($q) => $q->where('business_id', $businessId))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ai_credit_payments')
                ->whereColumn('ai_credit_payments.order_id', 'ai_credit_orders.id')->where('ai_credit_payments.status', AiCreditPayment::PENDING))
            // M32.05: nor while somebody may be paying online.
            ->whereNotExists(OwnPayments::openQuery('ai_credit', 'ai_credit_orders'))
            ->pluck('id');

        $count = 0;
        foreach ($ids as $id) {
            $count += (int) DB::transaction(function () use ($id) {
                $row = AiCreditOrder::query()->withoutGlobalScope('business')->lockForUpdate()->find($id);

                if (! $row || ! $row->isAwaiting() || AiCreditPayment::query()->where('order_id', $id)->where('status', AiCreditPayment::PENDING)->exists() || OwnPayments::isOpen('ai_credit', (string) $id)) {
                    return false;
                }

                $row->forceFill(['status' => AiCreditOrder::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => 'expired'])->save();
                Audit::record('core.billing.ai_credit_order.cancelled', $row,
                    summary: __('ai_credits.audit.expired', ['number' => $row->number, 'days' => Display::number(AiCreditSettings::get('cancel_after_days'))]),
                    meta: ['by' => 'system'], business: $row->business_id, actorType: 'system');

                return true;
            });
        }

        return $count;
    }

    /** True when this transaction ID is already on another payment of this method, for AI credit, SMS or a fee. */
    public static function txnUsed(string $method, string $txnId, ?string $exceptId = null): bool
    {
        // SmsOrders::txnUsed also asks the fee payments.
        return self::usedHere($method, $txnId, $exceptId) || SmsOrders::txnUsed($method, $txnId);
    }

    /** The AI credit side of txnUsed; SmsOrders::txnUsed asks this one, so an ID cannot pay for two things. */
    public static function usedHere(string $method, string $txnId, ?string $exceptId = null): bool
    {
        return AiCreditPayment::query()
            ->where('method', $method)
            ->where(fn ($q) => $q->where('txn_id', $txnId)->orWhere('txn_id_claimed', $txnId))
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();
    }

    public static function disk(): Filesystem
    {
        return SmsOrders::disk();
    }

    /** Tell the owner about a decision, in the app and by push. @param  array<string, mixed>  $data */
    private static function tell(?Business $business, string $type, string $text, AiCreditOrder $order, array $data): void
    {
        if ($business === null) {
            return;
        }

        Notify::send($business, null, $type, $data + [
            'title_key' => 'ai_credits.notify.'.$text.'_title',
            'body_key' => 'ai_credits.notify.'.$text.'_body',
            'number' => (string) $order->number,
            '_dedupe' => $order->getKey().':'.$text,
        ], route('panel.ai_credits.show', ['aiCreditOrder' => $order->getKey(), 'business' => $business->getKey()], false));
    }

    /** Private disk: businesses/{business}/ai-credit-payments/{uuid}.{ext}. */
    private static function storeScreenshot(UploadedFile $file, string $businessId): string
    {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $path = self::disk()->putFileAs('businesses/'.$businessId.'/ai-credit-payments', $file, Str::uuid7().'.'.$ext);

        if ($path === false) {
            throw new \RuntimeException('Payment screenshot could not be stored.');
        }

        return $path;
    }
}
