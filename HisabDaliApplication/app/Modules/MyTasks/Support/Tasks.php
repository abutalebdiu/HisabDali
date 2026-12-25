<?php

namespace App\Modules\MyTasks\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\MyTasks\Models\MyTask;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Operations\Support\ScheduleRules;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M56.03 The only writer of my_tasks. A task done once keeps its day and
 * reminder itself; regular work follows one schedule of M41.03 for as long as
 * it lives, so that its history stays when the days are changed. The schedule
 * stands open in the database, so its title is a neutral word. The change log
 * never says what the task is. Added by hand (batch 34).
 */
final class Tasks
{
    public const FREQS = ['daily', 'weekly', 'monthly', 'yearly'];

    /** Keys a caller may give; what is left out stays as it is (update) or empty (add). */
    private const KEYS = ['title', 'day', 'time', 'remind', 'rule', 'priority', 'words', 'list', 'steps'];

    /**
     * @param  array<string, mixed>  $data  title, day (Y-m-d), time (H:i), words, remind (at|hour|evening), rule (freq, interval, by_weekday), priority, list, steps (list of words), form_key
     *
     * @throws TaskException title, time, rule, too_many
     */
    public static function add(Business $b, array $data, string $userId): MyTask
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['my_tasks.'.$b->getKey()]);
            $key = is_string($data['form_key'] ?? null) && Str::isUuid($data['form_key']) ? strtolower($data['form_key']) : null;

            if ($key !== null && ($same = self::query($b)->where('form_key', $key)->first()) !== null) {
                return $same;
            }

            $most = (int) TaskSettings::get('open_max');
            self::query($b)->open()->count() < $most || throw new TaskException('too_many', values: ['n' => Display::number($most)]);
            $task = new MyTask;
            $task->forceFill(['business_id' => $b->getKey(), 'created_by' => $userId, 'form_key' => $key]);
            self::fill($task, $data);
            $task->save();
            self::schedule($task, $userId);
            self::log('created', $task);

            return $task;
        });
    }

    /** @param array<string, mixed> $data @throws TaskException */
    public static function update(MyTask $task, array $data, string $userId): MyTask
    {
        return self::with($task, function (MyTask $row) use ($data, $userId) {
            $row->isOpen() || throw new TaskException('closed');
            $row->isRegular() && ($data['rule'] ?? null) === null && array_key_exists('rule', $data) && throw new TaskException('stays_regular', 'repeat');
            $was = [$row->rule, $row->day?->toDateString(), $row->time, $row->remind];
            self::fill($row, $data);

            if (! $row->isDirty()) {
                return $row;
            }

            $moved = $was !== [$row->rule, $row->day?->toDateString(), $row->time, $row->remind];
            $row->save();
            $moved && self::schedule($row, $userId);
            self::log('updated', $row);

            return $row;
        });
    }

    /** Done: the task itself, or one day of regular work. A second press changes nothing. */
    public static function done(MyTask $task, ?string $day = null): MyTask
    {
        return self::with($task, function (MyTask $row) use ($day) {
            if ($row->isRegular()) {
                $o = self::occurrence($row, $day);
                $o->isOpen() && ScheduleEngine::markDone($o, TaskSettings::today());
            } elseif ($row->isOpen()) {
                $row->forceFill(['state' => MyTask::DONE, 'closed_at' => now()])->save();
            }

            return $row;
        });
    }

    /** One day of regular work is left out. */
    public static function skip(MyTask $task, ?string $day): MyTask
    {
        return self::with($task, function (MyTask $row) use ($day) {
            $row->isRegular() || throw new TaskException('gone');
            $o = self::occurrence($row, $day);
            $o->isOpen() && ScheduleEngine::skip($o);

            return $row;
        });
    }

    /** "Not done after all": back to the list. Regular work that was stopped starts again from today. */
    public static function reopen(MyTask $task, ?string $day = null, ?string $userId = null): MyTask
    {
        return self::with($task, function (MyTask $row) use ($day, $userId) {
            if ($row->isRegular() && $day !== null) {
                $o = self::occurrence($row, $day);

                if (! $o->isOpen()) {
                    $o->forceFill(['status' => ScheduleEngine::reopenStatus($o->due_on->toDateString()), 'done_on' => null, 'skip_reason' => null])->save();
                    $row->schedule !== null && ScheduleEngine::refreshNextDue($row->schedule);
                }

                return $row;
            }

            if (! $row->isOpen()) {
                $row->forceFill(['state' => MyTask::OPEN, 'closed_at' => null] + self::reminder($row))->save();
                $row->isRegular() && self::schedule($row, $userId);
                self::log('reopened', $row);
            }

            return $row;
        });
    }

    /** To another day: tomorrow, in a week, or a day that is given. Only a task done once. @throws TaskException */
    public static function putOff(MyTask $task, string $to): MyTask
    {
        return self::with($task, function (MyTask $row) use ($to) {
            $row->isOpen() && ! $row->isRegular() || throw new TaskException('gone');
            $today = CarbonImmutable::parse(TaskSettings::today());
            $day = match ($to) {
                'tomorrow' => $today->addDay(),
                'week' => $today->addWeek(),
                default => throw new TaskException('gone'),
            };
            $row->forceFill(['day' => $day->toDateString()]);
            $row->forceFill(self::reminder($row))->save();

            return $row;
        });
    }

    /** Nobody needs it any more; regular work stops, what was ticked stays. */
    public static function drop(MyTask $task): MyTask
    {
        return self::with($task, function (MyTask $row) {
            if ($row->isOpen()) {
                $row->forceFill(['state' => MyTask::DROPPED, 'closed_at' => now()])->save();
                $schedule = $row->schedule;

                if ($schedule !== null && $schedule->status === Schedule::ACTIVE) {
                    $schedule->forceFill(['status' => Schedule::CANCELLED, 'version' => (int) $schedule->version + 1])->save();
                    ScheduleEngine::removePendingFuture($schedule);
                }

                self::log('dropped', $row);
            }

            return $row;
        });
    }

    /** One step ticked, or not any more. */
    public static function step(MyTask $task, int $n, bool $done): MyTask
    {
        return self::with($task, function (MyTask $row) use ($n, $done) {
            $content = $row->content();
            isset($content['steps'][$n]) || throw new TaskException('gone');
            $content['steps'][$n][1] = $done;
            $row->data = self::pack($content);
            $row->save();

            return $row;
        });
    }

    public static function find(Business $b, string $id): ?MyTask
    {
        return Str::isUuid($id) ? self::query($b)->with('schedule')->find($id) : null;
    }

    /** M01.05: the owner's account is deleted and the business closed with it: what the tasks said goes. */
    public static function forget(string $userId): void
    {
        DB::table('my_tasks')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->update(['data_enc' => null]);
    }

    /** What ScheduleRules takes, or null for a task done once. @param array<string, mixed>|null $rule @return ?array<string, mixed> @throws TaskException rule */
    public static function rule(?array $rule): ?array
    {
        if ($rule === null || $rule === []) {
            return null;
        }

        $freq = $rule['freq'] ?? null;
        $every = (int) ($rule['interval'] ?? 1);
        in_array($freq, self::FREQS, true) && $every >= 1 && $every <= (int) TaskSettings::get('every_max') || throw new TaskException('rule', 'repeat');
        $out = ['freq' => $freq, 'interval' => $every];

        if ($freq === 'weekly') {
            $days = array_values(array_intersect(ScheduleRules::WEEKDAYS, (array) ($rule['by_weekday'] ?? [])));
            $days === [] || $out['by_weekday'] = $days;
        }

        return $out;
    }

    // ------------------------------------------------------------------ inside

    /** @param array<string, mixed> $data */
    private static function fill(MyTask $task, array $data): void
    {
        $given = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, array_intersect_key($data, array_flip(self::KEYS)));
        $content = array_replace($task->content(), array_intersect_key($given, array_flip(['title', 'words', 'list'])));
        $content['title'] = Str::squish((string) ($content['title'] ?? ''));
        $content['title'] !== '' || throw new TaskException('title', 'title');
        mb_strlen($content['title']) <= (int) TaskSettings::get('title_max') || throw new TaskException('title_long', 'title', ['n' => Display::number(TaskSettings::get('title_max'))]);

        if (array_key_exists('steps', $given)) {
            // A step that was ticked stays ticked while its words stay the same.
            $ticked = array_column(array_filter((array) $content['steps'], fn ($s) => (bool) ($s[1] ?? false)), 0);
            $steps = array_values(array_filter(array_map(fn ($s) => Str::squish((string) $s), (array) $given['steps']), fn (string $s) => $s !== ''));
            $content['steps'] = array_map(fn (string $s) => [mb_substr($s, 0, 120), in_array($s, $ticked, true)], array_slice($steps, 0, (int) TaskSettings::get('steps_max')));
        }

        $packed = self::pack($content);
        // The same words in a new envelope are no change.
        $packed === $task->data || $task->data = $packed;
        $task->forceFill(array_intersect_key($given, array_flip(['day', 'time', 'remind'])) + (($given['priority'] ?? null) === null ? [] : ['priority' => $given['priority']]));

        if (array_key_exists('rule', $given)) {
            $rule = self::rule($given['rule']);
            $rule == $task->rule || $task->forceFill(['rule' => $rule]);
        }

        $task->time === null || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $task->time) === 1 || throw new TaskException('time', 'time');
        // A time needs a day: the next one that this time is still ahead of.
        if ($task->time !== null && $task->day === null && $task->rule === null) {
            $now = TaskSettings::now();
            $task->day = $task->time > $now->format('H:i') ? $now->toDateString() : $now->addDay()->toDateString();
        }

        if ($task->rule !== null) {
            $task->day ??= TaskSettings::today();
            $first = ScheduleRules::first((array) $task->rule, $task->day->toDateString(), null);
            $first === $task->day->toDateString() || $first === null || $task->day = $first;
        }

        // Without a day there is nothing to be reminded of.
        $task->day === null && $task->remind = null;

        if (! $task->exists || $task->isDirty(['day', 'time', 'remind', 'rule'])) {
            $task->forceFill(self::reminder($task));
        }
    }

    /** @return array<string, mixed> */
    private static function reminder(MyTask $task): array
    {
        $once = $task->rule === null && $task->day !== null ? Moments::ahead($task->day->toDateString(), $task->time, $task->remind, TaskSettings::now()) : null;

        return ['remind_at' => $once?->utc(), 'notified_at' => null, 'remind_from' => $task->rule !== null && $task->remind !== null ? now() : null];
    }

    /** The schedule of regular work follows the row; its days so far stay. */
    private static function schedule(MyTask $task, ?string $userId): void
    {
        if ($task->rule === null) {
            return;
        }

        $schedule = $task->schedule_id === null ? null : Schedule::withoutGlobalScope('business')->find($task->schedule_id);
        $start = $task->day->toDateString();
        $wants = ['rule' => $task->rule, 'starts_on' => $start, 'status' => Schedule::ACTIVE];

        if ($schedule === null) {
            $schedule = new Schedule;
            $schedule->forceFill($wants + ['business_id' => $task->business_id, 'schedule_type' => MyTask::SCHEDULE, 'title' => (string) __('my_tasks.schedule', [], 'bn'), 'remind_before_days' => 0,
                'attributes' => ['my_task_id' => (string) $task->getKey(), 'generate_from' => TaskSettings::today()], 'created_by' => $userId])->save();
            $task->forceFill(['schedule_id' => (string) $schedule->getKey()])->save();
        } elseif ($schedule->status !== Schedule::ACTIVE || $schedule->rule != $task->rule || $schedule->starts_on->toDateString() !== $start) {
            $schedule->forceFill($wants + ['version' => (int) $schedule->version + 1, 'attributes' => ['my_task_id' => (string) $task->getKey(), 'generate_from' => TaskSettings::today()]])->save();
            ScheduleEngine::removePendingFuture($schedule);
        }

        $task->setRelation('schedule', $schedule);
        ScheduleEngine::generate($schedule);
    }

    private static function occurrence(MyTask $task, ?string $day): ScheduleOccurrence
    {
        $o = $day === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1 || $task->schedule_id === null ? null
            : ScheduleOccurrence::withoutGlobalScope('business')->where('schedule_id', $task->schedule_id)->whereRaw('due_on = ?::date', [$day])->lockForUpdate()->first();
        $o !== null || throw new TaskException('gone');

        return $o->setRelation('schedule', $task->schedule);
    }

    /** @template T @param callable(MyTask): T $do @return T */
    private static function with(MyTask $task, callable $do): mixed
    {
        return DB::transaction(fn () => $do(MyTask::query()->withoutGlobalScope('business')->whereKey($task->getKey())->lockForUpdate()->firstOrFail()));
    }

    /** @param array<string, mixed> $content */
    private static function pack(array $content): string
    {
        $content = array_filter($content, fn ($v) => $v !== null && $v !== '' && $v !== []);
        ksort($content);

        return (string) json_encode($content, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function query(Business $b): Builder
    {
        return MyTask::query()->withoutGlobalScope('business')->where('my_tasks.business_id', $b->getKey());
    }

    private static function log(string $what, MyTask $task): void
    {
        Audit::record('home.assistant.task.'.$what, $task, summary: __('my_tasks.audit.'.$what, [], 'bn'), business: (string) $task->business_id);
    }
}
