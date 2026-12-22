<?php

namespace App\Modules\AdBoosts\Support;

use App\Models\User;
use App\Modules\AdBoosts\Models\AdOrder;
use App\Modules\AdBoosts\Models\AdOrderPayment;
use App\Modules\AdBoosts\Models\AdPrice;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\PlatformPay\Support\OwnPayments;
use App\Modules\PlatformPay\Support\Txns;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Support\Audit\Audit;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M80.10, M80.11 Orders of ads and how they are paid, on the pattern of the
 * AI credit orders (AiCreditOrders): the only place that makes or changes
 * ad_orders and ad_order_payments (what a paid one does is AdBoosts).
 *
 *     place() → open → pay(), or online (AdPurpose) → approve() → paid
 *                 └─ cancel() by the poster, cancelStale() after order_days
 *
 * The price is read again under the lock; one that moved since the poster saw
 * it is said, not charged. A transaction ID pays for one thing on the whole
 * platform (SmsOrders::txnUsed, Txns). Nobody decides on their own order.
 * Money that has to go back by hand is written down by giveBack(), or waived
 * with a reason. Added by hand (batch 20).
 */
final class AdOrders
{
    /** This person's own order, or 404. */
    public static function mine(User $user, string $id): AdOrder
    {
        return AdOrder::query()->where('user_id', $user->getKey())->with(['payments.onlinePayment', 'ad.category.parent', 'priceCategory.parent'])->findOrFail($id);
    }

    /**
     * @param  int  $seenPaisa  what the page said
     *
     * @throws AdBoostException not_offered, price_changed, and the words of ad_boosts.why
     */
    public static function place(User $user, Ad $ad, string $feature, int $days, int $seenPaisa): AdOrder
    {
        return DB::transaction(function () use ($user, $ad, $feature, $days, $seenPaisa) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$feature === 'spotlight' ? 'ads.spotlight' : 'ads.person.'.$user->getKey()]);
            $row = Ad::query()->where('user_id', $user->getKey())->whereKey($ad->getKey())->lockForUpdate()->with(['category.parent', 'user'])->firstOrFail();

            if ($feature === 'extra' && ($why = Ads::whyNot($user)) !== null) {
                throw new AdBoostException($why === 'banned' ? 'why_banned' : 'not_offered');
            }

            $price = AdPrices::row($feature, $row, $days) ?? throw new AdBoostException('not_offered');
            $days = in_array($feature, AdPrice::FOR_DAYS, true) ? $days : null;

            if (($why = AdBoosts::whyNot($row, $feature)) !== null || ($days !== null && $days > AdBoosts::daysLeft($row, $feature))) {
                throw new AdBoostException('why_'.($why ?? 'days_left'));
            }

            // The same thing once more by a double press, or one that was forgotten: that order is there already.
            $open = AdOrder::query()->where('ad_id', $row->getKey())->where('feature', $feature)->where('state', AdOrder::OPEN)->lockForUpdate()->get();

            foreach ($open as $old) {
                if ($old->days === $days && $old->total_paisa === $price->price_paisa) {
                    return $old;
                }

                if (! self::callOff($old, 'owner')) {
                    // Its money is being checked.
                    throw new AdBoostException('checking');
                }
            }

            if ($price->price_paisa !== $seenPaisa) {
                throw new AdBoostException('price_changed', ['amount' => $price->priceLabel()]);
            }

            $order = new AdOrder;
            $order->forceFill([
                'number' => self::nextNumber(), 'user_id' => $user->getKey(), 'ad_id' => $row->getKey(), 'ad_title' => $row->title, 'ad_number' => $row->number, 'feature' => $feature, 'days' => $days,
                'price_category_id' => $price->ad_category_id, 'price_district' => $price->district, 'total_paisa' => $price->price_paisa,
            ])->save();
            Audit::record('market.ad_order.placed', $order, summary: __('ad_boosts.audit.placed', ['number' => $order->number], 'bn'), meta: ['feature' => $feature, 'days' => $days, 'total_paisa' => $order->total_paisa], business: false);

            return $order->refresh();
        });
    }

    /**
     * How the poster sent the money by hand.
     *
     * @param  array{method: string, sender_account: string, txn_id: string, paid_on: string}  $data
     *
     * @throws AdBoostException no_payment_now, txn_used
     */
    public static function pay(AdOrder $order, array $data, string $userId): AdOrderPayment
    {
        try {
            $payment = self::locked((string) $order->getKey(), function (AdOrder $row) use ($data, $userId) {
                if (! $row->isOpen() || $row->payments()->where('status', AdOrderPayment::PENDING)->exists() || OwnPayments::inReview('ad', (string) $row->getKey())) {
                    throw new AdBoostException('no_payment_now', field: 'txn_id');
                }

                $payment = new AdOrderPayment;
                $payment->forceFill([
                    'order_id' => $row->getKey(), 'method' => $data['method'], 'sender_account' => $data['sender_account'], 'sender_last4' => substr((string) preg_replace('/\D/', '', $data['sender_account']), -4) ?: null,
                    'txn_id' => $data['txn_id'], 'paid_on' => $data['paid_on'], 'created_by' => $userId,
                ])->save();
                Audit::record('market.ad_order.payment_sent', $payment, summary: __('ad_boosts.audit.payment_sent', ['number' => $row->number], 'bn'), meta: ['txn_id' => $payment->txn_id, 'method' => $payment->method], business: false);

                return $payment;
            });
        } catch (QueryException $e) {
            throw str_contains($e->getMessage(), 'ad_order_payments_method_txn_id_unique') ? new AdBoostException('txn_used', field: 'txn_id') : $e;
        }

        AdBoostNotices::finance($order->refresh(), 'sent');

        return $payment;
    }

    /** M32.05: the row of a payment that came through a payment company, for approve() right after. Only AdPurpose calls it, with the order locked and open. */
    public static function online(AdOrder $order, OnlinePayment $online, string $txn): AdOrderPayment
    {
        $payment = new AdOrderPayment;
        $payment->forceFill(['order_id' => $order->getKey(), 'method' => $online->gateway, 'txn_id' => $txn, 'paid_on' => now('Asia/Dhaka')->toDateString(), 'online_payment_id' => $online->getKey(), 'created_by' => $online->user_id])->save();

        return $payment;
    }

    /**
     * The money is there: the order is paid, and what was bought starts at once when everybody sees the ad.
     *
     * @throws AdBoostException decided, own_order, txn_used
     */
    public static function approve(AdOrderPayment $payment, int $receivedPaisa, ?string $note, ?string $txnCorrected, ?string $adminId): AdOrder
    {
        $order = self::locked((string) $payment->order_id, function (AdOrder $order, ?Ad $ad) use ($payment, $receivedPaisa, $note, $txnCorrected, $adminId) {
            $row = self::pending($order, $payment, $adminId);

            if (! $order->isOpen()) {
                throw new AdBoostException('decided', field: 'state');
            }

            $corrected = filled($txnCorrected) && $txnCorrected !== $row->txn_id ? $txnCorrected : null;

            // Money that came through a payment company, or for something else, pays for one thing.
            if (Txns::online($corrected ?? $row->txn_id, $row->online_payment_id) !== null || ($corrected !== null && SmsOrders::txnUsed($row->method, $corrected))) {
                throw new AdBoostException('txn_used', field: 'txn_id_corrected');
            }

            $row->forceFill(['status' => AdOrderPayment::APPROVED, 'received_paisa' => $receivedPaisa, 'note' => $note, 'decided_by' => $adminId, 'decided_at' => now()]
                + ($corrected === null ? [] : ['txn_id_claimed' => $row->txn_id, 'txn_id' => $corrected]))->save();
            $order->forceFill(['state' => AdOrder::PAID, 'paid_at' => now()])->save();
            Audit::record('platform.ad_order.paid', $order, summary: __('ad_boosts.audit.paid', ['number' => $order->number], 'bn'),
                meta: array_filter(['received_paisa' => $receivedPaisa, 'total_paisa' => $order->total_paisa, 'txn_id' => $row->txn_id, 'txn_id_claimed' => $row->txn_id_claimed, 'note' => $note]), business: false);

            // The ad ended while the money was on its way: it goes back.
            if ($ad === null || ! AdBoosts::begin($order, $ad)) {
                AdBoosts::settle($order, $ad);
            }

            return $order;
        });

        AdBoostNotices::paid($order->refresh());

        return $order;
    }

    /** @throws AdBoostException decided, own_order */
    public static function reject(AdOrderPayment $payment, string $reason, string $adminId): AdOrder
    {
        $order = self::locked((string) $payment->order_id, function (AdOrder $order) use ($payment, $reason, $adminId) {
            $row = self::pending($order, $payment, $adminId);
            $row->forceFill(['status' => AdOrderPayment::REJECTED, 'reject_reason' => $reason, 'decided_by' => $adminId, 'decided_at' => now()])->save();
            Audit::record('platform.ad_order.payment_refused', $order, summary: __('ad_boosts.audit.payment_refused', ['number' => $order->number], 'bn'), meta: ['reason' => $reason, 'txn_id' => $row->txn_id], business: false);

            return $order;
        });

        AdBoostNotices::poster($order, 'refused', ['reason' => $reason], (string) $payment->getKey());

        return $order;
    }

    /** @throws AdBoostException not_open, checking */
    public static function cancel(AdOrder $order): void
    {
        self::locked((string) $order->getKey(), function (AdOrder $row) {
            if (! $row->isOpen()) {
                throw new AdBoostException('not_open');
            }

            if (! self::callOff($row, 'owner')) {
                throw new AdBoostException('checking');
            }
        });
    }

    /** An open order ends; false while its money is being checked. Its row is locked. @param string $why owner, expired, ad_gone */
    public static function callOff(AdOrder $row, string $why): bool
    {
        if (! $row->isOpen() || $row->payments()->where('status', AdOrderPayment::PENDING)->exists() || OwnPayments::inReview('ad', (string) $row->getKey())) {
            return false;
        }

        $row->forceFill(['state' => AdOrder::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => $why])->save();
        Audit::record('market.ad_order.cancelled', $row, summary: __('ad_boosts.audit.cancelled', ['number' => $row->number], 'bn'), meta: ['why' => $why], business: false, actorType: $why === 'expired' ? 'system' : null);

        return true;
    }

    /** The job: orders nobody paid within order_days, unless somebody is paying right now. */
    public static function cancelStale(): int
    {
        $done = 0;
        $ids = AdOrder::query()->where('state', AdOrder::OPEN)->where('created_at', '<', now()->subDays((int) AdSettings::get('order_days')))
            ->whereDoesntHave('payments', fn ($q) => $q->where('status', AdOrderPayment::PENDING))->whereNotExists(OwnPayments::openQuery('ad', 'ad_orders'))
            ->orderBy('created_at')->limit((int) AdSettings::get('batch'))->pluck('id');

        foreach ($ids as $id) {
            try {
                $done += self::locked((string) $id, fn (AdOrder $row) => ! OwnPayments::isOpen('ad', (string) $row->getKey()) && self::callOff($row, 'expired')) ? 1 : 0;
            } catch (Throwable $e) {
                Log::warning('ad_orders.stale failed', ['order' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    /** The finance admin sent the money back and writes the number of the transfer. @throws AdBoostException not_due, own_order */
    public static function giveBack(AdOrder $order, string $reference, string $adminId): void
    {
        self::back($order, AdOrder::DONE, $reference, $adminId);
    }

    /** Nothing goes back after all, for example money that came from somebody else's account; the poster reads why. @throws AdBoostException not_due, own_order */
    public static function waive(AdOrder $order, string $reason, string $adminId): void
    {
        self::back($order, AdOrder::WAIVED, $reason, $adminId);
    }

    /** This module's side; SmsOrders::txnUsed and Txns ask it with the others. */
    public static function usedHere(string $method, string $txnId): bool
    {
        return AdOrderPayment::query()->where('method', $method)->where(fn ($q) => $q->where('txn_id', $txnId)->orWhere('txn_id_claimed', $txnId))->exists();
    }

    /**
     * HisabDali's own income from ads since a moment, for the fee overview (M32).
     *
     * @return array{paisa: int, back_paisa: int, count: int, waiting: int, back: int}
     */
    public static function overview(Carbon|CarbonInterface $since): array
    {
        $paid = AdOrder::query()->where('state', AdOrder::PAID)->where('paid_at', '>=', $since);

        return [
            'paisa' => (int) AdOrderPayment::query()->where('status', AdOrderPayment::APPROVED)->whereIn('order_id', (clone $paid)->select('id'))->sum('received_paisa'),
            'back_paisa' => (int) AdOrder::query()->where('back_at', '>=', $since)->whereIn('back_state', [AdOrder::DUE, AdOrder::REFUND, AdOrder::DONE])->sum('back_paisa'),
            'count' => $paid->count(),
            'waiting' => AdOrderPayment::query()->where('status', AdOrderPayment::PENDING)->count(),
            'back' => AdOrder::query()->where('back_state', AdOrder::DUE)->count(),
        ];
    }

    /** M01.05: the account goes. What was paid stays as a paper of money, without the words of the ad; open orders end. */
    public static function forget(string $userId): void
    {
        foreach (AdOrder::query()->where('user_id', $userId)->where('state', AdOrder::OPEN)->lockForUpdate()->get() as $row) {
            self::callOff($row, 'owner');
        }

        AdOrder::query()->where('user_id', $userId)->update(['ad_title' => '']);
    }

    /**
     * One step on an order: the ad's row first, then the order's, like everywhere.
     *
     * @template T
     *
     * @param  Closure(AdOrder, ?Ad): T  $do
     * @return T
     */
    public static function locked(string $orderId, Closure $do): mixed
    {
        return DB::transaction(function () use ($orderId, $do) {
            $adId = AdOrder::query()->whereKey($orderId)->firstOrFail(['id', 'ad_id'])->ad_id;
            $ad = $adId === null ? null : Ad::query()->whereKey($adId)->with(['category.parent', 'user'])->lockForUpdate()->first();

            return $do(AdOrder::query()->lockForUpdate()->findOrFail($orderId), $ad);
        });
    }

    // -------------------------------------------------------------- inside

    private static function pending(AdOrder $order, AdOrderPayment $payment, ?string $adminId): AdOrderPayment
    {
        $row = AdOrderPayment::query()->lockForUpdate()->findOrFail($payment->getKey());

        if (! $row->isPending()) {
            throw new AdBoostException('decided', field: 'state');
        }

        self::notOwn($order, $adminId);

        return $row;
    }

    private static function back(AdOrder $order, string $to, string $note, string $adminId): void
    {
        $row = self::locked((string) $order->getKey(), function (AdOrder $row) use ($to, $note, $adminId) {
            if ($row->back_state !== AdOrder::DUE) {
                throw new AdBoostException('not_due', field: 'state');
            }

            self::notOwn($row, $adminId);
            $row->forceFill(['back_state' => $to, 'back_note' => $note, 'back_by' => $adminId, 'back_done_at' => now()])->save();
            Audit::record('platform.ad_order.back_'.$to, $row, summary: __('ad_boosts.audit.back_'.$to, ['number' => $row->number], 'bn'), meta: ['paisa' => $row->back_paisa, 'note' => $note], business: false);

            return $row;
        });

        AdBoostNotices::poster($row, 'back_'.$to, ['note' => $note]);
    }

    private static function notOwn(AdOrder $order, ?string $adminId): void
    {
        if ($adminId !== null && (string) $order->user_id === $adminId) {
            throw new AdBoostException('own_order', field: 'state');
        }
    }

    /** AO-26-000001. */
    private static function nextNumber(): string
    {
        $stem = 'AO-'.Carbon::now('Asia/Dhaka')->format('y').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('ad_orders.number'))");
        $last = DB::table('ad_orders')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), 6, '0', STR_PAD_LEFT);
    }
}
