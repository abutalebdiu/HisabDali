<?php

namespace App\Modules\ServiceMembers\Support;

use App\Models\User;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\PlatformPay\Support\OwnPayments;
use App\Modules\PlatformPay\Support\Txns;
use App\Modules\Privacy\Support\Age;
use App\Modules\ServiceMembers\Models\MembershipPayment;
use App\Modules\ServiceMembers\Models\ServiceMembership;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M81.16 Buying a membership and how it is paid, on the pattern of AdOrders
 * (M80.11): the only place that makes or changes service_memberships and
 * service_membership_payments.
 *
 *     place() → open → pay(), or online (MemberPurpose) → approve() → paid
 *                 └─ cancel() by the buyer, cancelStale() after order_days
 *
 * It starts the day it is paid, or the day after the one that still runs, and
 * never renews itself. One runs, one more can be bought ahead. An admin can
 * end one with a reason: the month that has begun stays, whole months not
 * begun go back by hand (end(), then gaveBack()). A transaction ID pays for
 * one thing on the whole platform. Nobody decides on their own order.
 * Locks: the owner (advisory), then the row, then its payment. Added by hand
 * (batch 48).
 */
final class MemberOrders
{
    /** This person's own, or 404. */
    public static function mine(User $user, string $id): ServiceMembership
    {
        return ServiceMembership::query()->where('user_id', $user->getKey())->with('payments.onlinePayment')->findOrFail($id);
    }

    /** The last paid one of an owner that is not over, if there is one. */
    public static function last(string $userId, ?string $officeId): ?ServiceMembership
    {
        return ServiceMembership::query()->ownedBy($userId, $officeId)->where('state', ServiceMembership::PAID)->whereRaw('coalesce(ended_on, ends_on) >= greatest(starts_on, ?::date)', [self::today()->toDateString()])->orderByRaw('coalesce(ended_on, ends_on) desc')->first();
    }

    /** Why this owner cannot buy now, a word of service_members.errors, or null. */
    public static function whyNot(User $user, ?string $officeId = null): ?string
    {
        return match (true) {
            Age::why($user) !== null => Age::why($user),
            $user->status !== 'active' || $user->mobile_verified_at === null => 'prove',
            ! MemberSettings::selling() => 'not_sold',
            self::last((string) $user->getKey(), $officeId)?->starts_on->gt(self::today()) ?? false => 'ahead',
            default => null,
        };
    }

    /**
     * @param  int  $seenPaisa  what the page said
     * @param  string|null  $officeId  for an office; the caller has asked whether this person may (ServiceOffices)
     *
     * @throws MemberException minor, age, prove, not_sold, ahead, checking, price_changed
     */
    public static function place(User $user, int $seenPaisa, ?string $officeId = null): ServiceMembership
    {
        return DB::transaction(function () use ($user, $seenPaisa, $officeId) {
            self::lockOwner((string) $user->getKey(), $officeId);

            if (($why = self::whyNot($user, $officeId)) !== null) {
                throw new MemberException($why, field: 'buy');
            }

            $gives = MemberSettings::gives();
            $terms = ['total_paisa' => (int) MemberSettings::get('price_paisa'), 'months' => (int) MemberSettings::get('months'), 'no_fee' => in_array('no_fee', $gives, true), 'provider_off' => in_array('provider_off', $gives, true)];
            $open = ServiceMembership::query()->ownedBy((string) $user->getKey(), $officeId)->where('state', ServiceMembership::OPEN)->lockForUpdate()->first();

            if ($open !== null) {
                // Pressed twice, or forgotten: that one is there already.
                if ((string) $open->user_id === (string) $user->getKey() && $open->only(array_keys($terms)) === $terms) {
                    return $open;
                }

                if (! self::callOff($open, 'owner')) {
                    throw new MemberException('checking', field: 'buy');
                }
            }

            if ($terms['total_paisa'] !== $seenPaisa) {
                throw new MemberException('price_changed', field: 'buy');
            }

            $row = new ServiceMembership;
            $row->forceFill(['number' => self::nextNumber(), 'user_id' => $user->getKey(), 'service_office_id' => $officeId] + $terms)->save();
            Audit::record('market.service_membership.placed', $row, summary: __('service_members.audit.placed', ['number' => $row->number], 'bn'), meta: ['months' => $row->months, 'total_paisa' => $row->total_paisa], business: false);

            return $row->refresh();
        });
    }

    /**
     * How the money was sent by hand.
     *
     * @param  array{method: string, sender_account: string, txn_id: string, paid_on: string}  $data
     *
     * @throws MemberException no_payment_now, txn_used
     */
    public static function pay(ServiceMembership $order, array $data, string $userId): MembershipPayment
    {
        try {
            $payment = self::locked((string) $order->getKey(), function (ServiceMembership $row) use ($data, $userId) {
                if (! $row->isOpen() || $row->payments()->where('status', MembershipPayment::PENDING)->exists() || OwnPayments::inReview('service_member', (string) $row->getKey())) {
                    throw new MemberException('no_payment_now', field: 'txn_id');
                }

                $payment = new MembershipPayment;
                $payment->forceFill([
                    'membership_id' => $row->getKey(), 'method' => $data['method'], 'sender_account' => $data['sender_account'], 'sender_last4' => substr((string) preg_replace('/\D/', '', $data['sender_account']), -4) ?: null,
                    'txn_id' => $data['txn_id'], 'paid_on' => $data['paid_on'], 'created_by' => $userId,
                ])->save();
                Audit::record('market.service_membership.payment_sent', $payment, summary: __('service_members.audit.payment_sent', ['number' => $row->number], 'bn'), meta: ['txn_id' => $payment->txn_id, 'method' => $payment->method], business: false);

                return $payment;
            });
        } catch (QueryException $e) {
            throw str_contains($e->getMessage(), 'service_membership_payments_method_txn_id_unique') ? new MemberException('txn_used', field: 'txn_id') : $e;
        }

        MemberNotices::finance($order, (string) $payment->getKey());

        return $payment;
    }

    /** M32.05: the row of a payment that came through a payment company, for approve() right after. Only MemberPurpose calls it, with the row locked and open. */
    public static function online(ServiceMembership $order, OnlinePayment $online, string $txn): MembershipPayment
    {
        $payment = new MembershipPayment;
        $payment->forceFill(['membership_id' => $order->getKey(), 'method' => $online->gateway, 'txn_id' => $txn, 'paid_on' => now('Asia/Dhaka')->toDateString(), 'online_payment_id' => $online->getKey(), 'created_by' => $online->user_id])->save();

        return $payment;
    }

    /**
     * The money is there: it is paid, and runs from today, or from the day after the one that still runs.
     *
     * @throws MemberException decided, own_order, txn_used
     */
    public static function approve(MembershipPayment $payment, int $receivedPaisa, ?string $note, ?string $txnCorrected, ?string $adminId): ServiceMembership
    {
        $order = self::locked((string) $payment->membership_id, function (ServiceMembership $order) use ($payment, $receivedPaisa, $note, $txnCorrected, $adminId) {
            $row = self::pending($order, $payment, $adminId);

            if (! $order->isOpen()) {
                throw new MemberException('decided');
            }

            $corrected = filled($txnCorrected) && $txnCorrected !== $row->txn_id ? $txnCorrected : null;

            // Money that came through a payment company, or for something else, pays for one thing.
            if (Txns::online($corrected ?? $row->txn_id, $row->online_payment_id) !== null || ($corrected !== null && SmsOrders::txnUsed($row->method, $corrected))) {
                throw new MemberException('txn_used', field: 'txn_id_corrected');
            }

            $row->forceFill(['status' => MembershipPayment::APPROVED, 'received_paisa' => $receivedPaisa, 'note' => $note, 'decided_by' => $adminId, 'decided_at' => now()]
                + ($corrected === null ? [] : ['txn_id_claimed' => $row->txn_id, 'txn_id' => $corrected]))->save();
            $starts = self::last((string) $order->user_id, $order->service_office_id)?->lastDay()->addDay() ?? self::today();
            $order->forceFill(['state' => ServiceMembership::PAID, 'paid_at' => now(), 'starts_on' => $starts->toDateString(), 'ends_on' => self::ends($starts, $order->months)->toDateString()])->save();
            Audit::record('platform.service_membership.paid', $order, summary: __('service_members.audit.paid', ['number' => $order->number], 'bn'),
                meta: array_filter(['received_paisa' => $receivedPaisa, 'total_paisa' => $order->total_paisa, 'txn_id' => $row->txn_id, 'txn_id_claimed' => $row->txn_id_claimed, 'note' => $note]), business: false);

            return $order;
        });

        MemberNotices::buyer($order, $order->stage() === 'ahead' ? 'paid_ahead' : 'paid');

        return $order;
    }

    /** @throws MemberException decided, own_order */
    public static function reject(MembershipPayment $payment, string $reason, string $adminId): ServiceMembership
    {
        $order = self::locked((string) $payment->membership_id, function (ServiceMembership $order) use ($payment, $reason, $adminId) {
            $row = self::pending($order, $payment, $adminId);
            $row->forceFill(['status' => MembershipPayment::REJECTED, 'reject_reason' => $reason, 'decided_by' => $adminId, 'decided_at' => now()])->save();
            Audit::record('platform.service_membership.payment_refused', $order, summary: __('service_members.audit.payment_refused', ['number' => $order->number], 'bn'), meta: ['reason' => $reason, 'txn_id' => $row->txn_id], business: false);

            return $order;
        });

        MemberNotices::buyer($order, 'refused', ['reason' => $reason], (string) $payment->getKey());

        return $order;
    }

    /** @throws MemberException not_open, checking */
    public static function cancel(ServiceMembership $order): void
    {
        self::locked((string) $order->getKey(), function (ServiceMembership $row) {
            if (! $row->isOpen()) {
                throw new MemberException('not_open');
            }

            if (! self::callOff($row, 'owner')) {
                throw new MemberException('checking');
            }
        });
    }

    /** The job, once a day: orders nobody paid in time end, and who has few days left hears of it once. @return array{stale: int, told: int} */
    public static function run(): array
    {
        return ['stale' => self::cancelStale(), 'told' => self::remind()];
    }

    public static function cancelStale(): int
    {
        $done = 0;
        $ids = ServiceMembership::query()->where('state', ServiceMembership::OPEN)->where('created_at', '<', now()->subDays((int) MemberSettings::get('order_days')))
            ->whereDoesntHave('payments', fn ($q) => $q->where('status', MembershipPayment::PENDING))->whereNotExists(OwnPayments::openQuery('service_member', 'service_memberships'))
            ->orderBy('created_at')->limit(500)->pluck('id');

        foreach ($ids as $id) {
            try {
                $done += self::locked((string) $id, fn (ServiceMembership $row) => ! OwnPayments::isOpen('service_member', (string) $row->getKey()) && self::callOff($row, 'expired')) ? 1 : 0;
            } catch (Throwable $e) {
                Log::warning('service_members.stale failed', ['order' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    /** remind_days before the last day, in the app; not when the next one is bought already. */
    private static function remind(): int
    {
        $told = 0;
        $today = self::today();
        $rows = ServiceMembership::query()->where('state', ServiceMembership::PAID)->whereNull('ended_on')->whereNull('told_end_at')->where('starts_on', '<=', $today->toDateString())
            ->whereBetween('ends_on', [$today->toDateString(), $today->addDays((int) MemberSettings::get('remind_days'))->toDateString()])->orderBy('ends_on')->orderBy('id')->limit(500)->get();

        foreach ($rows as $row) {
            if (ServiceMembership::query()->whereKey($row->getKey())->whereNull('told_end_at')->update(['told_end_at' => now()]) === 1 && self::last((string) $row->user_id, $row->service_office_id)?->is($row)) {
                MemberNotices::buyer($row, 'ending');
                $told++;
            }
        }

        return $told;
    }

    // ------------------------------------------------------------ money back

    /**
     * What an admin would give back now: whole months that have not begun.
     *
     * @return array{months: int, paisa: int, until: CarbonImmutable} until: the last day it would count
     */
    public static function unused(ServiceMembership $row): array
    {
        $today = self::today();
        $begun = 0;

        while ($begun < $row->months && $row->starts_on->addMonthsNoOverflow($begun)->lte($today)) {
            $begun++;
        }

        $months = $row->isPaid() && $row->back_state === null ? $row->months - $begun : 0;

        // Of the price, or of what really came when that was less.
        $paid = min((int) $row->total_paisa, (int) ($row->approved()?->received_paisa ?? $row->total_paisa));

        return ['months' => $months, 'paisa' => intdiv($paid * $months, $row->months), 'until' => $begun === 0 ? $row->starts_on->subDay() : self::ends($row->starts_on, $begun)];
    }

    /** An admin ends it with a reason; the month that has begun stays. @param int $seenPaisa what the page said goes back @throws MemberException nothing_back, newer_first, own_order, moved */
    public static function end(ServiceMembership $order, string $reason, int $seenPaisa, string $adminId): ServiceMembership
    {
        $order = self::locked((string) $order->getKey(), function (ServiceMembership $row) use ($reason, $seenPaisa, $adminId) {
            self::notOwn($row, $adminId);
            $back = self::unused($row);

            if ($back['paisa'] < 1) {
                throw new MemberException('nothing_back');
            }
            if (! (self::last((string) $row->user_id, $row->service_office_id)?->is($row) ?? false)) {
                throw new MemberException('newer_first');
            }
            if ($back['paisa'] !== $seenPaisa) {
                throw new MemberException('moved');
            }

            $row->forceFill(['ended_on' => $back['until']->toDateString(), 'back_state' => ServiceMembership::DUE, 'back_months' => $back['months'], 'back_paisa' => $back['paisa'], 'back_why' => $reason, 'back_at' => now()])->save();
            Audit::record('platform.service_membership.ended', $row, summary: __('service_members.audit.ended', ['number' => $row->number], 'bn'), meta: ['months' => $back['months'], 'paisa' => $back['paisa'], 'reason' => $reason], business: false);

            return $row;
        });

        MemberNotices::buyer($order, 'ended', ['reason' => $reason]);

        return $order;
    }

    /** The finance admin sent the money back and writes the number of the transfer. @throws MemberException not_due, own_order */
    public static function gaveBack(ServiceMembership $order, string $reference, string $adminId): ServiceMembership
    {
        $order = self::locked((string) $order->getKey(), function (ServiceMembership $row) use ($reference, $adminId) {
            if ($row->back_state !== ServiceMembership::DUE) {
                throw new MemberException('not_due');
            }

            self::notOwn($row, $adminId);
            $row->forceFill(['back_state' => ServiceMembership::DONE, 'back_note' => $reference, 'back_by' => $adminId, 'back_done_at' => now()])->save();
            Audit::record('platform.service_membership.back_done', $row, summary: __('service_members.audit.back_done', ['number' => $row->number], 'bn'), meta: ['paisa' => $row->back_paisa, 'note' => $reference], business: false);

            return $row;
        });

        MemberNotices::buyer($order, 'back_done', ['note' => $reference]);

        return $order;
    }

    // -------------------------------------------------------------- the others ask

    /** This module's side; SmsOrders::txnUsed and Txns ask it with the others. */
    public static function usedHere(string $method, string $txnId): bool
    {
        return MembershipPayment::query()->where('method', $method)->where(fn ($q) => $q->where('txn_id', $txnId)->orWhere('txn_id_claimed', $txnId))->exists();
    }

    /**
     * HisabDali's own income from memberships since a moment, for the fee overview (M32).
     *
     * @return array{paisa: int, back_paisa: int, count: int, waiting: int, back: int}
     */
    public static function overview(Carbon|CarbonInterface $since): array
    {
        $paid = ServiceMembership::query()->where('state', ServiceMembership::PAID)->where('paid_at', '>=', $since);

        return [
            'paisa' => (int) MembershipPayment::query()->where('status', MembershipPayment::APPROVED)->whereIn('membership_id', (clone $paid)->select('id'))->sum('received_paisa'),
            'back_paisa' => (int) ServiceMembership::query()->where('back_at', '>=', $since)->whereNotNull('back_state')->sum('back_paisa'),
            'count' => $paid->count(),
            'waiting' => MembershipPayment::query()->where('status', MembershipPayment::PENDING)->count(),
            'back' => ServiceMembership::query()->where('back_state', ServiceMembership::DUE)->count(),
        ];
    }

    /** M01.05: the account goes. What was paid stays as a paper of money; an order that is not paid ends. */
    public static function forget(string $userId): void
    {
        foreach (ServiceMembership::query()->where('user_id', $userId)->where('state', ServiceMembership::OPEN)->lockForUpdate()->get() as $row) {
            self::callOff($row, 'owner');
        }
    }

    /**
     * One step: the owner first, then the row, like everywhere here.
     *
     * @template T
     *
     * @param  Closure(ServiceMembership): T  $do
     * @return T
     */
    public static function locked(string $id, Closure $do): mixed
    {
        return DB::transaction(function () use ($id, $do) {
            self::lockOwnerOf($id);

            return $do(ServiceMembership::query()->lockForUpdate()->findOrFail($id));
        });
    }

    public static function lockOwnerOf(string $id): void
    {
        $row = ServiceMembership::query()->findOrFail($id, ['id', 'user_id', 'service_office_id']);
        self::lockOwner((string) $row->user_id, $row->service_office_id);
    }

    // -------------------------------------------------------------- inside

    private static function lockOwner(string $userId, ?string $officeId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['service_members.'.($officeId ?? $userId)]);
    }

    /** An open order ends; false while its money is being checked. Its row is locked. @param string $why owner, expired */
    private static function callOff(ServiceMembership $row, string $why): bool
    {
        if (! $row->isOpen() || $row->payments()->where('status', MembershipPayment::PENDING)->exists() || OwnPayments::inReview('service_member', (string) $row->getKey())) {
            return false;
        }

        $row->forceFill(['state' => ServiceMembership::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => $why])->save();
        Audit::record('market.service_membership.cancelled', $row, summary: __('service_members.audit.cancelled', ['number' => $row->number], 'bn'), meta: ['why' => $why], business: false, actorType: $why === 'expired' ? 'system' : null);

        return true;
    }

    private static function pending(ServiceMembership $order, MembershipPayment $payment, ?string $adminId): MembershipPayment
    {
        $row = MembershipPayment::query()->lockForUpdate()->findOrFail($payment->getKey());

        if (! $row->isPending()) {
            throw new MemberException('decided');
        }

        self::notOwn($order, $adminId);

        return $row;
    }

    private static function notOwn(ServiceMembership $order, ?string $adminId): void
    {
        if ($adminId !== null && (string) $order->user_id === $adminId) {
            throw new MemberException('own_order');
        }
    }

    private static function today(): CarbonImmutable
    {
        // A day without a zone, as the columns are read.
        return CarbonImmutable::parse(Carbon::now('Asia/Dhaka')->toDateString());
    }

    private static function ends(CarbonImmutable $starts, int $months): CarbonImmutable
    {
        return $starts->addMonthsNoOverflow($months)->subDay();
    }

    /** SM-26-000001. */
    private static function nextNumber(): string
    {
        $stem = 'SM-'.Carbon::now('Asia/Dhaka')->format('y').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('service_memberships.number'))");
        $last = DB::table('service_memberships')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), 6, '0', STR_PAD_LEFT);
    }
}
