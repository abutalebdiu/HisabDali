<?php

namespace App\Modules\MyTasks\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\MyTasks\Models\MyTask;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M56.03 Tells of a task when its time has come, every five minutes
 * (routes/console.php). The notice does not say what the task is. A row is
 * claimed first (notified_at, only where it is empty), so two runs at once do
 * not tell twice; if telling fails the claim is given back and the next run
 * tries again. What is more than six hours old is left out, and nothing
 * comes at night unless the person chose that time. Added by hand (batch 34).
 */
final class Reminders
{
    /** @return array{tasks: int, notices: int} */
    public static function run(?CarbonImmutable $now = null): array
    {
        $now ??= TaskSettings::now();
        $since = $now->subHours((int) TaskSettings::get('catch_up_hours'));
        $quiet = Moments::quiet($now);
        /** @var array<string, list<array{0: string, 1: string, 2: string}>> $due business => [table, id, moment] */
        $due = [];

        foreach (DB::table('my_tasks')->where('state', MyTask::OPEN)->whereNull('notified_at')->whereNull('rule')
            ->where('remind_at', '<=', $now->utc())->where('remind_at', '>=', $since->utc())->orderBy('remind_at')->get(['id', 'business_id', 'remind_at']) as $row) {
            // Something of the evening waits for the morning; a moment in the night was chosen.
            if ($quiet && ! Moments::quiet(CarbonImmutable::parse($row->remind_at, 'UTC'))) {
                continue;
            }

            $due[(string) $row->business_id][] = ['my_tasks', (string) $row->id, (string) $row->remind_at];
        }

        // Days of regular work: today, tomorrow for the evening before, yesterday for one late in the night.
        foreach (DB::table('schedule_occurrences as o')->join('my_tasks as t', 't.schedule_id', '=', 'o.schedule_id')->join('schedules as s', 's.id', '=', 'o.schedule_id')
            ->where('t.state', MyTask::OPEN)->whereNotNull('t.remind')->where('s.status', Schedule::ACTIVE)->whereNull('o.notified_at')->where('o.status', ScheduleOccurrence::PENDING)
            ->whereBetween('o.due_on', [$now->subDay()->toDateString(), $now->addDay()->toDateString()])->orderBy('o.due_on')
            ->get(['o.id', 'o.business_id', 'o.due_on', 't.time', 't.remind', 't.remind_from']) as $row) {
            $moment = Moments::of(substr((string) $row->due_on, 0, 10), $row->time, $row->remind);

            if ($moment === null || $moment->gt($now) || $moment->lt($since) || ($row->remind_from !== null && $moment->lt(CarbonImmutable::parse($row->remind_from, 'UTC')))
                || ($quiet && ! Moments::quiet($moment))) {
                continue;
            }

            $due[(string) $row->business_id][] = ['schedule_occurrences', (string) $row->id, $moment->toIso8601String()];
        }

        $counts = ['tasks' => 0, 'notices' => 0];

        foreach ($due as $businessId => $rows) {
            // One business that fails does not hold up the others.
            try {
                $n = self::tell((string) $businessId, $rows);
                $counts['tasks'] += $n;
                $counts['notices'] += $n > 0 ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $counts;
    }

    /** @param list<array{0: string, 1: string, 2: string}> $rows */
    private static function tell(string $businessId, array $rows): int
    {
        $mine = array_values(array_filter($rows, fn (array $r) => DB::table($r[0])->where('id', $r[1])->whereNull('notified_at')->update(['notified_at' => now()]) === 1));
        $business = $mine === [] ? null : Business::query()->find($businessId);

        if ($business === null) {
            return 0;
        }

        try {
            Notify::send($business, null, 'my_tasks.due', [
                'title_key' => 'my_tasks.news.title', 'body_key' => count($mine) === 1 ? 'my_tasks.news.one' : 'my_tasks.news.many', 'n' => Display::number(count($mine)),
                '_dedupe' => substr(hash('sha256', $mine[0][1].'|'.$mine[0][2]), 0, 40),
            ], route('panel.my_day.index', absolute: false));
        } catch (Throwable $e) {
            foreach ($mine as [$table, $id]) {
                DB::table($table)->where('id', $id)->update(['notified_at' => null]);
            }

            throw $e;
        }

        return count($mine);
    }
}
