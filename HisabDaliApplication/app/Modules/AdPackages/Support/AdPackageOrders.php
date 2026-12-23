<?php

namespace App\Modules\AdPackages\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\AdPackages\Models\AdPackage;
use App\Modules\AdPackages\Models\AdPackageOrder;
use App\Modules\AdPackages\Models\AdPackagePayment;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Support\Refunds;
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
 * M80.12 Buying a package of ads for some months, on the pattern of AdOrders
 * (M80.11): the only place that makes or changes ad_package_orders and
 * ad_package_payments (but for the jobs' own marks, AdPackages::begin).
 *
 *     place() → open → pay(), or online (AdPackagePurpose) → approve() → paid
 *                 └─ cancel() by the business, cancelStale() after order_days
 *     paid ── revoke() by an admin: the whole days not used go back
 *
 * Nothing is ever charged by itself: who wants more months buys them. What is
 * bought while others still run begins after them. The price of a month and
 * what it gives stand on the order. A transaction ID pays for one thing on the
 * whole platform. Nobody decides on an order of their own business. Added by
 * hand (batch 22).
 */
final class AdPackageOrders
{
    /** An order of this business, or 404. */
    public static function mine(Business $business, string $id): AdPackageOrder
    {
        return AdPackageOrder::query()->where('business_id', $business->getKey())->with(['payments.onlinePayment', 'category.parent', 'business'])->findOrFail($id);
    }

    /** @return list<int> what can be bought at once */
    public static function monthsList(): array
    {
        return array_values(array_map(intval(...), (array) config('hisabdali.ad_packages.months', [1, 3, 6, 12])));
    }

    /** Why this business cannot buy one now (lang ad_package.errors.*), or null. */
    public static function whyNot(Business $business): ?string
    {
        return match (true) {
            ! AdSettings::get('packages_on') => 'not_offered',
            $business->status !== 'active' => 'business',
            AdSanction::query()->running()->where('user_id', $business->owner_id)->whereIn('kind', [AdSanction::HIDDEN, AdSanction::BANNED])->exists() => 'banned',
            default => null,
        };
    }

    /**
     * @param  int  $seenPaisa  the sum that stood on the button
     *
     * @throws AdPackageException not_offered, business, banned, checking, price_changed
     */
    public static function place(Business $business, User $user, string $packageId, int $months, int $seenPaisa): AdPackageOrder
    {
        return AdPackages::locked((string) $business->getKey(), function () use ($business, $user, $packageId, $months, $seenPaisa) {
            if (($why = self::whyNot($business)) !== null) {
                throw new AdPackageException($why);
            }

            $package = AdPackage::query()->where('is_active', true)->lockForUpdate()->find($packageId);

            if ($package === null || ! in_array($months, self::monthsList(), true)) {
                throw new AdPackageException('not_offered');
            }

            $total = $package->price_paisa * $months;
            // The same by a double press, or one that was forgotten: that order is there already.
            $open = AdPackageOrder::query()->where('business_id', $business->getKey())->where('state', AdPackageOrder::OPEN)->lockForUpdate()->first();

            if ($open !== null && $total === $seenPaisa && $open->ad_package_id === $package->getKey() && $open->months === $months && $open->total_paisa === $total && self::copied($package) == $open->only(AdPackage::GIVES)) {
                return $open;
            }

            if ($total !== $seenPaisa) {
                throw new AdPackageException('price_changed', ['amount' => $package->priceLabel($months)]);
            }

            if ($open !== null && ! self::callOff($open, 'owner')) {
                // Its money is being checked.
                throw new AdPackageException('checking');
            }

            $order = new AdPackageOrder;
            $order->forceFill(self::copied($package) + [
                'number' => self::nextNumber(), 'business_id' => $business->getKey(), 'user_id' => $user->getKey(), 'ad_package_id' => $package->getKey(),
                'months' => $months, 'month_paisa' => $package->price_paisa, 'total_paisa' => $total,
            ])->save();
            self::audit('commerce.ad_package.ordered', 'placed', $order, ['package' => $package->name_bn, 'months' => $months, 'total_paisa' => $total]);

            return $order->refresh();
        });
    }

    /**
     * How the business sent the money by hand.
     *
     * @param  array{method: string, sender_account: string, txn_id: string, paid_on: string}  $data
     *
     * @throws AdPackageException no_payment_now, txn_used
     */
    public static function pay(AdPackageOrder $order, array $data, string $userId): AdPackagePayment
    {
        try {
            $payment = self::step($order, function (AdPackageOrder $row) use ($data, $userId) {
                if (! $row->isOpen() || $row->payments()->where('status', AdPackagePayment::PENDING)->exists() || OwnPayments::inReview('ad_package', (string) $row->getKey())) {
                    throw new AdPackageException('no_payment_now', field: 'txn_id');
                }

                $payment = new AdPackagePayment;
                $payment->forceFill([
                    'order_id' => $row->getKey(), 'method' => $data['method'], 'sender_account' => $data['sender_account'], 'sender_last4' => substr((string) preg_replace('/\D/', '', $data['sender_account']), -4) ?: null,
                    'txn_id' => $data['txn_id'], 'paid_on' => $data['paid_on'], 'created_by' => $userId,
                ])->save();
                self::audit('commerce.ad_package.payment_sent', 'payment_sent', $row, ['txn_id' => $payment->txn_id, 'method' => $payment->method]);

                return $payment;
            });
        } catch (QueryException $e) {
            throw str_contains($e->getMessage(), 'ad_package_payments_method_txn_id_unique') ? new AdPackageException('txn_used', field: 'txn_id') : $e;
        }

        AdPackageNotices::finance($order->refresh(), 'sent');

        return $payment;
    }

    /** M32.05: the row of a payment that came through a payment company, for approve() right after. Only AdPackagePurpose calls it, with the order locked and open. */
    public static function online(AdPackageOrder $order, OnlinePayment $online, string $txn): AdPackagePayment
    {
        $payment = new AdPackagePayment;
        $payment->forceFill(['order_id' => $order->getKey(), 'method' => $online->gateway, 'txn_id' => $txn, 'paid_on' => now('Asia/Dhaka')->toDateString(), 'online_payment_id' => $online->getKey(), 'created_by' => $online->user_id])->save();

        return $payment;
    }

    /**
     * The money is there: the months begin now, or after the ones that still run.
     *
     * @throws AdPackageException decided, own_order, txn_used
     */
    public static function approve(AdPackagePayment $payment, int $receivedPaisa, ?string $note, ?string $txnCorrected, ?string $adminId): AdPackageOrder
    {
        $order = self::step(AdPackageOrder::query()->findOrFail($payment->order_id), function (AdPackageOrder $order) use ($payment, $receivedPaisa, $note, $txnCorrected, $adminId) {
            $row = self::pending($order, $payment, $adminId);

            if (! $order->isOpen()) {
                throw new AdPackageException('decided', field: 'state');
            }

            $corrected = filled($txnCorrected) && $txnCorrected !== $row->txn_id ? $txnCorrected : null;

            // Money that came through a payment company, or for something else, pays for one thing.
            if (Txns::online($corrected ?? $row->txn_id, $row->online_payment_id) !== null || ($corrected !== null && SmsOrders::txnUsed($row->method, $corrected))) {
                throw new AdPackageException('txn_used', field: 'txn_id_corrected');
            }

            $from = AdPackages::paidUntil((string) $order->business_id) ?? now();
            $row->forceFill(['status' => AdPackagePayment::APPROVED, 'received_paisa' => $receivedPaisa, 'note' => $note, 'decided_by' => $adminId, 'decided_at' => now()]
                + ($corrected === null ? [] : ['txn_id_claimed' => $row->txn_id, 'txn_id' => $corrected]))->save();
            $order->forceFill(['state' => AdPackageOrder::PAID, 'paid_at' => now(), 'starts_at' => $from, 'ends_at' => self::end($from, $order->months)])->save();
            self::audit('platform.ad_package.paid', 'paid', $order, array_filter(['received_paisa' => $receivedPaisa, 'total_paisa' => $order->total_paisa, 'txn_id' => $row->txn_id, 'txn_id_claimed' => $row->txn_id_claimed, 'note' => $note]));

            if ($order->business?->status === 'closed') {
                // The business was closed while the money was on its way: it goes back.
                self::owe($order, (int) $order->total_paisa, (string) __('ad_package.back_closed', [], 'bn'));
            } else {
                AdPackages::begin($order);
            }

            return $order;
        });

        $order->refresh()->isStanding() && AdPackageNotices::business($order, $order->starts_at->isFuture() ? 'later' : 'running');

        return $order;
    }

    /** @throws AdPackageException decided, own_order */
    public static function reject(AdPackagePayment $payment, string $reason, string $adminId): AdPackageOrder
    {
        $order = self::step(AdPackageOrder::query()->findOrFail($payment->order_id), function (AdPackageOrder $order) use ($payment, $reason, $adminId) {
            $row = self::pending($order, $payment, $adminId);
            $row->forceFill(['status' => AdPackagePayment::REJECTED, 'reject_reason' => $reason, 'decided_by' => $adminId, 'decided_at' => now()])->save();
            self::audit('platform.ad_package.payment_refused', 'payment_refused', $order, ['reason' => $reason, 'txn_id' => $row->txn_id]);

            return $order;
        });

        AdPackageNotices::business($order, 'refused', ['reason' => $reason], (string) $payment->getKey());

        return $order;
    }

    /** @throws AdPackageException not_open, checking */
    public static function cancel(AdPackageOrder $order): void
    {
        self::step($order, function (AdPackageOrder $row) {
            if (! $row->isOpen()) {
                throw new AdPackageException('not_open');
            }

            if (! self::callOff($row, 'owner')) {
                throw new AdPackageException('checking');
            }
        });
    }

    /** The job: orders nobody paid within order_days, unless somebody is paying right now. */
    public static function cancelStale(): int
    {
        $done = 0;
        $rows = AdPackageOrder::query()->where('state', AdPackageOrder::OPEN)->where('created_at', '<', now()->subDays((int) AdSettings::get('order_days')))
            ->whereDoesntHave('payments', fn ($q) => $q->where('status', AdPackagePayment::PENDING))->whereNotExists(OwnPayments::openQuery('ad_package', 'ad_package_orders'))
            ->orderBy('created_at')->limit((int) AdSettings::get('batch'))->get();

        foreach ($rows as $order) {
            try {
                $done += self::step($order, fn (AdPackageOrder $row) => ! OwnPayments::isOpen('ad_package', (string) $row->getKey()) && self::callOff($row, 'expired')) ? 1 : 0;
            } catch (Throwable $e) {
                Log::warning('ad_packages.stale failed', ['order' => (string) $order->getKey(), 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    // ------------------------------------------------------ taken away again

    /** What was paid for and not used, in paisa: all of it before the months begin, then by whole days left. */
    public static function unused(AdPackageOrder $order): int
    {
        if (! $order->isStanding() || $order->ends_at->isPast()) {
            return 0;
        }

        if ($order->starts_at->isFuture()) {
            return (int) $order->total_paisa;
        }

        $all = max(1, (int) round($order->starts_at->diffInSeconds($order->ends_at) / 86400));

        return intdiv((int) $order->total_paisa * min($all, (int) floor(now()->diffInSeconds($order->ends_at) / 86400)), $all);
    }

    /**
     * An admin takes the months away, with a reason the business reads. What
     * comes after them moves up. The ads stay; TOP and lifts stop at once.
     *
     * @throws AdPackageException nothing_left, own_order
     */
    public static function revoke(AdPackageOrder $order, string $reason, string $adminId): AdPackageOrder
    {
        $order = self::step($order, function (AdPackageOrder $row) use ($reason, $adminId) {
            self::notOwn($row, $adminId);
            $paisa = self::unused($row);

            if ($paisa < 1) {
                throw new AdPackageException('nothing_left', field: 'state');
            }

            $row->starts_at->isFuture() || AdPackages::stopTop((string) $row->business_id);
            self::owe($row, $paisa, $reason);
            self::moveUp((string) $row->business_id);

            return $row;
        });

        AdPackageNotices::business($order->refresh(), 'revoked', ['reason' => $reason]);

        if ($order->back_state === AdPackageOrder::DUE) {
            AdPackageNotices::finance($order, 'back');
        }

        return $order;
    }

    /** The finance admin sent the money back and writes the number of the transfer. @throws AdPackageException not_due, own_order */
    public static function giveBack(AdPackageOrder $order, string $reference, string $adminId): void
    {
        self::back($order, AdPackageOrder::DONE, $reference, $adminId);
    }

    /** Nothing goes back after all; the business reads why. @throws AdPackageException not_due, own_order */
    public static function waive(AdPackageOrder $order, string $reason, string $adminId): void
    {
        self::back($order, AdPackageOrder::WAIVED, $reason, $adminId);
    }

    // ------------------------------------------------------------- the rest

    /**
     * The job: a reminder some days before the end and once more the day
     * before, unless more months are paid already; then that it is over.
     *
     * @return array{warned: int, over: int}
     */
    public static function remind(): array
    {
        $done = ['warned' => 0, 'over' => 0];
        $most = (int) AdSettings::get('batch');
        $later = fn ($q) => $q->selectRaw('1')->from('ad_package_orders as next')->whereColumn('next.business_id', 'ad_package_orders.business_id')->where('next.state', AdPackageOrder::PAID)->whereNull('next.back_state')
            ->whereColumn('next.ends_at', '>', 'ad_package_orders.ends_at');

        foreach (array_unique([(int) AdSettings::get('package_warn_days'), 1]) as $days) {
            foreach (AdPackageOrder::query()->running()->where('ends_at', '<=', now()->addDays($days))->where(fn ($q) => $q->whereNull('warned_days')->orWhere('warned_days', '>', $days))
                ->whereNotExists($later)->with('business')->orderBy('ends_at')->limit($most)->get() as $order) {
                // Bought late or told late: the nearest reminder is enough.
                $near = $order->ends_at->lte(now()->addDay()) ? 1 : $days;

                if (AdPackageOrder::query()->whereKey($order->getKey())->where(fn ($q) => $q->whereNull('warned_days')->orWhere('warned_days', '>', $near))->update(['warned_days' => $near]) === 1) {
                    AdPackageNotices::business($order, 'ending', again: (string) $near);
                    $done['warned']++;
                }
            }
        }

        foreach (AdPackageOrder::query()->standing()->whereNull('told_over_at')->where('ends_at', '<=', now())->with('business')->orderBy('ends_at')->limit($most)->get() as $order) {
            if (AdPackageOrder::query()->whereKey($order->getKey())->whereNull('told_over_at')->update(['told_over_at' => now()]) === 1) {
                AdPackages::running((string) $order->business_id) === null && AdPackageNotices::business($order, 'over');
                $done['over']++;
            }
        }

        return $done;
    }

    /** This module's side; SmsOrders::txnUsed and Txns ask it with the others. */
    public static function usedHere(string $method, string $txnId): bool
    {
        return AdPackagePayment::query()->where('method', $method)->where(fn ($q) => $q->where('txn_id', $txnId)->orWhere('txn_id_claimed', $txnId))->exists();
    }

    /**
     * HisabDali's own income from packages since a moment, for the fee overview (M32).
     *
     * @return array{paisa: int, back_paisa: int, count: int, waiting: int, back: int}
     */
    public static function overview(Carbon|CarbonInterface $since): array
    {
        $paid = AdPackageOrder::query()->where('state', AdPackageOrder::PAID)->where('paid_at', '>=', $since);

        return [
            'paisa' => (int) AdPackagePayment::query()->where('status', AdPackagePayment::APPROVED)->whereIn('order_id', (clone $paid)->select('id'))->sum('received_paisa'),
            'back_paisa' => (int) AdPackageOrder::query()->where('back_at', '>=', $since)->whereIn('back_state', [AdPackageOrder::DUE, AdPackageOrder::REFUND, AdPackageOrder::DONE])->sum('back_paisa'),
            'count' => $paid->count(),
            'waiting' => AdPackagePayment::query()->where('status', AdPackagePayment::PENDING)->count(),
            'back' => AdPackageOrder::query()->where('back_state', AdPackageOrder::DUE)->count(),
        ];
    }

    /** M01.05: the account goes, and its businesses are closed. What was paid stays as a paper of money; open orders end, and so does the page of the shop. */
    public static function forget(string $userId): void
    {
        $businesses = Business::query()->where('owner_id', $userId)->pluck('id');

        foreach (AdPackageOrder::query()->where('state', AdPackageOrder::OPEN)->where(fn ($q) => $q->where('user_id', $userId)->orWhereIn('business_id', $businesses))->lockForUpdate()->get() as $row) {
            self::callOff($row, 'owner');
        }

        AdShops::forget($businesses->map(strval(...))->all());
    }

    // -------------------------------------------------------------- inside

    /**
     * @template T
     *
     * @param  Closure(AdPackageOrder): T  $do
     * @return T
     */
    private static function step(AdPackageOrder $order, Closure $do): mixed
    {
        return AdPackages::locked((string) $order->business_id, fn () => $do(AdPackageOrder::query()->with(['business', 'category'])->lock(AdPackages::LOCK)->findOrFail($order->getKey())));
    }

    /** @return array<string, mixed> what an order keeps of the package */
    private static function copied(AdPackage $package): array
    {
        return $package->only(AdPackage::GIVES);
    }

    /** An open order ends; false while its money is being checked. */
    private static function callOff(AdPackageOrder $row, string $why): bool
    {
        if (! $row->isOpen() || $row->payments()->where('status', AdPackagePayment::PENDING)->exists() || OwnPayments::inReview('ad_package', (string) $row->getKey())) {
            return false;
        }

        $row->forceFill(['state' => AdPackageOrder::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => $why])->save();
        self::audit('commerce.ad_package.cancelled', 'cancelled', $row, ['why' => $why], $why === 'expired' ? 'system' : null);

        return true;
    }

    private static function pending(AdPackageOrder $order, AdPackagePayment $payment, ?string $adminId): AdPackagePayment
    {
        $row = AdPackagePayment::query()->lockForUpdate()->findOrFail($payment->getKey());

        if (! $row->isPending()) {
            throw new AdPackageException('decided', field: 'state');
        }

        self::notOwn($order, $adminId);

        return $row;
    }

    /** Written down: this much goes back, by hand or the way it came online. */
    private static function owe(AdPackageOrder $row, int $paisa, string $why): void
    {
        $online = $row->payments()->where('status', AdPackagePayment::APPROVED)->first()?->onlinePayment;
        $row->forceFill(['back_state' => $online === null ? AdPackageOrder::DUE : AdPackageOrder::REFUND, 'back_why' => $why, 'back_paisa' => $paisa, 'back_at' => now()])->save();
        self::audit('platform.ad_package.revoked', 'revoked', $row, ['why' => $why, 'paisa' => $paisa]);

        if ($online instanceof OnlinePayment) {
            Refunds::owe($online, null, $paisa, 'called_off');
        }
    }

    /** Months that were to come later begin where the ones before end now. */
    private static function moveUp(string $businessId): void
    {
        $at = Carbon::parse(AdPackageOrder::query()->running()->where('business_id', $businessId)->max('ends_at') ?? now());

        foreach (AdPackageOrder::query()->standing()->where('business_id', $businessId)->where('starts_at', '>', now())->orderBy('starts_at')->lock(AdPackages::LOCK)->get() as $row) {
            $row->forceFill(['starts_at' => $at, 'ends_at' => self::end($at, $row->months)])->save();
            $at = $row->ends_at->copy();
        }
    }

    private static function back(AdPackageOrder $order, string $to, string $note, string $adminId): void
    {
        $row = self::step($order, function (AdPackageOrder $row) use ($to, $note, $adminId) {
            if ($row->back_state !== AdPackageOrder::DUE) {
                throw new AdPackageException('not_due', field: 'state');
            }

            self::notOwn($row, $adminId);
            $row->forceFill(['back_state' => $to, 'back_note' => $note, 'back_by' => $adminId, 'back_done_at' => now()])->save();
            self::audit('platform.ad_package.back_'.$to, 'back_'.$to, $row, ['paisa' => $row->back_paisa, 'note' => $note]);

            return $row;
        });

        AdPackageNotices::business($row, 'back_'.$to, ['note' => $note]);
    }

    /** Neither who ordered it, nor the owner or somebody of the business. */
    private static function notOwn(AdPackageOrder $order, ?string $adminId): void
    {
        if ($adminId !== null && ((string) $order->user_id === $adminId || (string) $order->business?->owner_id === $adminId
            || Membership::withoutGlobalScope('business')->where('business_id', $order->business_id)->where('user_id', $adminId)->where('status', Membership::ACTIVE)->exists())) {
            throw new AdPackageException('own_order', field: 'state');
        }
    }

    /** So many months by the calendar of Dhaka; the 31st becomes the last day of a shorter month. */
    private static function end(CarbonInterface $from, int $months): Carbon
    {
        return Carbon::parse($from)->timezone('Asia/Dhaka')->addMonthsNoOverflow($months)->utc();
    }

    /** @param array<string, mixed> $meta */
    private static function audit(string $event, string $words, AdPackageOrder $order, array $meta, ?string $actor = null): void
    {
        Audit::record($event, $order, summary: __('ad_package.audit.'.$words, ['number' => $order->number], 'bn'), meta: $meta, business: (string) $order->business_id, actorType: $actor);
    }

    /** AP-26-000001. */
    private static function nextNumber(): string
    {
        $stem = 'AP-'.Carbon::now('Asia/Dhaka')->format('y').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('ad_package_orders.number'))");
        $last = DB::table('ad_package_orders')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), 6, '0', STR_PAD_LEFT);
    }
}
