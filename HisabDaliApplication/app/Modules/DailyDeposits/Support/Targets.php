<?php

namespace App\Modules\DailyDeposits\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\Ledger\Support\Money;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Operations\Support\ScheduleRules;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M38.01 What a driver has to bring every day: a schedule of type
 * daily_target for one driver (party_id) on one vehicle (asset_id) in one
 * shift, amount_paisa, attributes {mode, shift, duty_id, driver_id}, the
 * weekdays in the rule. Nothing written is ever changed: a new amount ends
 * the old target the day before and begins a new one, so every past day can
 * be explained. A target set aside before it began is "cancelled" and never
 * counts; all others count for their days, whatever happened later.
 *
 * Days already open (from "from" to today) get the new amount at once
 * through DayBook, but for days somebody changed by hand.
 *
 * The only writer of these schedules. Added by hand (batch 21).
 */
final class Targets
{
    public const TYPE = 'daily_target';

    /** @return Builder<Schedule> every target that counts or will count */
    public static function query(string $businessId): Builder
    {
        return Schedule::query()->withoutGlobalScope('business')->where('schedules.business_id', $businessId)->where('schedule_type', self::TYPE)->where('status', '!=', Schedule::CANCELLED);
    }

    /** Targets in force on a day, whatever the weekday. @return Collection<int, Schedule> */
    public static function on(string $businessId, string $day): Collection
    {
        return self::query($businessId)->where('starts_on', '<=', $day)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $day))->orderByDesc('starts_on')->get();
    }

    /** Targets in force on a day or beginning later. @return Collection<int, Schedule> */
    public static function going(string $businessId, string $day): Collection
    {
        return self::query($businessId)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $day))->orderBy('starts_on')->get();
    }

    /** Every target of the same driver, vehicle and shift, newest first. @return Collection<int, Schedule> */
    public static function history(Schedule $target): Collection
    {
        return self::sameAs(self::query((string) $target->business_id), (string) $target->asset_id, (string) $target->party_id, self::shift($target))->with('creator')->orderByDesc('starts_on')->get();
    }

    public static function shift(Schedule $target): string
    {
        return (string) (((array) $target->getAttribute('attributes'))['shift'] ?? 'full');
    }

    public static function mode(Schedule $target): string
    {
        return (((array) $target->getAttribute('attributes'))['mode'] ?? '') === DailyDay::VARIABLE ? DailyDay::VARIABLE : DailyDay::FIXED;
    }

    /** Weekdays with a deposit, Saturday first; all seven when none is left out. @return list<string> */
    public static function weekdays(Schedule $target): array
    {
        $rule = (array) $target->rule;

        return ($rule['freq'] ?? '') === 'weekly' ? array_values(array_intersect(ScheduleRules::WEEKDAYS, (array) ($rule['by_weekday'] ?? []))) : ScheduleRules::WEEKDAYS;
    }

    public static function countsOn(Schedule $target, string $day): bool
    {
        return in_array(ScheduleRules::weekdayKey(CarbonImmutable::parse($day)), self::weekdays($target), true);
    }

    public static function key(string $assetId, string $partyId, string $shift): string
    {
        return $assetId.'|'.$partyId.'|'.$shift;
    }

    public static function keyOf(Schedule $target): string
    {
        return self::key((string) $target->asset_id, (string) $target->party_id, self::shift($target));
    }

    /**
     * Write targets from a day on, all or none.
     *
     * @param  list<array{asset_id: string, party_id: string, shift: string, mode: string, amount: ?int, weekdays?: list<string>, duty_id?: ?string, driver_id?: ?string, title: string}>  $rows  amount in paisa
     * @return list<Schedule>
     *
     * @throws DailyException amount, nothing, from_late, weekdays, and those of the day (locked, too_old)
     */
    public static function set(Business $business, array $rows, string $from, ?string $userId = null): array
    {
        if ($rows === []) {
            throw new DailyException('nothing', [], 'rows');
        }

        self::checkFrom($business, $from);

        $made = DB::transaction(function () use ($business, $rows, $from, $userId) {
            // Asked again under the lock: the books may have been closed meanwhile.
            $business = DayBook::lock($business);
            self::checkFrom($business, $from);

            return array_map(fn (array $row) => self::one($business, $row, $from, $userId), $rows);
        });

        self::openDays($business, $from);

        return $made;
    }

    /**
     * Several targets at once: so much more, so much less, or one amount for
     * all, from a day on. Variable ones are left as they are.
     *
     * @param  Collection<int, Schedule>  $targets
     * @param  string  $how  more, less or to
     *
     * @throws DailyException
     */
    public static function raise(Business $business, Collection $targets, string $how, int $amount, string $from, ?string $userId = null): int
    {
        if ($amount <= 0) {
            throw new DailyException('amount', [], 'amount');
        }

        self::checkFrom($business, $from);

        $n = DB::transaction(function () use ($business, $targets, $how, $amount, $from, $userId) {
            $business = DayBook::lock($business);
            self::checkFrom($business, $from);
            $rows = [];

            foreach ($targets as $given) {
                // What holds on that day, not what the page showed: somebody may have changed it, or a change may be planned.
                $target = self::sameAs(self::query((string) $business->getKey()), (string) $given->asset_id, (string) $given->party_id, self::shift($given))
                    ->where('starts_on', '<=', $from)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $from))->orderByDesc('starts_on')->first();

                if ($target === null || self::mode($target) !== DailyDay::FIXED) {
                    continue;
                }

                $new = match ($how) {
                    'more' => (int) $target->amount_paisa + $amount,
                    'less' => (int) $target->amount_paisa - $amount,
                    default => $amount,
                };

                if ($new <= 0) {
                    throw new DailyException('less_than_nothing', ['title' => $target->title], 'amount');
                }

                if ($new !== (int) $target->amount_paisa) {
                    $rows[self::keyOf($target)] = self::rowOf($target, ['amount' => $new]);
                }
            }

            foreach ($rows as $row) {
                self::one($business, $row, $from, $userId);
            }

            return count($rows);
        });

        if ($n === 0) {
            throw new DailyException('nothing', [], 'targets');
        }

        self::openDays($business, $from);

        return $n;
    }

    /** No deposit any more from this day on. @throws DailyException */
    public static function stop(Business $business, Schedule $target, string $from, ?string $userId = null): void
    {
        self::checkFrom($business, $from);

        DB::transaction(function () use ($business, $target, $from) {
            $business = DayBook::lock($business);
            self::checkFrom($business, $from);

            if (self::endBefore($business, (string) $target->asset_id, (string) $target->party_id, self::shift($target), $from) === 0) {
                throw new DailyException('stopped_already', [], 'from');
            }

            Audit::record('transport.collection.target.stopped', $target,
                summary: __('daily_targets.audit.stopped', ['title' => $target->title, 'from' => self::dayBn($from)], 'bn'), meta: ['from' => $from], business: $business);
        });

        self::openDays($business, $from);
    }

    /** The values of a target as a row for set(). @param array<string, mixed> $more @return array<string, mixed> */
    public static function rowOf(Schedule $target, array $more = []): array
    {
        $fields = (array) $target->getAttribute('attributes');

        return $more + ['asset_id' => (string) $target->asset_id, 'party_id' => (string) $target->party_id, 'shift' => self::shift($target), 'mode' => self::mode($target), 'amount' => $target->amount_paisa,
            'weekdays' => self::weekdays($target), 'duty_id' => $fields['duty_id'] ?? null, 'driver_id' => $fields['driver_id'] ?? null, 'title' => (string) $target->title];
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $row */
    private static function one(Business $business, array $row, string $from, ?string $userId): Schedule
    {
        $mode = $row['mode'] === DailyDay::VARIABLE ? DailyDay::VARIABLE : DailyDay::FIXED;
        $amount = ($row['amount'] ?? null) === null ? null : (int) $row['amount'];
        $days = array_values(array_intersect(ScheduleRules::WEEKDAYS, $row['weekdays'] ?? ScheduleRules::WEEKDAYS));

        if ($mode === DailyDay::FIXED && ($amount === null || $amount <= 0)) {
            throw new DailyException('amount', [], 'amount');
        }

        if ($days === []) {
            throw new DailyException('weekdays', [], 'weekdays');
        }

        $before = self::sameAs(self::query((string) $business->getKey()), $row['asset_id'], $row['party_id'], $row['shift'])
            ->where('starts_on', '<=', $from)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $from))->orderByDesc('starts_on')->first();
        self::endBefore($business, $row['asset_id'], $row['party_id'], $row['shift'], $from);

        $target = new Schedule;
        $target->forceFill([
            'business_id' => $business->getKey(),
            'schedule_type' => self::TYPE,
            'title' => mb_substr((string) $row['title'], 0, 120),
            'party_id' => $row['party_id'],
            'asset_id' => $row['asset_id'],
            'rule' => count($days) === 7 ? ['freq' => 'daily', 'interval' => 1] : ['freq' => 'weekly', 'interval' => 1, 'by_weekday' => $days],
            'starts_on' => $from,
            'amount_paisa' => $amount !== null && $amount > 0 ? $amount : null,
            'attributes' => array_filter(['generate_from' => $from, 'mode' => $mode, 'shift' => $row['shift'], 'duty_id' => $row['duty_id'] ?? null, 'driver_id' => $row['driver_id'] ?? null], fn ($v) => $v !== null),
            'status' => Schedule::ACTIVE,
            'created_by' => $userId,
        ])->save();
        ScheduleEngine::generate($target);

        $say = fn (?Schedule $t) => $t === null ? null : (self::mode($t) === DailyDay::VARIABLE ? 'variable' : Money::toTaka((int) $t->amount_paisa));
        Audit::record('transport.collection.target.set', $target,
            summary: __('daily_targets.audit.set', ['title' => $target->title, 'from' => self::dayBn($from)], 'bn'), changes: Audit::compare(['amount' => $say($before), 'weekdays' => $before === null ? null : implode(' ', self::weekdays($before))], ['amount' => $say($target), 'weekdays' => implode(' ', $days)]),
            meta: ['from' => $from], business: $business);

        return $target;
    }

    /** End what is in force and set aside what was to begin later. */
    private static function endBefore(Business $business, string $assetId, string $partyId, string $shift, string $from): int
    {
        $n = 0;

        foreach (self::sameAs(self::query((string) $business->getKey()), $assetId, $partyId, $shift)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $from))->lockForUpdate()->get() as $old) {
            if ($old->starts_on->toDateString() >= $from) {
                $old->status = Schedule::CANCELLED;
            } else {
                $old->ends_on = CarbonImmutable::parse($from)->subDay()->toDateString();
            }

            $old->version = (int) $old->version + 1;
            $old->save();
            DB::table('schedule_occurrences')->where('schedule_id', $old->getKey())->where('due_on', '>=', $from)->delete();
            ScheduleEngine::refreshNextDue($old);
            $n++;
        }

        return $n;
    }

    /** @param Builder<Schedule> $query @return Builder<Schedule> */
    private static function sameAs(Builder $query, string $assetId, string $partyId, string $shift): Builder
    {
        return $query->where('asset_id', $assetId)->where('party_id', $partyId)->whereRaw("attributes->>'shift' = ?", [$shift]);
    }

    private static function checkFrom(Business $business, string $from): void
    {
        if ($from > CarbonImmutable::parse(DailySettings::today())->addDays((int) DailySettings::get('ahead_days'))->toDateString()) {
            throw new DailyException('from_late', ['days' => Display::number((int) DailySettings::get('ahead_days'))], 'from');
        }

        if ($from <= DailySettings::today()) {
            try {
                DailySettings::mustBeOpen($business, $from);
            } catch (DailyException $e) {
                throw new DailyException($e->reason, $e->values, 'from');
            }
        }
    }

    /** Days that have begun get the new amount now. */
    private static function openDays(Business $business, string $from): void
    {
        $business->refresh();

        for ($day = $from; $day <= DailySettings::today(); $day = CarbonImmutable::parse($day)->addDay()->toDateString()) {
            DayBook::open($business, $day);
        }
    }

    private static function dayBn(string $day): string
    {
        return strtr(CarbonImmutable::parse($day)->format('d-m-Y'), ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }
}
