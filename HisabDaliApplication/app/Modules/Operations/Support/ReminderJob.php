<?php

namespace App\Modules\Operations\Support;

use App\Models\ScheduleOccurrence;
use App\Modules\Operations\Models\JobRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * M41.03 The morning reminder job (FR-M41.03-05), STAND-IN: the Notifier of
 * M22.02 (push, SMS) is not built, so nothing is sent. The job finds the
 * open occurrences whose reminder window has started
 * (due_on − remind_before_days ≤ today ≤ due_on + missed_after_days), writes
 * one log line per business with the count, and stamps notified_at, so a
 * second run on the same day finds nothing (the dedupe the Notifier will
 * keep by key). People see the same items on the "আজকের কাজ" page.
 * Added by hand. Register in routes/console.php:
 *
 *     Schedule::call(fn () => \App\Modules\Operations\Support\ReminderJob::run())
 *         ->dailyAt('07:00')->timezone('Asia/Dhaka')->name('operations.reminders')->withoutOverlapping();
 */
final class ReminderJob
{
    public const NAME = 'operations.reminders';

    /** @return array{due: int, businesses: int} */
    public static function run(?string $today = null): array
    {
        $today ??= OperationSettings::today();
        $run = JobRun::query()->create(['job' => self::NAME, 'run_for' => $today, 'started_at' => now()]);
        $back = CarbonImmutable::parse($today)->subDays((int) OperationSettings::get('schedule.missed_after_days'))->toDateString();
        $dayStart = CarbonImmutable::parse($today, 'Asia/Dhaka')->startOfDay()->utc();

        $rows = DB::table('schedule_occurrences as o')
            ->join('schedules as s', 's.id', '=', 'o.schedule_id')
            ->whereIn('o.status', [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED])
            ->where('s.status', 'active')
            ->where('o.due_on', '>=', $back)
            ->whereRaw('o.due_on - s.remind_before_days <= ?::date', [$today])
            ->where(fn ($q) => $q->whereNull('o.notified_at')->orWhere('o.notified_at', '<', $dayStart))
            ->get(['o.id', 'o.business_id']);

        $byBusiness = $rows->groupBy('business_id');

        foreach ($byBusiness as $businessId => $items) {
            // Stand-in for Notifier::send (M22.02): one line per business.
            Log::info('operations.reminders (stand-in, not sent)', ['business_id' => $businessId, 'due' => $items->count(), 'date' => $today]);
        }

        if ($rows->isNotEmpty()) {
            DB::table('schedule_occurrences')->whereIn('id', $rows->pluck('id'))->update(['notified_at' => now()]);
        }

        $counts = ['due' => $rows->count(), 'businesses' => $byBusiness->count()];
        $run->forceFill(['status' => JobRun::DONE, 'counts' => $counts, 'finished_at' => now()])->save();

        return $counts;
    }
}
