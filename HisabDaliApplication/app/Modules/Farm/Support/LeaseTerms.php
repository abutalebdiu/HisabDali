<?php

namespace App\Modules\Farm\Support;

use App\Models\Asset;
use App\Models\Schedule;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M05.03 Lease rent terms of a plot (SRS R1 Part 3b M05.03).
 *
 * The dates and timing live on the plot (assets.attributes lease_from,
 * lease_to, rent_timing, terms_note: seed fields of the land type); the
 * rent itself is the plot's one active "lease_due" schedule of M41.03
 * (schedules table and ScheduleEngine of the Operations module), made from
 * the terms by BR-M05.03-01 and -02:
 *
 *   rent_freq whole_term  → rule {freq: once}
 *             yearly      → {freq: yearly, interval: 1}
 *             half_yearly → {freq: monthly, interval: 6}
 *             monthly     → {freq: monthly, interval: 1}
 *   next_due_on → starts_on;  ends_on = lease_to, none without lease_to.
 *
 * Rent in advance has one more date, the day after lease_to: the next term's
 * rent, if there is one. It is asked for only when that is the next rent the
 * person named (all of this lease is paid), and is called "নবায়ন হলে" then;
 * else renewing makes its own dates (batch 51).
 *
 * Renewal completes the old schedule and moves its pending dates from the
 * new lease_from on to the new one (same occurrence ids, BR-M05.03-03).
 * "জমি ফেরত দিয়েছি" and a change away from lease complete it. Nothing
 * here posts (FR-M05.03-13). Added by hand.
 */
class LeaseTerms
{
    public const FREQS = ['whole_term', 'yearly', 'half_yearly', 'monthly'];

    public const TIMINGS = ['advance', 'in_arrears'];

    public const TYPE = 'lease_due';

    /** Schedules can be made only when the Operations module's tables are there. */
    public static function available(): bool
    {
        static $ok = null;

        return $ok ??= class_exists(Schedule::class) && \Illuminate\Support\Facades\Schema::hasTable('schedules');
    }

    /** @return array<string, int|string> the schedule rule of a frequency */
    public static function rule(string $freq): array
    {
        return match ($freq) {
            'whole_term' => ['freq' => 'once'],
            'half_yearly' => ['freq' => 'monthly', 'interval' => 6],
            'monthly' => ['freq' => 'monthly', 'interval' => 1],
            default => ['freq' => 'yearly', 'interval' => 1],
        };
    }

    /** Months in one period (0 for the whole term). */
    private static function months(string $freq): int
    {
        return match ($freq) {
            'whole_term' => 0,
            'half_yearly' => 6,
            'monthly' => 1,
            default => 12,
        };
    }

    /**
     * Rent dates of the terms (BR-M05.03-02). Periods start at lease_from;
     * advance pays on each start up to lease_to + 1 day, in arrears on each
     * period end up to lease_to. Without lease_to the dates run
     * hisabdali.farm.lease.open_end_years ahead of today.
     *
     * @return list<string> Y-m-d
     */
    public static function periodDates(string $from, ?string $to, string $freq, string $timing, ?string $today = null): array
    {
        $start = CarbonImmutable::parse($from);
        $today = CarbonImmutable::parse($today ?? CarbonImmutable::now('Asia/Dhaka')->toDateString());
        $months = self::months($freq);

        if ($months === 0) {
            if ($timing === 'advance') {
                return [$start->toDateString()];
            }

            return $to ? [CarbonImmutable::parse($to)->toDateString()] : [];
        }

        $limit = $to
            ? CarbonImmutable::parse($to)->addDays($timing === 'advance' ? 1 : 0)
            : $today->addYears((int) config('hisabdali.farm.lease.open_end_years', 3));

        $dates = [];
        for ($n = 0; $n < 600; $n++) {
            $periodStart = $start->addMonthsNoOverflow($months * $n);
            $date = $timing === 'advance' ? $periodStart : $start->addMonthsNoOverflow($months * ($n + 1))->subDay();
            if ($date->gt($limit)) {
                break;
            }
            $dates[] = $date->toDateString();
        }

        return $dates;
    }

    /** The schedule's last day: lease_to, null without it; the day after a lease that is paid ahead belongs to the next one. */
    public static function endsOn(?string $to): ?string
    {
        return $to ? CarbonImmutable::parse($to)->toDateString() : null;
    }

    /** Default next rent: the first period date not before today, else null (§2). */
    public static function defaultNext(array $dates, ?string $today = null): ?string
    {
        $today ??= CarbonImmutable::now('Asia/Dhaka')->toDateString();

        foreach ($dates as $date) {
            if ($date >= $today) {
                return $date;
            }
        }

        return null;
    }

    /** The plot's open lease_due schedule (active or paused). */
    public static function current(Asset $asset): ?Schedule
    {
        if (! self::available()) {
            return null;
        }

        return Schedule::query()->where('asset_id', $asset->getKey())->where('schedule_type', self::TYPE)
            ->whereIn('status', [Schedule::ACTIVE, Schedule::PAUSED])->latest()->first();
    }

    /** "আগের শর্ত": completed and cancelled lease_due schedules, newest first. */
    public static function history(Asset $asset): Collection
    {
        if (! self::available()) {
            return collect();
        }

        return Schedule::query()->with('party')->where('asset_id', $asset->getKey())->where('schedule_type', self::TYPE)
            ->whereIn('status', [Schedule::COMPLETED, Schedule::CANCELLED])->latest()->get();
    }

    /**
     * Lease state chip for a leased plot, worked out on reading:
     * "running", "ending" (lease_to within ending_notice_days), "ended"
     * (after lease_to), or null (not leased, or no end date).
     */
    public static function state(Asset $asset, ?string $today = null): ?string
    {
        $to = $asset->typeAttribute('lease_to');

        if ($asset->ownership !== 'lease' || ! is_string($to) || $to === '') {
            return $asset->ownership === 'lease' ? 'running' : null;
        }

        $today = CarbonImmutable::parse($today ?? CarbonImmutable::now('Asia/Dhaka')->toDateString());
        $end = CarbonImmutable::parse($to);

        if ($today->gt($end)) {
            return 'ended';
        }

        return $today->diffInDays($end) <= (int) config('hisabdali.farm.lease.ending_notice_days', 30) ? 'ending' : 'running';
    }

    /**
     * Save the rent terms: create or update the plot's one open lease_due
     * schedule (FR-M05.03-02, -04). Pending future dates are made again;
     * past dates are never touched.
     *
     * @param  array{rent_amount_paisa: int, rent_freq: string, next_due_on: string, remind_before_days: int}  $terms
     */
    public static function save(Asset $asset, array $terms): Schedule
    {
        return DB::transaction(function () use ($asset, $terms) {
            $schedule = self::current($asset);
            $new = $schedule === null;
            $schedule ??= new Schedule;

            $old = $new ? [] : self::summary($schedule);
            self::fill($schedule, $asset, $terms);
            $schedule->save();

            if (! $new) {
                ScheduleEngine::removePendingFuture($schedule);
            }
            ScheduleEngine::generate($schedule);

            Audit::record('agri.farm.lease.'.($new ? 'created' : 'updated'), $asset,
                summary: __('plots.audit.lease_saved', ['code' => $asset->code]),
                changes: $new ? [] : ['rent' => [$old, self::summary($schedule)]],
                meta: ['schedule_id' => (string) $schedule->getKey()]);

            return $schedule;
        });
    }

    /**
     * "নবায়ন" (FR-M05.03-06, BR-M05.03-03): new dates on the plot, the old
     * schedule completed, its pending dates from the new lease_from moved to
     * the new schedule, the new schedule's dates made.
     *
     * @param  array{lease_from: string, lease_to: ?string, rent_timing: string, rent_amount_paisa: int, rent_freq: string, next_due_on: string, remind_before_days: int}  $terms
     */
    public static function renew(Asset $asset, array $terms): Schedule
    {
        return DB::transaction(function () use ($asset, $terms) {
            $attrs = $asset->typeAttributes();
            $before = array_intersect_key($attrs, array_flip(['lease_from', 'lease_to', 'rent_timing']));
            $attrs['lease_from'] = $terms['lease_from'];
            $attrs['rent_timing'] = $terms['rent_timing'];
            if (! empty($terms['lease_to'])) {
                $attrs['lease_to'] = $terms['lease_to'];
            } else {
                unset($attrs['lease_to']);
            }
            $asset->setAttribute('attributes', $attrs);
            $asset->save();

            $old = self::current($asset);
            $schedule = new Schedule;
            self::fill($schedule, $asset, $terms);
            $schedule->save();

            if ($old) {
                DB::table('schedule_occurrences')->where('schedule_id', $old->getKey())
                    ->where('status', 'pending')->where('due_on', '>=', $terms['lease_from'])
                    ->update(['schedule_id' => $schedule->getKey(), 'updated_at' => now()]);
                self::close($old, 'renewed');
            }
            ScheduleEngine::generate($schedule);

            Audit::record('agri.farm.lease.renewed', $asset,
                summary: __('plots.audit.lease_renewed', ['code' => $asset->code]),
                changes: ['lease' => [$before, array_intersect_key($attrs, array_flip(['lease_from', 'lease_to', 'rent_timing']))]],
                meta: ['schedule_id' => (string) $schedule->getKey(), 'old_schedule_id' => $old ? (string) $old->getKey() : null]);

            return $schedule;
        });
    }

    /** "জমি ফেরত দিয়েছি" (FR-M05.03-07): the schedule ends; the plot keeps its dates for history. */
    public static function returned(Asset $asset, string $on): void
    {
        DB::transaction(function () use ($asset, $on) {
            $schedule = self::current($asset);
            if ($schedule) {
                $schedule->setAttribute('attributes', [...(array) $schedule->getAttribute('attributes'), 'returned_on' => $on]);
                $schedule->save();
                self::close($schedule, 'returned');
            }

            Audit::record('agri.farm.lease.returned', $asset,
                summary: __('plots.audit.lease_returned', ['code' => $asset->code]),
                meta: ['returned_on' => $on, 'schedule_id' => $schedule ? (string) $schedule->getKey() : null]);
        });
    }

    /** Ownership moved away from lease (FR-M05.03-08): complete the open schedule. */
    public static function endForOwnershipChange(Asset $asset): void
    {
        $schedule = self::current($asset);
        if ($schedule) {
            self::close($schedule, 'ownership_changed');
        }
    }

    /** Complete a schedule; its pending future dates go (past ones stay). */
    public static function close(Schedule $schedule, string $reason): void
    {
        $schedule->setAttribute('attributes', [...(array) $schedule->getAttribute('attributes'), 'end_reason' => $reason]);
        $schedule->save();

        if ($schedule->status === Schedule::PAUSED) {
            // The status flow has no paused → completed move: end it directly.
            $schedule->forceFill(['status' => Schedule::COMPLETED, 'version' => (int) $schedule->version + 1])->save();
            ScheduleEngine::removePendingFuture($schedule);

            return;
        }

        ScheduleEngine::setStatus($schedule, Schedule::COMPLETED);
    }

    private static function fill(Schedule $schedule, Asset $asset, array $terms): void
    {
        $to = array_key_exists('lease_to', $terms) ? ($terms['lease_to'] ?: null) : $asset->typeAttribute('lease_to');
        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        // Everything of this lease is paid: what is left is the first rent of the next one.
        $next = $to && $terms['next_due_on'] > self::endsOn($to);

        $schedule->fill([
            'schedule_type' => self::TYPE,
            // Batch 47 (M85.01): the lease of several ponds is one schedule on one of them, with their names.
            'title' => mb_substr($terms['title'] ?? __('plots.lease.'.($next ? 'schedule_title_renewed' : 'schedule_title'), ['plot' => $asset->name]), 0, 120),
            'asset_id' => $asset->getKey(),
            'party_id' => $terms['party_id'] ?? $asset->owner_party_id,
            'rule' => self::rule($terms['rent_freq']),
            'starts_on' => $terms['next_due_on'],
            'ends_on' => $next ? $terms['next_due_on'] : self::endsOn($to),
            'remind_before_days' => (int) $terms['remind_before_days'],
            'amount_paisa' => (int) $terms['rent_amount_paisa'],
        ]);
        // A past next date (rent not yet paid) still gets its row (§2).
        $schedule->setAttribute('attributes', [
            ...(array) ($schedule->getAttribute('attributes') ?? []),
            ...($terms['more'] ?? []),
            'rent_freq' => $terms['rent_freq'],
            'generate_from' => min((string) $terms['next_due_on'], $today),
        ]);

        if (! $schedule->exists) {
            $schedule->business_id = $asset->business_id;
            $schedule->created_by = auth()->id();
        }
    }

    /** What changed on the rent, for the audit diff. */
    private static function summary(Schedule $schedule): array
    {
        return [
            'amount' => $schedule->amount(),
            'freq' => ((array) $schedule->getAttribute('attributes'))['rent_freq'] ?? null,
            'starts_on' => $schedule->starts_on?->toDateString(),
            'ends_on' => $schedule->ends_on?->toDateString(),
            'remind_before_days' => $schedule->remind_before_days,
        ];
    }

    /** "১২,০০০.০০ টাকা, বছরে একবার" for a schedule. */
    public static function describe(Schedule $schedule): string
    {
        $freq = ((array) $schedule->getAttribute('attributes'))['rent_freq'] ?? 'yearly';

        return Display::money($schedule->amount_paisa / 100).' · '.__('plots.lease.freqs.'.$freq);
    }
}
