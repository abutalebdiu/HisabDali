<?php

namespace App\Modules\Instalments\Support;

use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\Instalments\Models\InstalmentPlan;
use App\Modules\Operations\Support\OperationSettings;
use App\Modules\Operations\Support\ScheduleEngine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M13.10 The plan as a schedule (M41.03, type instalment_due), so that the
 * calendar shows its days and the morning job tells people about them. A date
 * is done when its instalment is paid and open again when the money is
 * reversed. The asset is not named on the schedule: a thing may be sold while
 * its instalments go on. Added by hand (batch 21).
 */
final class InstalmentSchedule
{
    /** A new schedule for these terms; the one before ends and its open days go. */
    public static function make(InstalmentPlan $plan, string $first, int $count, int $each, ?string $userId = null): Schedule
    {
        self::stop($plan, Schedule::CANCELLED);

        $schedule = new Schedule;
        $schedule->forceFill([
            'business_id' => $plan->business_id,
            'schedule_type' => (string) InstalmentSettings::get('schedule_type'),
            'title' => mb_substr(__('instalments.schedule_title', ['name' => $plan->asset->name, 'code' => $plan->code], 'bn'), 0, 120),
            'operation_id' => $plan->operation_id,
            'party_id' => $plan->party_id,
            'rule' => InstalmentMath::rule($plan->freq, $plan->every, $count),
            'starts_on' => $first,
            'remind_before_days' => $plan->remind_before_days,
            'amount_paisa' => $each,
            // Days before today are made too, so late instalments are seen.
            'attributes' => ['generate_from' => $first, 'plan_id' => (string) $plan->getKey(), 'asset_id' => (string) $plan->asset_id],
            'status' => Schedule::ACTIVE,
            'created_by' => $userId,
        ])->save();

        $plan->forceFill(['schedule_id' => $schedule->getKey()])->save();
        ScheduleEngine::generate($schedule);

        return $schedule;
    }

    /** Bring the days of the schedule in step with what is paid. */
    public static function sync(InstalmentPlan $plan): void
    {
        $schedule = $plan->schedule_id ? Schedule::withoutGlobalScope('business')->find($plan->schedule_id) : null;

        if (! $schedule) {
            return;
        }

        if ($schedule->status === Schedule::COMPLETED && $plan->isActive()) {
            $schedule->forceFill(['status' => Schedule::ACTIVE, 'version' => (int) $schedule->version + 1])->save();
            ScheduleEngine::generate($schedule);
        }

        $today = InstalmentSettings::today();
        $horizon = CarbonImmutable::parse($today)->addDays((int) OperationSettings::get('schedule.horizon_days'))->toDateString();
        $open = [];

        foreach (InstalmentMoney::rows($plan, today: $today) as $row) {
            if ($row['state'] !== 'paid') {
                $open[$row['due_on']] = true;
            }
        }

        $have = [];

        foreach (DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())->get(['id', 'due_on', 'status']) as $day) {
            $due = substr((string) $day->due_on, 0, 10);
            $have[$due] = true;

            if (! isset($open[$due]) && $day->status !== ScheduleOccurrence::DONE) {
                DB::table('schedule_occurrences')->where('id', $day->id)->update(['status' => ScheduleOccurrence::DONE, 'done_on' => $today, 'updated_at' => now()]);
            } elseif (isset($open[$due]) && ! in_array($day->status, [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED], true)) {
                DB::table('schedule_occurrences')->where('id', $day->id)->update(['status' => ScheduleEngine::reopenStatus($due, $today), 'done_on' => null, 'updated_at' => now()]);
            }
        }

        // An instalment from before a change of the plan that is open again has no day on this schedule yet.
        $missing = array_filter(array_keys($open), fn (string $due) => ! isset($have[$due]) && $due <= $horizon);

        if ($missing !== [] && $schedule->status === Schedule::ACTIVE) {
            DB::table('schedule_occurrences')->insertOrIgnore(array_map(fn (string $due) => [
                'id' => (string) Str::uuid(), 'business_id' => $schedule->business_id, 'schedule_id' => $schedule->getKey(), 'due_on' => $due,
                'status' => ScheduleEngine::reopenStatus($due, $today), 'created_at' => now(), 'updated_at' => now(),
            ], array_values($missing)));
        }

        ScheduleEngine::refreshNextDue($schedule);
    }

    /** All is paid: the days up to today are done, the ones that were still to come go. */
    public static function complete(InstalmentPlan $plan): void
    {
        $today = InstalmentSettings::today();

        DB::table('schedule_occurrences')->where('schedule_id', $plan->schedule_id)->where('due_on', '<=', $today)->where('status', '!=', ScheduleOccurrence::DONE)
            ->update(['status' => ScheduleOccurrence::DONE, 'done_on' => $today, 'updated_at' => now()]);

        self::stop($plan, Schedule::COMPLETED);
    }

    /** Completed when all is paid, cancelled with the plan or when new terms take its place. */
    public static function stop(InstalmentPlan $plan, string $status): void
    {
        $schedule = $plan->schedule_id ? Schedule::withoutGlobalScope('business')->find($plan->schedule_id) : null;

        if (! $schedule || ! in_array($schedule->status, [Schedule::ACTIVE, Schedule::PAUSED], true)) {
            return;
        }

        $schedule->forceFill(['status' => $status, 'version' => (int) $schedule->version + 1])->save();

        // Days that are not done go, late ones too: they are nobody's work any more.
        DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())->where('status', '!=', ScheduleOccurrence::DONE)->delete();
        ScheduleEngine::refreshNextDue($schedule);
    }
}
