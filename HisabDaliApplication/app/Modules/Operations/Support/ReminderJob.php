<?php

namespace App\Modules\Operations\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\Home\Support\Home;
use App\Modules\HomeSavings\Support\SavingDays;
use App\Modules\Loans\Models\Loan;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Operations\Models\JobRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * M41.03 The morning reminder job (FR-M41.03-05), 07:00 Asia/Dhaka. It finds
 * the open occurrences whose reminder window has started
 * (due_on − remind_before_days ≤ today ≤ due_on + missed_after_days) and
 * tells the people of the business who hold the right for it, in the app and
 * on the phone (Notify, M22.02):
 *
 *  - a loan, a lease, an instalment or a service of an asset (config
 *    operations.schedule.news) has a line of its own: once when its window
 *    opens, once on the day and once when the day has gone by;
 *  - field work and reminders are counted in one line a day
 *    (reminder.tasks_today), which opens the page of today's work;
 *  - quiet types (the daily target of a driver) are nobody's task;
 *  - types of schedule.own_news have a notice of their own (batch 27).
 *
 * notified_at is stamped, so a second run on the same day finds nothing, and
 * Notify keeps each line once by its key. Until batch 21 the job only wrote a
 * line in the log. Added by hand.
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
            ->whereNotIn('s.schedule_type', [...ScheduleLinks::quiet(), ...(array) OperationSettings::get('schedule.own_news')])
            ->where('o.due_on', '>=', $back)
            ->whereRaw('o.due_on - s.remind_before_days <= ?::date', [$today])
            ->where(fn ($q) => $q->whereNull('o.notified_at')->orWhere('o.notified_at', '<', $dayStart))
            ->orderBy('o.business_id')->orderBy('o.due_on')
            ->get(['o.id', 'o.business_id', 'o.schedule_id', 'o.due_on', 's.schedule_type']);

        $byBusiness = $rows->groupBy('business_id');

        foreach ($byBusiness as $businessId => $items) {
            // One business that fails does not hold up the others.
            try {
                self::tell((string) $businessId, $items->all(), $today);
                DB::table('schedule_occurrences')->whereIn('id', $items->pluck('id'))->update(['notified_at' => now()]);
            } catch (\Throwable $e) {
                report($e);
                Log::warning('operations.reminders failed', ['business_id' => $businessId, 'error' => $e->getMessage()]);
            }
        }

        $counts = ['due' => $rows->count(), 'businesses' => $byBusiness->count()];
        $run->forceFill(['status' => JobRun::DONE, 'counts' => $counts, 'finished_at' => now()])->save();

        return $counts;
    }

    /** @param list<object> $items occurrences of one business, earliest first */
    private static function tell(string $businessId, array $items, string $today): void
    {
        $business = Business::query()->find($businessId);

        if ($business === null) {
            return;
        }

        $news = (array) OperationSettings::get('schedule.news');
        $own = array_filter($items, fn (object $o) => isset($news[$o->schedule_type]));
        $tasks = count($items) - count($own);

        if ($tasks > 0) {
            Notify::send($business, null, 'reminder.tasks_today', [
                'title_key' => 'schedules.news.tasks_title', 'body_key' => 'schedules.news.tasks', 'n' => $tasks,
                '_dedupe' => $businessId.':'.$today, '_push_dedupe' => $businessId.':'.$today,
            ], route('panel.tasks.index', absolute: false));
        }

        $schedules = Schedule::withoutGlobalScope('business')->with(['party' => fn ($q) => $q->withoutGlobalScope('business'), 'asset' => fn ($q) => $q->withoutGlobalScope('business')])
            ->whereIn('id', array_column($own, 'schedule_id'))->get()->keyBy(fn (Schedule $s) => (string) $s->getKey());

        foreach ($own as $o) {
            $schedule = $schedules->get((string) $o->schedule_id);
            $due = substr((string) $o->due_on, 0, 10);
            $stage = $due > $today ? 'before' : ($due === $today ? 'today' : 'late');

            if ($schedule === null) {
                continue;
            }

            // Batch 32 (M52.03, M52.04): what a home saves, lends or owes is private, so its notice names nobody, no bank and no sum.
            if (Home::isPrivate($business) && ! in_array($schedule->schedule_type, ['asset_service', 'animal_care'], true)) {
                self::tellHome($business, $schedule, (string) $o->id, $due, $stage, $today);

                continue;
            }

            // Batch 47 (M85.01): the money of a leased pond is told to who may see leases of ponds.
            $type = ScheduleLinks::isFishLease($schedule) ? 'fish.lease_end' : $news[$o->schedule_type];

            Notify::send($business, null, $type, [
                'title_key' => 'schedules.news.'.self::kind($schedule).'_title',
                'body_key' => 'schedules.news.'.self::kind($schedule).'_'.$stage,
                'what' => (string) $schedule->title,
                'who' => (string) ($schedule->party?->name ?? $schedule->asset?->label() ?? ''),
                'amount' => $schedule->amount_paisa === null ? '' : (float) ($schedule->amount_paisa / 100),
                'date' => CarbonImmutable::parse($due),
                '_dedupe' => $o->id.':'.$stage,
                '_push_dedupe' => $businessId.':'.$type.':'.$today,
                '_subject_type' => 'schedule',
                '_subject_id' => (string) $schedule->getKey(),
            ], ScheduleLinks::url($schedule));
        }
    }

    /** The last day of a saving is told more than once before it comes (SavingDays::step). */
    private static function tellHome(Business $business, Schedule $schedule, string $occurrence, string $due, string $stage, string $today): void
    {
        $loan = $schedule->schedule_type === 'loan_due';
        // Batch 33: a mess and a landlord have the common page of loans, so the notice is of the common type, with the same quiet words.
        $type = $loan && Home::is($business) ? 'home.loan_due' : (string) (((array) OperationSettings::get('schedule.news'))[$schedule->schedule_type]);
        $words = 'schedules.news.'.($loan ? 'home_'.self::kind($schedule) : (str_starts_with($schedule->schedule_type, 'home_') ? $schedule->schedule_type : 'home_due'));
        $step = $schedule->schedule_type === 'home_saving_end' && $stage === 'before' ? (string) SavingDays::step((int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($due))) : '';

        Notify::send($business, null, $type, [
            'title_key' => $words.'_title', 'body_key' => $words.'_'.$stage, 'date' => CarbonImmutable::parse($due),
            '_dedupe' => $occurrence.':'.$stage.$step, '_push_dedupe' => $business->getKey().':'.$type.':'.$today,
            '_subject_type' => 'schedule', '_subject_id' => (string) $schedule->getKey(),
        ], ScheduleLinks::url($schedule));
    }

    /** pay (money to give), get (money to come), service. */
    private static function kind(Schedule $schedule): string
    {
        if ($schedule->schedule_type === 'asset_service') {
            return 'service';
        }
        if ($schedule->schedule_type === 'animal_care') {
            return 'care';
        }

        $loan = $schedule->schedule_type === 'loan_due' ? Loan::withoutGlobalScope('business')->where('schedule_id', $schedule->getKey())->first() : null;

        return $loan !== null && ! $loan->isTaken() ? 'get' : 'pay';
    }
}
