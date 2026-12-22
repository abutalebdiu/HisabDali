<?php

namespace App\Modules\Billing\Support;

use App\Models\Business;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M32.10 Trial and subscription per business: the only place that makes or
 * changes business_subscriptions rows (SRS R1 Part 7 §7.14). Added by hand.
 *
 *  - createFor($business): when a business is made while the fee system is
 *    on, its trial starts that day and ends trial_days later; trial_used_at
 *    is set and never cleared (BR-M32.10-01). An owner who closed a
 *    business of the same type after its trial gets no second trial: the
 *    new business starts in grace (Plan/01 M32 "Trial" rule) unless the
 *    admin extends;
 *  - turnOnForAll(): when the admin switches the fee system on, every
 *    business without a row gets its trial from that day (BR-M32.10-01);
 *  - advance(): the daily job (BR-M32.10-02) moves rows by their dates:
 *    trial → grace when the trial is over, active → grace when the paid
 *    period is over, grace → limited when grace is over, and any → closed
 *    when the business is closed. Nothing moves while the fee system is off;
 *  - activate(): a payment (M32.04 / M32.05 in R2) makes the row active up
 *    to paid_until, from trial, grace or limited;
 *  - activateFree(): the plan costs nothing (batch 10, M32.01);
 *  - close(): the business was closed;
 *  - extendTrial(): the admin's extension (only in trial or grace, new end
 *    after the current end, at most today + extend_max_days), audited.
 *
 * Rows are walked with lazyById, because a move takes a row out of the
 * query it came from (plain offset chunks would skip rows).
 *
 * Every status change is audited. There is no free-text status edit
 * (BR-M32.10-03), and data is never deleted because of billing.
 *
 * businesses.trial_ends_on (set by BusinessSetup) is kept equal to the
 * row's trial_ends_on whenever this class sets or extends a trial, so the
 * existing screens that read it (panel trial notice, admin business list
 * "trial" filter, account page) show the same date. This table is the
 * source of truth for billing.
 *
 * giveTime(): the admin's extra days before or after the limit (batch 11).
 *
 * limited($business) is what other code checks before a new entry
 * (M32.06: view and export stay open). It is false while the fee system
 * is off, so nothing is ever limited in the pilot.
 */
final class Subscriptions
{
    /** @var array<string, BusinessSubscription|false> rows read in this request */
    private static array $cache = [];

    public static function enabled(): bool
    {
        return FeeSettings::enabled();
    }

    public static function flush(): void
    {
        self::$cache = [];
    }

    public static function for(Business $business): ?BusinessSubscription
    {
        $id = (string) $business->getKey();

        if (! array_key_exists($id, self::$cache)) {
            try {
                self::$cache[$id] = BusinessSubscription::query()->where('business_id', $id)->first() ?? false;
            } catch (Throwable) {
                // Table not migrated yet: no row.
                return null;
            }
        }

        return self::$cache[$id] ?: null;
    }

    /** True when the business may only view and export (M32.06). Always false while the fee system is off. */
    public static function limited(Business $business): bool
    {
        return self::enabled() && self::for($business)?->status === BusinessSubscription::LIMITED;
    }

    /** Make the row of a new business (BR-M32.10-01). Null while the fee system is off or for a closed business. */
    public static function createFor(Business $business, ?CarbonInterface $day = null): ?BusinessSubscription
    {
        if (! self::enabled() || $business->status === 'closed') {
            return null;
        }

        $day = CarbonImmutable::parse(($day ?? BillingSettings::today())->toDateString());

        return DB::transaction(function () use ($business, $day) {
            $existing = BusinessSubscription::query()->where('business_id', $business->getKey())->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            $row = new BusinessSubscription;
            $row->forceFill(['business_id' => $business->getKey(), 'status_changed_at' => now()]);

            if (self::hadTrialBefore($business)) {
                // Same owner, same type, closed after its trial: no new trial (Plan/01 M32 rule), straight to grace.
                $row->forceFill([
                    'status' => BusinessSubscription::GRACE,
                    'grace_starts_on' => $day->toDateString(),
                    'grace_ends_on' => $day->addDays(FeeSettings::graceDays())->toDateString(),
                ])->save();
                $business->forceFill(['trial_ends_on' => null])->save();

                Audit::record('platform.billing.subscription.created', $row,
                    summary: __('business_subscriptions.audit.created_no_trial', ['business' => $business->name]),
                    meta: ['no_trial' => true, 'grace_ends_on' => $row->grace_ends_on?->toDateString()],
                    business: $business, actorType: 'system');
            } else {
                // Batch 11 (M32.11): the trial can have its own length for a business type or plan.
                $days = Prices::trialDays($business->type, $day);
                $ends = $day->addDays($days);
                $row->forceFill([
                    'status' => BusinessSubscription::TRIAL,
                    'trial_starts_on' => $day->toDateString(),
                    'trial_ends_on' => $ends->toDateString(),
                    'trial_used_at' => now(),
                ])->save();
                $business->forceFill(['trial_ends_on' => $ends->toDateString()])->save();

                Audit::record('platform.billing.subscription.created', $row,
                    summary: __('business_subscriptions.audit.created', ['business' => $business->name, 'date' => $ends->toDateString()]),
                    meta: ['trial_starts_on' => $day->toDateString(), 'trial_ends_on' => $ends->toDateString(), 'trial_days' => $days],
                    business: $business, actorType: 'system');
            }

            return self::$cache[(string) $business->getKey()] = $row;
        });
    }

    /** The fee system was switched on: a trial from today for every open business without a row. Returns how many started. */
    public static function turnOnForAll(?CarbonInterface $day = null): int
    {
        if (! self::enabled()) {
            return 0;
        }

        $count = 0;
        Business::query()
            ->where('status', '!=', 'closed')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('business_subscriptions')->whereColumn('business_subscriptions.business_id', 'businesses.id'))
            ->lazyById(200)
            ->each(function (Business $business) use ($day, &$count) {
                if (self::createFor($business, $day)) {
                    $count++;
                }
            });

        return $count;
    }

    /**
     * The daily job (BR-M32.10-02), run once a day after midnight Asia/Dhaka.
     * Moves rows by their dates; a row late by several days moves through
     * every step it has passed. Returns counts per move.
     *
     * @return array{closed: int, grace: int, limited: int}
     */
    public static function advance(?CarbonInterface $day = null): array
    {
        $counts = ['closed' => 0, 'grace' => 0, 'limited' => 0];
        Prices::flush();

        if (! self::enabled()) {
            return $counts;
        }

        $today = ($day ?? BillingSettings::today())->toDateString();
        $open = [BusinessSubscription::TRIAL, BusinessSubscription::ACTIVE, BusinessSubscription::GRACE, BusinessSubscription::LIMITED];

        // Any → closed when the business is closed.
        BusinessSubscription::query()->with('business')->whereIn('status', $open)
            ->whereHas('business', fn ($q) => $q->where('status', 'closed'))
            ->lazyById(200)->each(function (BusinessSubscription $row) use (&$counts) {
                self::move($row, BusinessSubscription::CLOSED, [], 'closed');
                self::dropClosedFromInvoice($row);
                $counts['closed']++;
            });

        // Batch 10 (M32.01): a plan paid ahead starts today.
        BusinessSubscription::query()->where('status', '!=', BusinessSubscription::CLOSED)
            ->whereNotNull('paid_plan')->where('paid_plan_from', '<=', $today)
            ->lazyById(200)->each(function (BusinessSubscription $row) {
                $row->forceFill(['plan' => $row->paid_plan, 'paid_plan' => null, 'paid_plan_from' => null])->save();
                unset(self::$cache[(string) $row->business_id]);
            });

        // Trial over → grace, starting the day after the trial's last day.
        BusinessSubscription::query()->with('business')->where('status', BusinessSubscription::TRIAL)
            ->whereNotNull('trial_ends_on')->where('trial_ends_on', '<', $today)
            ->lazyById(200)->each(function (BusinessSubscription $row) use (&$counts) {
                self::move($row, BusinessSubscription::GRACE, [
                    'grace_starts_on' => $row->trial_ends_on->copy()->addDay()->toDateString(),
                    'grace_ends_on' => $row->trial_ends_on->copy()->addDays(FeeSettings::graceDays())->toDateString(),
                ], 'trial_over');
                $counts['grace']++;
            });

        // Paid period over → grace (M32.06: dues).
        BusinessSubscription::query()->with('business')->where('status', BusinessSubscription::ACTIVE)
            ->whereNotNull('paid_until')->where('paid_until', '<', $today)
            ->lazyById(200)->each(function (BusinessSubscription $row) use (&$counts) {
                self::move($row, BusinessSubscription::GRACE, [
                    'grace_starts_on' => $row->paid_until->copy()->addDay()->toDateString(),
                    'grace_ends_on' => $row->paid_until->copy()->addDays(FeeSettings::graceDays())->toDateString(),
                ], 'paid_period_over');
                $counts['grace']++;
            });

        // Batch 11 (M32.11): what cost nothing has a price now (a free time ended, a paid module was switched on).
        BusinessSubscription::query()->with('business')->where('status', BusinessSubscription::ACTIVE)
            ->whereNull('paid_until')->whereNotNull('plan')
            ->lazyById(200)->each(function (BusinessSubscription $row) use (&$counts, $today) {
                $plan = Plans::find($row->plan);

                if ($row->business === null || $plan === null || Prices::isFree($row->business, $plan, $today)) {
                    return;
                }

                $lastFree = CarbonImmutable::parse($today, 'Asia/Dhaka')->subDay();
                self::move($row, BusinessSubscription::GRACE, [
                    // Free up to yesterday, so the first bill begins today.
                    'paid_until' => $lastFree->toDateString(),
                    'grace_starts_on' => $today,
                    'grace_ends_on' => $lastFree->addDays(FeeSettings::graceDays())->toDateString(),
                ], 'free_time_over');
                $counts['grace']++;
            });

        // Grace over → limited. Batch 11 (M32.06): not while the owner's payment waits to be checked by us.
        BusinessSubscription::query()->with('business')->where('status', BusinessSubscription::GRACE)
            ->whereNotNull('grace_ends_on')->where('grace_ends_on', '<', $today)
            ->lazyById(200)->each(function (BusinessSubscription $row) use (&$counts) {
                if ($row->business && PlatformInvoices::openFor($row->business)?->pendingPayment()) {
                    return;
                }

                self::move($row, BusinessSubscription::LIMITED, [], 'grace_over');
                $counts['limited']++;
            });

        return $counts;
    }

    /**
     * A payment was approved: active up to $paidUntil (from trial, grace or
     * limited; an active row gets the later date). Makes the row when the
     * business has none. A closed business cannot be activated.
     */
    public static function activate(Business $business, CarbonInterface $paidUntil, ?string $plan = null, array $meta = [], ?CarbonInterface $from = null): BusinessSubscription
    {
        return DB::transaction(function () use ($business, $paidUntil, $plan, $meta, $from) {
            $row = BusinessSubscription::query()->where('business_id', $business->getKey())->lockForUpdate()->first();

            if ($row === null) {
                $row = new BusinessSubscription;
                $row->forceFill(['business_id' => $business->getKey(), 'status' => BusinessSubscription::ACTIVE]);
            }

            if ($row->status === BusinessSubscription::CLOSED || $business->status === 'closed') {
                throw new DomainException('closed');
            }

            $until = $paidUntil->toDateString();
            if ($row->paid_until && $row->paid_until->toDateString() > $until) {
                $until = $row->paid_until->toDateString();
            }

            $old = $row->exists ? $row->status : null;
            $oldPaid = $row->paid_until?->toDateString();
            $plan ??= $row->plan;
            // Paid ahead for another plan: the old one stays open until the new period starts (advance() switches it).
            $later = $old === BusinessSubscription::ACTIVE && $row->plan !== null && $row->plan !== $plan
                && $from !== null && $from->toDateString() > BillingSettings::today()->toDateString();
            $row->forceFill([
                'status' => BusinessSubscription::ACTIVE,
                'paid_until' => $until,
                'grace_starts_on' => null,
                'grace_ends_on' => null,
                'lost_days' => 0,
                // Batch 10 (M32.01): the chosen plan is paid for.
                'plan' => $later ? $row->plan : $plan,
                'paid_plan' => $later ? $plan : null,
                'paid_plan_from' => $later ? $from->toDateString() : null,
                'next_plan' => $row->next_plan === $plan ? null : $row->next_plan,
                'status_changed_at' => now(),
            ])->save();

            Audit::record('platform.billing.subscription.activated', $row,
                summary: __('business_subscriptions.audit.activated', ['business' => $business->name, 'date' => $until]),
                changes: ['status' => [$old, BusinessSubscription::ACTIVE], 'paid_until' => [$oldPaid, $until]],
                meta: $meta + ['plan' => $plan],
                business: $business);

            return self::$cache[(string) $business->getKey()] = $row;
        });
    }

    /**
     * Batch 10 (M32.01): a business on a plan that costs nothing. Active with
     * no paid-until date, so the daily job leaves it alone.
     */
    public static function activateFree(Business $business, string $plan): ?BusinessSubscription
    {
        return DB::transaction(function () use ($business, $plan) {
            $row = BusinessSubscription::query()->where('business_id', $business->getKey())->lockForUpdate()->first();

            if ($row === null || $row->status === BusinessSubscription::CLOSED || $business->status === 'closed') {
                return null;
            }

            $old = $row->status;
            $oldPlan = $row->plan;
            $row->forceFill([
                'status' => BusinessSubscription::ACTIVE,
                'paid_until' => null,
                'grace_starts_on' => null,
                'grace_ends_on' => null,
                'lost_days' => 0,
                'plan' => $plan,
                'next_plan' => null,
                'paid_plan' => null,
                'paid_plan_from' => null,
                'status_changed_at' => $old !== BusinessSubscription::ACTIVE ? now() : $row->status_changed_at,
            ])->save();

            if ($old !== BusinessSubscription::ACTIVE || $oldPlan !== $plan) {
                Audit::record('platform.billing.subscription.activated', $row,
                    summary: __('business_subscriptions.audit.activated_free', ['business' => $business->name]),
                    changes: ['status' => [$old, BusinessSubscription::ACTIVE], 'plan' => [$oldPlan, $plan]],
                    business: $business);
            }

            return self::$cache[(string) $business->getKey()] = $row;
        });
    }

    /** The business was closed: its row closes too (nothing is deleted). */
    public static function close(Business $business): void
    {
        $row = BusinessSubscription::query()->with('business')->where('business_id', $business->getKey())->first();

        if ($row && $row->status !== BusinessSubscription::CLOSED) {
            self::move($row, BusinessSubscription::CLOSED, [], 'closed');
            self::dropClosedFromInvoice($row);
        }
    }

    /** Batch 10 (M32.03): an unpaid invoice is made again without a business that was closed. */
    private static function dropClosedFromInvoice(BusinessSubscription $row): void
    {
        $open = $row->business && $row->business->status === 'closed' ? PlatformInvoices::openFor($row->business) : null;

        if ($open && ! $open->pendingPayment()) {
            PlatformInvoices::remake($open, __('platform_invoices.business_closed', [], 'bn'));
        }
    }

    /** Admin may extend only while the row is in trial or grace. */
    public static function canExtend(BusinessSubscription $row): bool
    {
        return in_array($row->status, [BusinessSubscription::TRIAL, BusinessSubscription::GRACE], true);
    }

    /** Latest new trial end the admin may pick: today + extend_max_days. */
    public static function maxExtendDate(): CarbonImmutable
    {
        return BillingSettings::today()->addDays((int) BillingSettings::get('extend_max_days'));
    }

    /** Earliest new trial end: the day after the current trial end (or after today when there is none or it is past). */
    public static function minExtendDate(BusinessSubscription $row): CarbonImmutable
    {
        $base = $row->trial_ends_on ? CarbonImmutable::parse($row->trial_ends_on->toDateString()) : BillingSettings::today();

        return $base->addDay();
    }

    /** The admin's trial extension (M32.10 admin fields), audited with the reason. */
    public static function extendTrial(BusinessSubscription $row, CarbonInterface $newEnd, string $reason): BusinessSubscription
    {
        return DB::transaction(function () use ($row, $newEnd, $reason) {
            $row = BusinessSubscription::query()->with('business')->lockForUpdate()->findOrFail($row->getKey());

            if (! self::canExtend($row)) {
                throw new DomainException('not_extendable');
            }

            // Batch 10: decide the waiting payment first, or its approval would cut the longer trial short.
            $open = $row->business ? PlatformInvoices::openFor($row->business) : null;

            if ($open?->pendingPayment()) {
                throw new BillingException('payment_waiting');
            }

            $old = ['status' => $row->status, 'trial_ends_on' => $row->trial_ends_on?->toDateString(), 'grace_ends_on' => $row->grace_ends_on?->toDateString()];
            $end = $newEnd->toDateString();

            $row->forceFill([
                'status' => BusinessSubscription::TRIAL,
                'trial_starts_on' => $row->trial_starts_on?->toDateString() ?? BillingSettings::today()->toDateString(),
                'trial_ends_on' => $end,
                'trial_used_at' => $row->trial_used_at ?? now(),
                'grace_starts_on' => null,
                'grace_ends_on' => null,
                'lost_days' => 0,
                'status_changed_at' => $old['status'] !== BusinessSubscription::TRIAL ? now() : $row->status_changed_at,
            ])->save();
            $row->business?->forceFill(['trial_ends_on' => $end])->save();

            Audit::record('platform.billing.trial.extended', $row,
                summary: __('business_subscriptions.audit.extended', ['business' => $row->business?->name, 'date' => $end]),
                changes: Audit::compare($old, ['status' => BusinessSubscription::TRIAL, 'trial_ends_on' => $end, 'grace_ends_on' => null]),
                meta: ['reason' => $reason],
                business: $row->business ?? false);

            self::$cache[(string) $row->business_id] = $row;

            // Batch 10 (M32.03): an unpaid invoice for days that are now in the trial is made again without them.
            if ($open) {
                PlatformInvoices::remake($open, __('platform_invoices.trial_extended', [], 'bn'));
            }

            return $row;
        });
    }

    /**
     * M32.06 More time before the business is limited, or after it was: the
     * admin's word that the money is coming. The unpaid bill stays as it is,
     * and days already lost to the limit are given back when it pays.
     */
    public static function canGiveTime(BusinessSubscription $row): bool
    {
        return in_array($row->status, [BusinessSubscription::GRACE, BusinessSubscription::LIMITED], true);
    }

    /** Latest day the admin may give: today + more_time_max_days. */
    public static function maxMoreTime(): CarbonImmutable
    {
        return BillingSettings::today()->addDays((int) BillingSettings::get('more_time_max_days'));
    }

    /** Earliest: after the current last day, and not before today. */
    public static function minMoreTime(BusinessSubscription $row): CarbonImmutable
    {
        $today = BillingSettings::today();
        $end = $row->grace_ends_on ? CarbonImmutable::parse($row->grace_ends_on->toDateString(), 'Asia/Dhaka')->addDay() : $today;

        return $end->lt($today) ? $today : $end;
    }

    public static function giveTime(BusinessSubscription $row, CarbonInterface $until, string $reason): BusinessSubscription
    {
        return DB::transaction(function () use ($row, $until, $reason) {
            $row = BusinessSubscription::query()->with('business')->lockForUpdate()->findOrFail($row->getKey());

            if (! self::canGiveTime($row)) {
                throw new DomainException('no_more_time');
            }

            $old = ['status' => $row->status, 'grace_ends_on' => $row->grace_ends_on?->toDateString()];
            $end = $until->toDateString();

            $row->forceFill([
                'status' => BusinessSubscription::GRACE,
                // Kept from the first unpaid day, so the next bill still begins there.
                'grace_starts_on' => $row->grace_starts_on?->toDateString() ?? PlatformInvoices::unpaidFrom($row)?->toDateString(),
                'grace_ends_on' => $end,
                'lost_days' => (int) $row->lost_days + self::limitedDays($row),
                'status_changed_at' => $old['status'] !== BusinessSubscription::GRACE ? now() : $row->status_changed_at,
            ])->save();

            Audit::record('platform.billing.subscription.more_time', $row,
                summary: __('business_subscriptions.audit.more_time', ['business' => $row->business?->name, 'date' => $end]),
                changes: Audit::compare($old, ['status' => BusinessSubscription::GRACE, 'grace_ends_on' => $end]),
                meta: ['reason' => $reason],
                business: $row->business ?? false);

            return self::$cache[(string) $row->business_id] = $row;
        });
    }

    /** Whole days this business has been limited in this turn, up to yesterday. */
    public static function limitedDays(BusinessSubscription $row, ?string $notBefore = null): int
    {
        if ($row->status !== BusinessSubscription::LIMITED || $row->grace_ends_on === null) {
            return 0;
        }

        $from = max($row->grace_ends_on->copy()->addDay()->toDateString(), (string) $notBefore);

        return InvoiceMath::days($from, BillingSettings::today()->subDay()->toDateString());
    }

    /** Businesses that may not get new entries now, for jobs that would write some (M32.06). Empty while the fee system is off. @return list<string> */
    public static function limitedIds(): array
    {
        if (! self::enabled()) {
            return [];
        }

        try {
            return BusinessSubscription::query()->where('status', BusinessSubscription::LIMITED)->pluck('business_id')->map(fn ($id) => (string) $id)->all();
        } catch (Throwable) {
            return [];
        }
    }

    /** Whole days from today to a date (0 when it is today or past). */
    public static function daysLeft(?CarbonInterface $date): ?int
    {
        if ($date === null) {
            return null;
        }

        return max(0, (int) BillingSettings::today()->diffInDays(CarbonImmutable::parse($date->toDateString()), false));
    }

    /**
     * The panel notice for the owner, or null when there is nothing to say
     * (fee system off, no row, or paid with more than warn_days left).
     *
     * @return array{tone: string, text: string}|null tone: info, warn or stop
     */
    public static function notice(Business $business): ?array
    {
        if (! self::enabled() || ! ($row = self::for($business))) {
            return null;
        }

        $warn = (int) BillingSettings::get('warn_days');

        return match ($row->status) {
            BusinessSubscription::TRIAL => [
                'tone' => self::daysLeft($row->trial_ends_on) <= $warn ? 'warn' : 'info',
                'text' => __('billing.notice.trial', ['date' => Display::date($row->trial_ends_on), 'days' => Display::number((string) self::daysLeft($row->trial_ends_on))]),
            ],
            BusinessSubscription::GRACE => ['tone' => 'warn', 'text' => __('billing.notice.grace', ['date' => Display::date($row->grace_ends_on)])],
            BusinessSubscription::LIMITED => ['tone' => 'stop', 'text' => __('billing.notice.limited')],
            BusinessSubscription::ACTIVE => $row->paid_until && self::daysLeft($row->paid_until) <= $warn
                ? ['tone' => 'warn', 'text' => __('billing.notice.paid_ending', ['date' => Display::date($row->paid_until)])]
                : null,
            default => null,
        };
    }

    /**
     * Did the owner close a business of the same type after it had its trial?
     * Then a new one gets no trial (Plan/01 M32 "Trial" rule).
     */
    public static function hadTrialBefore(Business $business): bool
    {
        return BusinessSubscription::query()
            ->whereNotNull('trial_used_at')
            ->whereHas('business', fn ($q) => $q->where('owner_id', $business->owner_id)
                ->where('type', $business->type)
                ->where('status', 'closed')
                ->where('businesses.id', '!=', $business->getKey()))
            ->exists();
    }

    /** One status move by the job, with its audit row. */
    private static function move(BusinessSubscription $row, string $status, array $fill, string $why): void
    {
        DB::transaction(function () use ($row, $status, $fill, $why) {
            $old = $row->status;
            $row->forceFill($fill + ['status' => $status, 'status_changed_at' => now()])->save();

            Audit::record('platform.billing.subscription.status_changed', $row,
                summary: __('business_subscriptions.audit.moved', [
                    'business' => $row->business?->name,
                    'from' => __('business_subscriptions.options.status.'.$old),
                    'to' => __('business_subscriptions.options.status.'.$status),
                ]),
                changes: ['status' => [$old, $status]] + array_map(fn ($v) => [null, $v], $fill),
                meta: ['why' => $why],
                business: $row->business ?? (string) $row->business_id,
                actorType: 'system');
        });

        self::$cache[(string) $row->business_id] = $row;
    }
}
