<?php

namespace App\Modules\Operations\Support;

use App\Models\Schedule;
use App\Modules\Operations\Models\JobRun;
use Illuminate\Support\Facades\Log;

/**
 * M41.03 The nightly schedule job (FR-M41.03-01, -04): for every active
 * schedule of every business, make occurrences up to today + 60 days
 * (idempotent: UNIQUE schedule_id, due_on), then mark pending dates whose
 * date plus 3 days has passed as missed. Writes one job_runs row. Added by
 * hand. Register in routes/console.php (see the batch report):
 *
 *     Schedule::call(fn () => \App\Modules\Operations\Support\ScheduleJob::run())
 *         ->dailyAt('01:30')->timezone('Asia/Dhaka')->name('operations.schedules')->withoutOverlapping();
 *
 * Running it twice on one day adds nothing the second time.
 */
final class ScheduleJob
{
    public const NAME = 'operations.schedules';

    /** @return array{schedules: int, added: int, missed: int} */
    public static function run(?string $today = null): array
    {
        $today ??= OperationSettings::today();
        $run = JobRun::query()->create(['job' => self::NAME, 'run_for' => $today, 'started_at' => now()]);
        $counts = ['schedules' => 0, 'added' => 0, 'missed' => 0];

        try {
            Schedule::withoutGlobalScope('business')
                ->where('status', Schedule::ACTIVE)
                ->whereNotIn('schedule_type', (array) OperationSettings::get('schedule.no_days'))
                ->orderBy('id')
                ->chunkById(200, function ($schedules) use (&$counts, $today) {
                    foreach ($schedules as $schedule) {
                        $counts['schedules']++;
                        $counts['added'] += ScheduleEngine::generate($schedule, $today);
                    }
                });

            $counts['missed'] = ScheduleEngine::markMissed($today);
            $run->forceFill(['status' => JobRun::DONE, 'counts' => $counts, 'finished_at' => now()])->save();
        } catch (\Throwable $e) {
            $run->forceFill(['status' => JobRun::FAILED, 'counts' => $counts, 'error' => mb_substr($e->getMessage(), 0, 2000), 'finished_at' => now()])->save();
            Log::error('operations.schedules failed', ['error' => $e->getMessage()]);

            throw $e;
        }

        return $counts;
    }
}
