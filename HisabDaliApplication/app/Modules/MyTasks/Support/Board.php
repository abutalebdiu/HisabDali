<?php

namespace App\Modules\MyTasks\Support;

use App\Models\Business;
use App\Models\ScheduleOccurrence;
use App\Modules\MyTasks\Models\MyTask;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M56.03 The to-do list put in order: late, today, coming, without a day,
 * done. A row is one task on one day. Of regular work only the last day that
 * was not ticked counts as late, and of daily work none: yesterday's walk is
 * not asked for again. Reads only. Added by hand (batch 34).
 */
final class Board
{
    /** How far back a day of regular work that was not ticked is still shown. */
    private const BACK = 60;

    /**
     * Open work up to a day. $every false: of regular work only the next day that comes.
     *
     * @return list<array{task: MyTask, day: ?string, time: ?string, title: string, late: bool, important: bool, regular: bool}>
     */
    public static function open(Business $b, string $until, bool $undated = false, bool $every = true): array
    {
        $today = TaskSettings::today();
        $tasks = MyTask::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->open()
            ->where(fn ($q) => $q->whereNotNull('rule')->orWhereRaw('day <= ?::date', [$until])->when($undated, fn ($w) => $w->orWhereNull('day')))->get();
        $days = self::days($tasks->whereNotNull('schedule_id')->pluck('schedule_id')->all(), CarbonImmutable::parse($today)->subDays(self::BACK)->toDateString(), $until);
        $rows = [];

        foreach ($tasks as $task) {
            if (! $task->isRegular()) {
                $day = $task->day?->toDateString();
                $rows[] = self::row($task, $day, $day !== null && $day < $today);

                continue;
            }

            $all = $days[(string) $task->schedule_id] ?? [];
            $past = array_filter($all, fn (string $status, string $d) => $d < $today, ARRAY_FILTER_USE_BOTH);
            $last = array_key_last($past);

            if ($last !== null && self::isOpen($past[$last]) && ($task->rule['freq'] ?? null) !== 'daily' && ! isset($all[$today])) {
                $rows[] = self::row($task, $last, true);
            }

            $daily = $task->rule === ['freq' => 'daily', 'interval' => 1] || $task->rule === ['interval' => 1, 'freq' => 'daily'];

            foreach ($all as $d => $status) {
                // Of daily work the next days say nothing new.
                if ($d < $today || ($daily && $d > $today && isset($all[$today]))) {
                    continue;
                }

                self::isOpen($status) && $rows[] = self::row($task, $d, false);

                if ($d > $today && ! $every) {
                    break;
                }
            }
        }

        usort($rows, fn ($x, $y) => [$x['day'] ?? '9999', $x['time'] ?? '99', $x['important'] ? 0 : 1, (string) $x['task']->created_at] <=> [$y['day'] ?? '9999', $y['time'] ?? '99', $y['important'] ? 0 : 1, (string) $y['task']->created_at]);

        return $rows;
    }

    /**
     * What was done in the last days, the last first: tasks, and regular work ticked today.
     *
     * @return list<array{task: MyTask, day: ?string, on: string, title: string, regular: bool}>
     */
    public static function done(Business $b, int $limit = 50): array
    {
        $since = CarbonImmutable::parse(TaskSettings::today(), 'Asia/Dhaka')->subDays((int) TaskSettings::get('done_days'));
        $rows = MyTask::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereNull('rule')->where('state', MyTask::DONE)->where('closed_at', '>=', $since->utc())
            ->orderByDesc('closed_at')->limit($limit)->get()
            ->map(fn (MyTask $t) => ['task' => $t, 'day' => null, 'on' => $t->closed_at->timezone('Asia/Dhaka')->toDateString(), 'title' => $t->title(), 'regular' => false])->all();
        $ticked = DB::table('schedule_occurrences as o')->join('my_tasks as t', 't.schedule_id', '=', 'o.schedule_id')->where('t.business_id', $b->getKey())->where('t.state', MyTask::OPEN)
            ->where('o.status', ScheduleOccurrence::DONE)->whereRaw('o.done_on = ?::date', [TaskSettings::today()])->orderByDesc('o.updated_at')->limit($limit)->get(['t.id', 'o.due_on']);
        $tasks = MyTask::query()->withoutGlobalScope('business')->whereIn('id', $ticked->pluck('id'))->get()->keyBy(fn (MyTask $t) => (string) $t->getKey());

        return [...$ticked->map(fn (object $o) => ['task' => $tasks[(string) $o->id], 'day' => substr((string) $o->due_on, 0, 10), 'on' => TaskSettings::today(), 'title' => $tasks[(string) $o->id]->title(), 'regular' => true])->all(), ...$rows];
    }

    /** Regular work, and work that was stopped. @return Collection<int, MyTask> */
    public static function regular(Business $b, string $state = MyTask::OPEN): Collection
    {
        return MyTask::query()->withoutGlobalScope('business')->with('schedule')->where('business_id', $b->getKey())->whereNotNull('rule')->where('state', $state)->orderBy('created_at')->get();
    }

    /**
     * How the last days of regular work went, the last day first.
     *
     * @return array{done: int, all: int, days: list<array{day: string, status: string}>}
     */
    public static function history(MyTask $task, ?int $back = null): array
    {
        $today = TaskSettings::today();
        $days = self::days([(string) $task->schedule_id], CarbonImmutable::parse($today)->subDays(($back ?? (int) TaskSettings::get('done_days')) - 1)->toDateString(), $today)[(string) $task->schedule_id] ?? [];
        // Today is not over: it counts only when it is ticked.
        $over = array_filter($days, fn (string $s, string $d) => $d < $today || ! self::isOpen($s), ARRAY_FILTER_USE_BOTH);
        $counts = array_count_values($over);

        return ['done' => $counts[ScheduleOccurrence::DONE] ?? 0, 'all' => count($over) - ($counts[ScheduleOccurrence::SKIPPED] ?? 0),
            'days' => array_reverse(array_map(fn (string $d, string $s) => ['day' => $d, 'status' => self::isOpen($s) ? 'open' : $s], array_keys($days), $days))];
    }

    /** "প্রতি সোম ও বুধবার", "প্রতি মাসের ৫ তারিখে". @param array<string, mixed> $rule */
    public static function ruleWords(array $rule, string $start): string
    {
        $w = fn (string $k, array $v = []) => (string) __('my_tasks.rules.'.$k, $v);
        $every = (int) ($rule['interval'] ?? 1);
        $n = ['n' => Display::number($every)];
        $day = CarbonImmutable::parse($start);

        return match ($rule['freq'] ?? '') {
            'daily' => $w($every === 1 ? 'daily' : 'daily_n', $n),
            'weekly' => $w($every === 1 ? 'weekly' : 'weekly_n', $n + ['days' => implode(', ', array_map(fn (string $d) => (string) __('my_tasks.weekdays.'.$d), $rule['by_weekday'] ?? [strtolower($day->format('D'))]))]),
            'monthly' => $w($every === 1 ? 'monthly' : 'monthly_n', $n + ['day' => Display::number($day->day)]),
            'yearly' => $w($every === 1 ? 'yearly' : 'yearly_n', $n + ['day' => self::dayMonth($day)]),
            default => '',
        };
    }

    /** "আজ", "কাল", "শুক্রবার, ২৬/১২/২০২৬". */
    public static function dayLabel(string $day): string
    {
        $diff = (int) CarbonImmutable::parse(TaskSettings::today())->diffInDays(CarbonImmutable::parse($day), false);
        $name = [-1 => 'yesterday', 0 => 'today', 1 => 'tomorrow'][$diff] ?? null;
        $date = CarbonImmutable::parse($day);

        return $name !== null ? (string) __('my_tasks.when.'.$name) : __('my_tasks.weekdays.'.strtolower($date->format('D'))).', '.Display::date($date);
    }

    /** "বিকাল ৫:৩০", "5:30 pm". */
    public static function timeLabel(?string $time): string
    {
        if ($time === null || preg_match('/^(\d{2}):(\d{2})$/', $time, $m) !== 1) {
            return '';
        }

        $h = (int) $m[1];
        $part = match (true) {
            $h < 4 => 'night', $h < 6 => 'dawn', $h < 12 => 'morning', $h < 15 => 'noon', $h < 18 => 'afternoon', $h < 20 => 'evening', default => 'night',
        };

        return (string) __('my_tasks.clock.'.(app()->getLocale() === 'bn' ? $part : ($h < 12 ? 'am' : 'pm')), ['t' => Display::digits(($h % 12 ?: 12).':'.$m[2])]);
    }

    /** @return array{task: MyTask, day: ?string, time: ?string, title: string, late: bool, important: bool, regular: bool} */
    private static function row(MyTask $task, ?string $day, bool $late): array
    {
        return ['task' => $task, 'day' => $day, 'time' => $task->time, 'title' => $task->title(), 'late' => $late, 'important' => $task->isImportant(), 'regular' => $task->isRegular()];
    }

    private static function isOpen(string $status): bool
    {
        return in_array($status, [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED], true);
    }

    private static function dayMonth(CarbonImmutable $day): string
    {
        return app()->getLocale() === 'bn' ? Display::number($day->day).' '.__('my_tasks.months.'.$day->month) : $day->format('j F');
    }

    /** schedule => day => status, the first day first. @param list<string> $ids @return array<string, array<string, string>> */
    private static function days(array $ids, string $from, string $to): array
    {
        $out = [];

        foreach ($ids === [] ? [] : DB::table('schedule_occurrences')->whereIn('schedule_id', $ids)->whereBetween('due_on', [$from, $to])->orderBy('due_on')->get(['schedule_id', 'due_on', 'status']) as $o) {
            $out[(string) $o->schedule_id][substr((string) $o->due_on, 0, 10)] = (string) $o->status;
        }

        return $out;
    }
}
