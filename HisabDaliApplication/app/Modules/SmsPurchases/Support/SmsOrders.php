<?php

namespace App\Modules\SmsPurchases\Support;

use App\Models\Business;
use App\Modules\Billing\Support\InvoicePayments;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\PlatformPay\Support\OwnPayments;
use App\Modules\PlatformPay\Support\Txns;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\SmsPacks\Models\SmsPack;
use App\Modules\SmsPurchases\Models\PaymentClaim;
use App\Modules\SmsPurchases\Models\SmsOrder;
use App\Support\Audit\Audit;
use App\Support\Display;
use App\Support\Numbering\Highest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * M32.08 SMS orders and M32.04 manual payment check: the only place that
 * makes or changes sms_orders and payment_claims rows (SRS R1 Part 7
 * §7.11, §7.12). Added by hand.
 *
 *  - place():   the pack's price, count and name are read under a row lock
 *               and copied onto the order; total = price × quantity
 *               (server computed); number SK-<YY>-<SEQ>;
 *  - claim():   the business says how it paid; one waiting claim per order;
 *               a transaction ID is used once per method on the platform;
 *  - approve(): claim approved, order paid and the SMS added to the balance
 *               through SmsWallet::credit (reason "purchase") in ONE
 *               transaction (BR-M32.04-02), with the rows locked so two
 *               admins cannot approve twice;
 *  - reject():  claim rejected with a reason; the order waits for a new claim;
 *  - cancel(), cancelStale(): by the owner, or after cancel_after_days
 *               days with no waiting claim (BR-M32.08-01).
 *
 * No real money is handled here and no payment API is called: the admin
 * checks the bKash, Nagad or bank statement by hand; paying online is
 * PlatformPay (M32.05), which makes its row with online().
 */
final class SmsOrders
{
    public static function place(Business $business, SmsPack $pack, int $quantity, ?string $userId): SmsOrder
    {
        return DB::transaction(function () use ($business, $pack, $quantity, $userId) {
            $pack = SmsPack::query()->lockForUpdate()->findOrFail($pack->getKey());

            if (! $pack->isActive()) {
                throw new \DomainException('pack_not_active');
            }

            $order = new SmsOrder;
            $order->forceFill([
                'business_id' => $business->getKey(),
                'number' => self::nextNumber(),
                'pack_id' => $pack->getKey(),
                'pack_name_bn' => $pack->name_bn,
                'pack_name_en' => $pack->name_en,
                'sms_per_pack' => (int) $pack->sms_count,
                'unit_price_paisa' => (int) $pack->price_paisa,
                'valid_days' => (int) $pack->valid_days,
                'quantity' => $quantity,
                'sms_total' => (int) $pack->sms_count * $quantity,
                'total_paisa' => (int) $pack->price_paisa * $quantity,
                'status' => SmsOrder::AWAITING,
                'created_by' => $userId,
            ])->save();

            Audit::record('core.billing.sms_order.created', $order,
                summary: __('sms_purchases.audit.created', ['number' => $order->number, 'sms' => $order->sms_total, 'total' => $order->totalText()]),
                meta: ['pack_id' => $pack->getKey(), 'quantity' => $quantity, 'total_paisa' => $order->total_paisa],
                business: $business);

            return $order;
        });
    }

    /**
     * Next SK-<YY>-<SEQ> from one platform sequence (BR-M32.08-02). YY is the
     * calendar year in Asia/Dhaka. Call inside the transaction that saves the
     * order: on PostgreSQL a transaction-level advisory lock keeps two orders
     * from getting the same number; the unique index stays the last guard.
     */
    public static function nextNumber(): string
    {
        $prefix = (string) SmsPurchaseSettings::get('number_prefix');
        $tail = '-'.Carbon::now('Asia/Dhaka')->format('y').'-';

        if (DB::getDriverName() === 'pgsql') {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('sms_orders.number'))");
        }

        return $prefix.$tail.str_pad((string) (Highest::of('sms_orders', 'number', $prefix, $tail) + 1), (int) SmsPurchaseSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }

    /**
     * The business's payment details for an order. Returns null when the
     * order no longer takes a claim (paid, cancelled, or a claim waiting).
     *
     * @param  array{method: string, sender_account: string, txn_id: string, amount_paid_paisa: int, paid_on: string}  $data
     */
    public static function claim(SmsOrder $order, array $data, ?UploadedFile $screenshot, ?string $userId): ?PaymentClaim
    {
        $path = $screenshot ? self::storeScreenshot($screenshot, (string) $order->business_id) : null;

        try {
            return DB::transaction(function () use ($order, $data, $path, $userId) {
                $row = SmsOrder::query()->withoutGlobalScope('business')->lockForUpdate()->find($order->getKey());

                if (! $row || ! $row->isAwaiting() || PaymentClaim::query()->where('order_id', $row->id)->where('status', PaymentClaim::PENDING)->exists()
                    || OwnPayments::inReview('sms', (string) $row->id)) {
                    return null;
                }

                $account = (string) $data['sender_account'];
                $claim = new PaymentClaim;
                $claim->forceFill([
                    'business_id' => $row->business_id,
                    'order_id' => $row->id,
                    'method' => $data['method'],
                    'sender_account' => $account,
                    'sender_last4' => substr(preg_replace('/\D/', '', $account), -4) ?: null,
                    'txn_id' => $data['txn_id'],
                    'amount_paid_paisa' => (int) $data['amount_paid_paisa'],
                    'paid_on' => $data['paid_on'],
                    'screenshot_path' => $path,
                    'status' => PaymentClaim::PENDING,
                    'created_by' => $userId,
                ])->save();

                Audit::record('core.billing.payment.claimed', $claim,
                    summary: __('sms_purchases.audit.claimed', ['number' => $row->number, 'method' => __('sms_payments.options.method.'.$claim->method)]),
                    meta: ['txn_id' => $claim->txn_id, 'amount_paid_paisa' => $claim->amount_paid_paisa],
                    business: $row->business_id);

                return $claim;
            });
        } catch (\Throwable $e) {
            if ($path) {
                self::disk()->delete($path);
            }

            throw $e;
        }
    }

    /**
     * The admin approves a waiting claim: claim approved, order paid, the
     * SMS added to the balance at once (BR-M32.04-02). False when the claim
     * or the order was already decided, or a corrected ID is in use.
     */
    public static function approve(PaymentClaim $claim, int $receivedPaisa, bool $mismatch, ?string $note, ?string $txnCorrected, ?string $adminId): bool
    {
        return DB::transaction(function () use ($claim, $receivedPaisa, $mismatch, $note, $txnCorrected, $adminId) {
            $row = PaymentClaim::query()->lockForUpdate()->find($claim->getKey());
            $order = $row ? SmsOrder::query()->withoutGlobalScope('business')->lockForUpdate()->find($row->order_id) : null;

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
                'status' => PaymentClaim::APPROVED,
                'amount_received_paisa' => $receivedPaisa,
                'amount_mismatch' => $mismatch,
                'mismatch_note' => $mismatch ? $note : null,
                'decided_by' => $adminId,
                'decided_at' => now(),
            ];

            // BR-M32.04-03: the admin typed the ID from the provider statement; the business's one is kept.
            if ($txnCorrected !== null) {
                $fill['txn_id_claimed'] = $row->txn_id;
                $fill['txn_id'] = $txnCorrected;
            }

            $row->forceFill($fill)->save();

            $business = Business::query()->findOrFail($order->business_id);
            $balance = SmsWallet::credit($business, (int) $order->sms_total, 'purchase', $order, $adminId, $order->number);

            $order->forceFill(['status' => SmsOrder::PAID, 'paid_at' => now(), 'balance_after' => $balance])->save();

            Audit::record('platform.billing.payment.approved', $row,
                summary: __('sms_payments.audit.approved', ['number' => $order->number, 'sms' => $order->sms_total]),
                meta: array_filter([
                    'order' => $order->number,
                    'amount_received_paisa' => $receivedPaisa,
                    'order_total_paisa' => $order->total_paisa,
                    'mismatch_note' => $mismatch ? $note : null,
                    'txn_id_claimed' => $txnCorrected !== null ? $row->txn_id_claimed : null,
                    'balance_after' => $balance,
                ], fn ($v) => $v !== null),
                business: $business);

            return true;
        });
    }

    /**
     * M32.05 (batch 16): the row of a payment that came through a payment company, for approve() right after. Only
     * PlatformPay\Purposes\SmsPurpose calls it, with the order locked and awaiting payment.
     */
    public static function online(SmsOrder $order, OnlinePayment $online, string $txn): PaymentClaim
    {
        $claim = new PaymentClaim;
        $claim->forceFill([
            'business_id' => $order->business_id, 'order_id' => $order->getKey(), 'method' => $online->gateway, 'txn_id' => $txn, 'amount_paid_paisa' => (int) $online->amount_paisa,
            'paid_on' => now('Asia/Dhaka')->toDateString(), 'status' => PaymentClaim::PENDING, 'online_payment_id' => $online->getKey(), 'created_by' => $online->user_id,
        ])->save();

        return $claim;
    }

    /** The admin rejects a waiting claim with a reason (MSG-M32.04-02 shows it to the business). */
    public static function reject(PaymentClaim $claim, string $reason, ?string $adminId): bool
    {
        return DB::transaction(function () use ($claim, $reason, $adminId) {
            $row = PaymentClaim::query()->lockForUpdate()->find($claim->getKey());

            if (! $row || ! $row->isPending()) {
                return false;
            }

            $row->forceFill([
                'status' => PaymentClaim::REJECTED,
                'reject_reason' => $reason,
                'decided_by' => $adminId,
                'decided_at' => now(),
            ])->save();

            $number = SmsOrder::query()->withoutGlobalScope('business')->whereKey($row->order_id)->value('number');

            Audit::record('platform.billing.payment.rejected', $row,
                summary: __('sms_payments.audit.rejected', ['number' => $number]),
                meta: ['reason' => $reason, 'txn_id' => $row->txn_id],
                business: $row->business_id);

            return true;
        });
    }

    /** The owner cancels an order that has no waiting claim. */
    public static function cancel(SmsOrder $order, ?string $userId): bool
    {
        return DB::transaction(function () use ($order, $userId) {
            $row = SmsOrder::query()->withoutGlobalScope('business')->lockForUpdate()->find($order->getKey());

            if (! $row || ! $row->isAwaiting() || PaymentClaim::query()->where('order_id', $row->id)->where('status', PaymentClaim::PENDING)->exists() || OwnPayments::inReview('sms', (string) $row->id)) {
                return false;
            }

            $row->forceFill(['status' => SmsOrder::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => 'owner'])->save();

            Audit::record('core.billing.sms_order.cancelled', $row,
                summary: __('sms_purchases.audit.cancelled', ['number' => $row->number]),
                meta: ['by' => 'owner', 'user_id' => $userId],
                business: $row->business_id);

            return true;
        });
    }

    /**
     * Orders waiting longer than cancel_after_days with no waiting claim are
     * cancelled (BR-M32.08-01). Run daily by the scheduler (see the batch
     * report) and before the order lists are shown. Returns how many.
     */
    public static function cancelStale(?string $businessId = null): int
    {
        $before = now()->subDays((int) SmsPurchaseSettings::get('cancel_after_days'));

        $ids = SmsOrder::query()->withoutGlobalScope('business')
            ->where('status', SmsOrder::AWAITING)
            ->where('created_at', '<', $before)
            ->when($businessId, fn ($q) => $q->where('business_id', $businessId))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('payment_claims')
                ->whereColumn('payment_claims.order_id', 'sms_orders.id')->where('payment_claims.status', PaymentClaim::PENDING))
            // M32.05: nor while somebody may be paying online.
            ->whereNotExists(OwnPayments::openQuery('sms', 'sms_orders'))
            ->pluck('id');

        $count = 0;
        foreach ($ids as $id) {
            $count += (int) DB::transaction(function () use ($id) {
                $row = SmsOrder::query()->withoutGlobalScope('business')->lockForUpdate()->find($id);

                if (! $row || ! $row->isAwaiting() || PaymentClaim::query()->where('order_id', $id)->where('status', PaymentClaim::PENDING)->exists() || OwnPayments::isOpen('sms', (string) $id)) {
                    return false;
                }

                $row->forceFill(['status' => SmsOrder::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => 'expired'])->save();
                Audit::record('core.billing.sms_order.cancelled', $row,
                    summary: __('sms_purchases.audit.expired', ['number' => $row->number, 'days' => Display::number(SmsPurchaseSettings::get('cancel_after_days'))]),
                    meta: ['by' => 'system'], business: $row->business_id, actorType: 'system');

                return true;
            });
        }

        return $count;
    }

    /** True when this transaction ID is already on another claim of this method (BR-M32.04-01). */
    public static function txnUsed(string $method, string $txnId, ?string $exceptClaimId = null): bool
    {
        return self::usedHere($method, $txnId, $exceptClaimId)
            // Batch 10 (M32.03): nor on a payment of the monthly fee.
            || InvoicePayments::usedHere($method, $txnId)
            // Batch 11 (M32.07): nor on a payment for AI credit.
            || \App\Modules\AiCredits\Support\AiCreditOrders::usedHere($method, $txnId)
            // Batch 14 (M18.09): nor on a payment of commission.
            || \App\Modules\Commission\Support\SellerPayments::usedHere($method, $txnId)
            // Batch 17 (M15.14): nor on a listing fee of a vehicle.
            || \App\Modules\BigListings\Support\BigFees::usedHere($method, $txnId)
            // Batch 18 (M21.03): nor for a product in front.
            || \App\Modules\Featured\Support\FeaturedListings::usedHere($method, $txnId)
            // Batch 20 (M80.11): nor for lifting an ad.
            || \App\Modules\AdBoosts\Support\AdOrders::usedHere($method, $txnId)
            // Batch 22 (M80.12): nor for a package of ads.
            || \App\Modules\AdPackages\Support\AdPackageOrders::usedHere($method, $txnId)
            // Batch 48 (M81.16): nor for a membership of services.
            || \App\Modules\ServiceMembers\Support\MemberOrders::usedHere($method, $txnId)
            // Batch 16 (M32.05): nor the ID of a payment that came through a payment company.
            || Txns::online($txnId) !== null;
    }

    /** The SMS side of txnUsed. */
    public static function usedHere(string $method, string $txnId, ?string $exceptClaimId = null): bool
    {
        return PaymentClaim::query()
            ->where('method', $method)
            ->where(fn ($q) => $q->where('txn_id', $txnId)->orWhere('txn_id_claimed', $txnId))
            ->when($exceptClaimId, fn ($q) => $q->whereKeyNot($exceptClaimId))
            ->exists();
    }

    /** "bk 7a2c 9x1q" → "BK7A2C9X1Q": Bangla digits to English, spaces out, capitals. */
    public static function cleanTxn(mixed $value): string
    {
        $value = (string) \App\Support\BanglaInput::digits((string) $value);

        return strtoupper((string) preg_replace('/\s+/u', '', $value));
    }

    public static function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk((string) SmsPurchaseSettings::get('disk'));
    }

    /** Private disk: businesses/{business}/sms-payments/{uuid}.{ext}. */
    private static function storeScreenshot(UploadedFile $file, string $businessId): string
    {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $path = self::disk()->putFileAs('businesses/'.$businessId.'/sms-payments', $file, Str::uuid7().'.'.$ext);

        if ($path === false) {
            throw new \RuntimeException('Payment screenshot could not be stored.');
        }

        return $path;
    }
}
