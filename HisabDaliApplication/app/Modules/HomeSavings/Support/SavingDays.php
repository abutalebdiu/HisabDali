<?php

namespace App\Modules\HomeSavings\Support;

use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\Voucher;
use App\Modules\HomeSavings\Models\HomeSaving;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Operations\Support\ScheduleRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M52.03 The days of a saving, as schedules of M41.03: home_saving_pay (the
 * day to pay in) and home_saving_end (the last day). A schedule stands open
 * in the database, so it holds no name, no bank and no sum. The morning job
 * (ReminderJob) tells of them. An instalment is there when a voucher names
 * its day (meta for_day); one that is not written yet is only shown, never
 * counted against anybody. Added by hand (batch 32).
 */
final class SavingDays
{
    /** Make the schedules follow the row: call it after every change of its days or its state. */
    public static function apply(HomeSaving $saving, ?string $userId = null): void
    {
        $on = $saving->isActive();
        $pay = $on && $saving->pay_freq !== null && $saving->pay_from !== null && ($saving->until_on === null || $saving->pay_from <= $saving->until_on)
            ? ['rule' => self::rule($saving), 'starts_on' => $saving->pay_from->toDateString(), 'ends_on' => $saving->until_on?->toDateString(), 'remind_before_days' => (int) config('hisabdali.home_savings.pay_remind_days', 1)] : null;
        $end = $on && $saving->until_on !== null
            ? ['rule' => ['freq' => 'once'], 'starts_on' => $saving->until_on->toDateString(), 'ends_on' => null, 'remind_before_days' => min(30, max([0, ...self::endDays()]))] : null;
        $saving->forceFill([
            'pay_schedule_id' => self::one($saving, 'home_saving_pay', $saving->pay_schedule_id, $pay, $userId),
            'end_schedule_id' => self::one($saving, 'home_saving_end', $saving->end_schedule_id, $end, $userId),
        ])->save();
        self::sync($saving);
    }

    /** How many days before the last day somebody is told, the earliest first. @return list<int> */
    public static function endDays(): array
    {
        $days = array_values(array_filter(array_map(intval(...), (array) config('hisabdali.home_savings.remind_days', [30, 7])), fn (int $d) => $d > 0 && $d <= 30));
        rsort($days);

        return $days;
    }

    /** Which of the notices before the last day it is time for: the smallest that has begun. "30" sixteen days before, "7" two days before. */
    public static function step(int $daysLeft): int
    {
        return min([...array_filter(self::endDays(), fn (int $d) => $d >= $daysLeft), 30]);
    }

    /**
     * The instalments not written yet, up to the next one.
     *
     * @param  list<string>|null  $paid  days written already (paid()), read when null
     * @return array{missing: list<string>, next: ?string}
     */
    public static function open(HomeSaving $saving, string $today, ?array $paid = null): array
    {
        if ($saving->pay_freq === null || $saving->pay_from === null || ! $saving->isActive()) {
            return ['missing' => [], 'next' => null];
        }

        $paid ??= self::paid([(string) $saving->getKey()])[(string) $saving->getKey()];
        $dates = ScheduleRules::dates(self::rule($saving), $saving->pay_from->toDateString(), $saving->until_on?->toDateString(), $saving->pay_from->toDateString(), CarbonImmutable::parse($today)->addDays(70)->toDateString());
        $open = array_values(array_diff($dates, $paid));

        return [
            'missing' => array_slice(array_values(array_filter($open, fn (string $d) => $d < $today)), -(int) config('hisabdali.home_savings.missing_max', 12)),
            'next' => array_values(array_filter($open, fn (string $d) => $d >= $today))[0] ?? null,
        ];
    }

    /** Days of instalments that are written, by saving. @param list<string> $ids @return array<string, list<string>> */
    public static function paid(array $ids): array
    {
        $out = array_fill_keys($ids, []);

        foreach (DB::table('vouchers')->whereIn('operation_id', $ids)->where('voucher_type', 'home_saving')->where('status', Voucher::POSTED)->get(['operation_id', 'meta']) as $row) {
            $day = ((array) json_decode((string) $row->meta, true))['for_day'] ?? null;
            is_string($day) && $out[(string) $row->operation_id][] = $day;
        }

        return $out;
    }

    /** The dates of the schedule follow what is written, so that nobody is reminded of an instalment that is there. */
    public static function sync(HomeSaving $saving): void
    {
        if ($saving->pay_schedule_id === null) {
            return;
        }

        $schedule = Schedule::withoutGlobalScope('business')->find($saving->pay_schedule_id);
        $paid = self::paid([(string) $saving->getKey()])[(string) $saving->getKey()];
        $today = Savings::today();

        foreach (DB::table('schedule_occurrences')->where('schedule_id', $saving->pay_schedule_id)->whereIn('status', [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED, ScheduleOccurrence::DONE])->get(['id', 'due_on', 'status']) as $row) {
            $due = substr((string) $row->due_on, 0, 10);
            $there = in_array($due, $paid, true);

            if ($there !== ($row->status === ScheduleOccurrence::DONE)) {
                DB::table('schedule_occurrences')->where('id', $row->id)->update(['status' => $there ? ScheduleOccurrence::DONE : ScheduleEngine::reopenStatus($due, $today), 'done_on' => $there ? $today : null, 'updated_at' => now()]);
            }
        }

        $schedule !== null && ScheduleEngine::refreshNextDue($schedule);
    }

    /** @param array<string, mixed>|null $wants null = no such days any more */
    private static function one(HomeSaving $saving, string $type, ?string $id, ?array $wants, ?string $userId): ?string
    {
        $old = $id === null ? null : Schedule::withoutGlobalScope('business')->find($id);
        $same = $old !== null && $wants !== null && $old->status === Schedule::ACTIVE && $old->rule == $wants['rule']
            && $old->starts_on->toDateString() === $wants['starts_on'] && $old->ends_on?->toDateString() === $wants['ends_on'];

        if ($same) {
            return $id;
        }

        if ($old !== null && in_array($old->status, [Schedule::ACTIVE, Schedule::PAUSED], true)) {
            $old->forceFill(['status' => Schedule::CANCELLED, 'version' => (int) $old->version + 1])->save();
            ScheduleEngine::removePendingFuture($old);
        }

        if ($wants === null) {
            return null;
        }

        $schedule = new Schedule;
        $schedule->forceFill($wants + [
            'business_id' => $saving->business_id, 'schedule_type' => $type, 'title' => (string) __('home_savings.schedules.'.$type, [], 'bn'), 'operation_id' => $saving->operation_id, 'amount_paisa' => null,
            // Days before today are made too, so that one gone by a moment ago is told of.
            'attributes' => ['generate_from' => $wants['starts_on'], 'saving_id' => (string) $saving->getKey()], 'status' => Schedule::ACTIVE, 'created_by' => $userId,
        ])->save();
        ScheduleEngine::generate($schedule);

        return (string) $schedule->getKey();
    }

    /** @return array<string, mixed> */
    private static function rule(HomeSaving $saving): array
    {
        return ['freq' => (string) $saving->pay_freq, 'interval' => 1];
    }
}
