<?php

namespace App\Modules\EduBatches\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\Operations\Support\ScheduleRules;
use App\Modules\Parties\Models\Party;
use App\Modules\TravelReminders\Support\Gather;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M74.01 When a batch has its lessons: schedules of M41 (type class_time, every
 * week on some days) that hang on the operation of the batch; party_id is the
 * teacher. In schedules.attributes:
 *
 *   from, until   "17:00", "18:30"
 *   room          in words, or null
 *   off           {"2027-01-20": {"why": "...", "moved": {"day", "from", "until", "room"} or null}}
 *   ended         {"until": "..."|null}: what stood there before the batch was finished or called off
 *
 * The days are worked out here and never stored (schedule.no_days: no list of
 * tasks, no notice). Another time from a day on ends the old one and begins a
 * new one. A day on which the whole centre is closed stands in edu_days_off.
 * The same room or the same teacher at the same time is said first and saved
 * after a yes; one batch twice at a time is refused. The only writer of these
 * schedules; one writer at a time (EduSettings::lock). Added by hand (batch 43).
 */
final class Lessons
{
    public const TYPE = 'class_time';

    // --------------------------------------------------------------- reading

    /** All that count of a business. @return Builder<Schedule> */
    public static function query(Business|string $b): Builder
    {
        return Schedule::query()->withoutGlobalScope('business')->where('schedules.business_id', $b instanceof Business ? $b->getKey() : $b)->where('schedule_type', self::TYPE)->where('schedules.status', '!=', Schedule::CANCELLED);
    }

    public static function find(Business $b, string $id): Schedule
    {
        abort_unless(Str::isUuid($id), 404);

        return self::query($b)->with('party')->findOrFail($id);
    }

    /** The lesson times of one batch that hold on the day or begin later, in the order of the week. @return Collection<int, Schedule> */
    public static function of(EduBatch $batch, ?string $day = null): Collection
    {
        $day ??= self::today();

        return self::query((string) $batch->business_id)->where('operation_id', $batch->operation_id)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $day))->with('party')->get()
            ->sortBy(fn (Schedule $s) => [self::order($s), $s->starts_on->toDateString()])->values();
    }

    /**
     * The lessons of a day by the clock, those that are off or were moved away
     * with them (off = true).
     *
     * @return Collection<int, object{schedule: Schedule, batch: EduBatch, group: \App\Modules\EduStudents\Models\EduGroup, teacher: ?Party, day: string, on: string, room: ?string, from: string, until: string, off: bool, why: ?string, moved_to: ?array<string, ?string>, moved_from: ?string}>
     */
    public static function on(Business $b, string $day, ?string $house = null): Collection
    {
        return self::between($b, $day, $day, null, $house)[$day];
    }

    /** @param ?string $house only of a coaching centre or of a tutor @return array<string, Collection<int, object>> day => its lessons, every day from the first to the last */
    public static function between(Business $b, string $from, string $to, ?EduBatch $only = null, ?string $house = null): array
    {
        $rows = self::query($b)->when($only, fn ($q) => $q->where('operation_id', $only->operation_id))->where('starts_on', '<=', $to)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $from)->orWhereRaw("schedules.attributes->'off' is not null"))->with('party')->get();
        $batches = EduBatch::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('operation_id', $rows->pluck('operation_id')->unique())->when($house !== null, fn ($q) => $q->whereHas('group', fn ($g) => $g->where('house', $house)))->with('group')->get()->keyBy('operation_id');
        $closed = DB::table('edu_days_off')->where('business_id', $b->getKey())->whereBetween('day', [$from, $to])->pluck('why', 'day')->mapWithKeys(fn ($why, $day) => [substr((string) $day, 0, 10) => $why])->all();
        $out = [];

        for ($d = CarbonImmutable::parse($from); $d->toDateString() <= $to; $d = $d->addDay()) {
            $out[$d->toDateString()] = [];
        }

        foreach ($rows as $s) {
            $batch = $batches->get($s->operation_id);

            if ($batch === null) {
                continue;
            }

            $a = self::more($s);
            $one = fn (string $day, string $on, array $time, bool $off, ?string $why, ?array $to = null, ?string $moved = null) => (object) ['schedule' => $s, 'batch' => $batch, 'group' => $batch->group, 'teacher' => $s->party, 'day' => $day, 'on' => $on,
                'room' => $time['room'] ?? null, 'from' => (string) $time['from'], 'until' => (string) $time['until'], 'off' => $off || isset($closed[$on]), 'why' => $off ? $why : ($closed[$on] ?? $why), 'moved_to' => $to, 'moved_from' => $moved];

            foreach (array_keys($out) as $day) {
                if (self::falls($s, $day)) {
                    $x = $a['off'][$day] ?? null;
                    $out[$day][] = $one($day, $day, $a, $x !== null, $x['why'] ?? null, $x['moved'] ?? null);
                }
            }

            foreach ((array) ($a['off'] ?? []) as $day => $x) {
                $m = $x['moved'] ?? null;
                $m !== null && isset($out[$m['day']]) && self::falls($s, (string) $day) && $out[$m['day']][] = $one((string) $day, $m['day'], $m, false, $x['why'] ?? null, null, (string) $day);
            }
        }

        return array_map(fn (array $list) => collect($list)->sortBy(fn (object $l) => [$l->from, $l->until, mb_strtolower($l->group->label()), $l->off ? 1 : 0])->values(), $out);
    }

    /** Is the day one of the week days of this lesson, between its first and its last day? */
    public static function falls(Schedule $s, string $day): bool
    {
        return $day >= $s->starts_on->toDateString() && ($s->ends_on === null || $day <= $s->ends_on->toDateString()) && in_array(self::weekday($day), self::weekdays($s), true);
    }

    /** The next days of one lesson, off ones too. @return list<string> */
    public static function days(Schedule $s, string $from, int $n): array
    {
        $out = [];

        for ($i = 0, $d = CarbonImmutable::parse(max($from, $s->starts_on->toDateString())); $i < $n; $i++) {
            self::falls($s, $d->addDays($i)->toDateString()) && $out[] = $d->addDays($i)->toDateString();
        }

        return $out;
    }

    /** @return list<string> sat, sun ... in the order of the week */
    public static function weekdays(Schedule $s): array
    {
        return array_values(array_intersect(ScheduleRules::WEEKDAYS, (array) $s->ruleValue('by_weekday', [])));
    }

    /** @return array<string, mixed> from, until, room, off, ended */
    public static function more(Schedule $s): array
    {
        return (array) $s->getAttribute('attributes');
    }

    /** Days on which the whole centre is closed, from a day on: day => why. @return array<string, string> */
    public static function closedDays(Business $b, string $from): array
    {
        return DB::table('edu_days_off')->where('business_id', $b->getKey())->where('day', '>=', $from)->orderBy('day')->pluck('why', 'day')->mapWithKeys(fn ($why, $day) => [substr((string) $day, 0, 10) => (string) $why])->all();
    }

    /** Rooms written before, to choose from. @return list<string> */
    public static function rooms(Business $b): array
    {
        return self::query($b)->whereRaw("schedules.attributes->>'room' is not null")->selectRaw("distinct schedules.attributes->>'room' as room")->orderBy('room')->limit((int) BatchSettings::get('rooms_shown'))->pluck('room')->all();
    }

    /** "শনি, সোম, বুধ" */
    public static function daysText(Schedule $s): string
    {
        return implode(', ', array_map(fn (string $d) => __('coaching_batches.weekdays.'.$d), self::weekdays($s)));
    }

    /** "শনি, সোম · বিকাল ৫:০০ থেকে সন্ধ্যা ৬:৩০ · রুম ১"; without the teacher. */
    public static function text(Schedule $s): string
    {
        $a = self::more($s);

        return implode(' · ', array_filter([self::daysText($s), self::span((string) $a['from'], (string) $a['until']), self::roomText($a['room'] ?? null)]));
    }

    public static function roomText(?string $room): ?string
    {
        return blank($room) ? null : (preg_match('/রুম|কক্ষ|ঘর|room|hall|হল/iu', (string) $room) === 1 ? Display::digits((string) $room) : __('coaching_batches.room_n', ['room' => Display::digits((string) $room)]));
    }

    public static function span(string $from, string $until): string
    {
        return __('coaching_batches.span', ['from' => self::clock($from), 'until' => self::clock($until)]);
    }

    /** "বিকাল ৫:০০", "5:00 PM" */
    public static function clock(string $time): string
    {
        return Gather::hour(CarbonImmutable::parse('2027-01-01 '.$time));
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    public static function weekday(string $day): string
    {
        return strtolower(CarbonImmutable::parse($day)->format('D'));
    }

    // --------------------------------------------------------------- writing

    /**
     * A new time of lessons.
     *
     * @param  array{weekdays: list<string>, from: string, until: string, room?: ?string, teacher?: ?string, starts_on: string, ends_on?: ?string}  $data  teacher: a party of Teachers
     *
     * @throws BatchException closed, weekdays, times, ends_before, no_day, teacher, batch_twice, clash (asks)
     */
    public static function write(EduBatch $given, array $data, ?string $userId, bool $same = false): Schedule
    {
        return DB::transaction(function () use ($given, $data, $userId, $same) {
            [$b, $batch] = self::lock($given);
            $row = self::row($b, $batch, $data);
            $there = self::twin($batch, $row);

            if ($there !== null) {
                return $there;
            }

            self::check($b, $batch, $row, null, $same);
            $s = self::make($batch, $row, $userId);
            self::audit('lesson_written', $s, $batch);

            return $s;
        });
    }

    /**
     * Another time, room or teacher from a day on: the old lesson ends the day
     * before and a new one begins. Days off that were written for later stay
     * off where the new one falls on them.
     *
     * @param  array<string, mixed>  $data  as write(); starts_on = from which day the new holds
     *
     * @throws BatchException as write(), over
     */
    public static function change(Schedule $given, array $data, ?string $userId, bool $same = false): Schedule
    {
        return DB::transaction(function () use ($given, $data, $userId, $same) {
            [$b, $batch, $old] = self::lockLesson($given);
            $row = self::row($b, $batch, $data);
            $there = self::twin($batch, $row);

            if ($there !== null) {
                return $there;
            }

            $day = $row['starts_on'];
            $old->ends_on !== null && $old->ends_on->toDateString() < $day && throw new BatchException('over', [], 'starts_on');
            self::check($b, $batch, $row, $old, $same);
            $a = self::more($old);
            $keep = array_filter((array) ($a['off'] ?? []), fn (array $x, string $d) => $d >= $day && in_array(self::weekday($d), $row['weekdays'], true) && ($row['ends_on'] === null || $d <= $row['ends_on']), ARRAY_FILTER_USE_BOTH);
            self::endOn($old, CarbonImmutable::parse($day)->subDay()->toDateString());
            $new = self::make($batch, $row, $userId, $keep);
            self::audit('lesson_changed', $new, $batch, ['from' => $day]);

            return $new;
        });
    }

    /** No more lessons at this time after a day; a lesson that never took place goes altogether. @throws BatchException closed, over */
    public static function stop(Schedule $given, string $last): Schedule
    {
        return DB::transaction(function () use ($given, $last) {
            [, $batch, $s] = self::lockLesson($given);
            $s->ends_on !== null && $s->ends_on->toDateString() < $last && throw new BatchException('over', [], 'last');
            self::endOn($s, $last);
            self::audit('lesson_stopped', $s, $batch, ['last' => $last]);

            return $s;
        });
    }

    /**
     * No lesson on one day, or on another day instead ($moved). The word may
     * be read by everybody who sees the timetable.
     *
     * @param  ?array{day: string, from: string, until: string, room?: ?string}  $moved
     *
     * @throws BatchException not_a_day, why, times, batch_twice, clash (asks)
     */
    public static function off(Schedule $given, string $day, ?string $why, ?array $moved = null, bool $same = false): Schedule
    {
        return DB::transaction(function () use ($given, $day, $why, $moved, $same) {
            [$b, $batch, $s] = self::lockLesson($given);
            self::falls($s, $day) || throw new BatchException('not_a_day', [], 'day');
            $why = self::why($why);

            if ($moved !== null) {
                $moved = ['day' => $moved['day'], 'from' => $moved['from'], 'until' => $moved['until'], 'room' => self::room($moved['room'] ?? null)];
                $moved['from'] < $moved['until'] || throw new BatchException('times', [], 'until');
                self::checkDay($b, $batch, $s, $day, $moved, $same);
            }

            self::put($s, 'off', [$day => ['why' => $why, 'moved' => $moved]] + (array) (self::more($s)['off'] ?? []));
            self::audit($moved === null ? 'lesson_off' : 'lesson_moved', $s, $batch, ['day' => $day] + ($moved === null ? [] : ['to' => $moved['day']]));

            return $s;
        });
    }

    /** That day is as every week again. @throws BatchException batch_twice, clash (asks) */
    public static function offBack(Schedule $given, string $day, bool $same = false): Schedule
    {
        return DB::transaction(function () use ($given, $day, $same) {
            [$b, $batch, $s] = self::lockLesson($given);
            $off = (array) (self::more($s)['off'] ?? []);

            if (isset($off[$day])) {
                $a = self::more($s);
                self::falls($s, $day) && self::checkDay($b, $batch, $s, $day, ['day' => $day, 'from' => $a['from'], 'until' => $a['until'], 'room' => $a['room'] ?? null], $same);
                unset($off[$day]);
                self::put($s, 'off', $off);
                self::audit('lesson_back', $s, $batch, ['day' => $day]);
            }

            return $s;
        });
    }

    /** The whole centre is closed on a day. The same day again changes the word. @throws BatchException why */
    public static function closeDay(Business $b, string $day, ?string $why, ?string $userId): void
    {
        DB::transaction(function () use ($b, $day, $why, $userId) {
            EduSettings::lock($b, Houses::COACHING);
            DB::table('edu_days_off')->upsert([['id' => (string) Str::uuid(), 'business_id' => $b->getKey(), 'day' => $day, 'why' => self::why($why), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]], ['business_id', 'day'], ['why', 'updated_at']);
            Audit::record('education.coaching.batch.day_closed', $b, summary: __('coaching_batches.audit.day_closed', ['day' => Display::date(CarbonImmutable::parse($day))], 'bn'), meta: ['day' => $day], business: $b);
        });
    }

    public static function openDay(Business $b, string $day): void
    {
        DB::transaction(function () use ($b, $day) {
            DB::table('edu_days_off')->where('business_id', $b->getKey())->where('day', $day)->delete() > 0
                && Audit::record('education.coaching.batch.day_opened', $b, summary: __('coaching_batches.audit.day_opened', ['day' => Display::date(CarbonImmutable::parse($day))], 'bn'), meta: ['day' => $day], business: $b);
        });
    }

    /** Called by Batches inside its transaction: the batch is over on a day; what stood there is remembered for a way back. */
    public static function end(EduBatch $batch, string $last): void
    {
        foreach (self::query((string) $batch->business_id)->where('operation_id', $batch->operation_id)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>', $last))->lockForUpdate()->get() as $s) {
            self::put($s, 'ended', ['until' => $s->ends_on?->toDateString()]);
            self::endOn($s, $last);
        }
    }

    /** Called by Batches: the batch goes on, its lessons are as they were. */
    public static function resume(EduBatch $batch): void
    {
        $rows = Schedule::query()->withoutGlobalScope('business')->where('business_id', $batch->business_id)->where('schedule_type', self::TYPE)->where('operation_id', $batch->operation_id)->whereRaw("schedules.attributes->'ended' is not null")->lockForUpdate()->get();

        foreach ($rows as $s) {
            $a = self::more($s);
            $until = $a['ended']['until'] ?? null;
            unset($a['ended']);
            $s->forceFill(['attributes' => $a, 'ends_on' => $until, 'status' => Schedule::ACTIVE, 'version' => (int) $s->version + 1])->save();
        }
    }

    /**
     * Called by Batches: the batch begins on another day. While it is only
     * planned its lessons follow; when it runs there may be none before it.
     *
     * @throws BatchException start_after
     */
    public static function startFrom(EduBatch $batch, string $day): void
    {
        foreach (self::query((string) $batch->business_id)->where('operation_id', $batch->operation_id)->where('starts_on', '<', $day)->orderBy('starts_on')->lockForUpdate()->get() as $s) {
            $batch->isRunning() && throw new BatchException('start_after', ['day' => Display::date($s->starts_on)], 'starts_on');
            $s->forceFill(($s->ends_on !== null && $s->ends_on->toDateString() < $day ? ['status' => Schedule::CANCELLED] : ['starts_on' => $day]) + ['version' => (int) $s->version + 1])->save();
        }
    }

    /** The name of the batch changed. */
    public static function rename(EduBatch $batch): void
    {
        self::query((string) $batch->business_id)->where('operation_id', $batch->operation_id)->get()->each(fn (Schedule $s) => $s->forceFill(['title' => self::title($batch), 'version' => (int) $s->version + 1])->save());
    }

    // --------------------------------------------------------------- inside

    /** @return array{0: Business, 1: EduBatch} @throws BatchException closed */
    private static function lock(EduBatch $given): array
    {
        EduSettings::lock((string) $given->business_id, Batches::house($given));
        $b = Business::query()->findOrFail($given->business_id);
        $batch = EduBatch::query()->withoutGlobalScope('business')->whereKey($given->getKey())->with('group')->lockForUpdate()->firstOrFail();
        $batch->isOpen() || throw new BatchException('closed');

        return [$b, $batch];
    }

    /** @return array{0: Business, 1: EduBatch, 2: Schedule} @throws BatchException closed */
    private static function lockLesson(Schedule $given): array
    {
        [$b, $batch] = self::lock(EduBatch::query()->withoutGlobalScope('business')->where('business_id', $given->business_id)->where('operation_id', $given->operation_id)->firstOrFail());

        return [$b, $batch, self::query($b)->whereKey($given->getKey())->with('party')->lockForUpdate()->firstOrFail()];
    }

    /** @param array<string, mixed> $data @return array{weekdays: list<string>, from: string, until: string, room: ?string, teacher: ?string, starts_on: string, ends_on: ?string} */
    private static function row(Business $b, EduBatch $batch, array $data): array
    {
        $row = [
            'weekdays' => array_values(array_intersect(ScheduleRules::WEEKDAYS, (array) $data['weekdays'])), 'from' => (string) $data['from'], 'until' => (string) $data['until'], 'room' => self::room($data['room'] ?? null),
            'teacher' => blank($data['teacher'] ?? null) ? null : strtolower((string) $data['teacher']), 'starts_on' => (string) $data['starts_on'], 'ends_on' => blank($data['ends_on'] ?? null) ? null : (string) $data['ends_on'],
        ];
        $row['weekdays'] !== [] || throw new BatchException('weekdays', [], 'weekdays');
        $row['from'] < $row['until'] || throw new BatchException('times', [], 'until');
        $row['ends_on'] === null || $row['ends_on'] >= $row['starts_on'] || throw new BatchException('ends_before', [], 'ends_on');
        $row['starts_on'] >= $batch->starts_on->toDateString() || throw new BatchException('before_batch', ['day' => Display::date($batch->starts_on)], 'starts_on');
        $row['teacher'] === null || EduTeacher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $row['teacher'])->exists() || throw new BatchException('teacher', [], 'teacher');
        self::common($row, $row, $row['starts_on']) || throw new BatchException('no_day', [], 'ends_on');

        return $row;
    }

    /** The very same lesson once more is the same form sent twice. @param array<string, mixed> $row */
    private static function twin(EduBatch $batch, array $row): ?Schedule
    {
        return self::query((string) $batch->business_id)->where('operation_id', $batch->operation_id)->where('starts_on', $row['starts_on'])->with('party')->get()->first(fn (Schedule $s) => self::rowOf($s) == $row);
    }

    /** @return array<string, mixed> as row() */
    private static function rowOf(Schedule $s): array
    {
        $a = self::more($s);

        return ['weekdays' => self::weekdays($s), 'from' => (string) $a['from'], 'until' => (string) $a['until'], 'room' => $a['room'] ?? null, 'teacher' => $s->party_id === null ? null : (string) $s->party_id, 'starts_on' => $s->starts_on->toDateString(), 'ends_on' => $s->ends_on?->toDateString()];
    }

    /** Against every other weekly lesson, and against lessons moved to a single day. @param array<string, mixed> $row @throws BatchException batch_twice, clash */
    private static function check(Business $b, EduBatch $batch, array $row, ?Schedule $old, bool $same): void
    {
        $found = [];
        $others = self::query($b)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $row['starts_on'])->orWhereRaw("schedules.attributes->'off' is not null"))->when($row['ends_on'], fn ($q) => $q->where('starts_on', '<=', $row['ends_on']))->with('party')->get();

        foreach ($others as $s) {
            $o = self::rowOf($s);
            // The old one ends before the new one begins.
            if ($s->getKey() !== $old?->getKey() && self::meets($row, $o)) {
                self::common($row, $o, max($row['starts_on'], $o['starts_on'])) && self::said($found, $batch, $row, $s, $o, implode(', ', array_map(fn (string $d) => __('coaching_batches.weekdays.'.$d), array_values(array_intersect($row['weekdays'], $o['weekdays'])))), self::common($row, $o, max($row['starts_on'], $o['starts_on'], self::today())));
            }

            foreach ((array) (self::more($s)['off'] ?? []) as $day => $x) {
                $m = $x['moved'] ?? null;

                if ($m !== null && self::falls($s, (string) $day) && $m['day'] >= max($row['starts_on'], self::today()) && ($row['ends_on'] === null || $m['day'] <= $row['ends_on']) && in_array(self::weekday($m['day']), $row['weekdays'], true) && self::meets($row, $m)
                    && ! ($s->getKey() === $old?->getKey() && $day >= $row['starts_on'])) {
                    self::said($found, $batch, $row, $s, $m + ['teacher' => $o['teacher']], Display::date(CarbonImmutable::parse($m['day'])), true);
                }
            }
        }

        self::ask($found, $same);
    }

    /** One lesson on one day against what is there on that day. @param array{day: string, from: string, until: string, room: ?string} $time */
    private static function checkDay(Business $b, EduBatch $batch, Schedule $s, string $day, array $time, bool $same): void
    {
        $found = [];

        foreach (self::on($b, $time['day']) as $l) {
            if (! $l->off && ! ($l->schedule->getKey() === $s->getKey() && $l->day === $day) && self::meets($time, ['from' => $l->from, 'until' => $l->until])) {
                self::said($found, $batch, $time + ['teacher' => $s->party_id], $l->schedule, ['from' => $l->from, 'until' => $l->until, 'room' => $l->room, 'teacher' => $l->schedule->party_id], Display::date(CarbonImmutable::parse($time['day'])), true);
            }
        }

        self::ask($found, $same);
    }

    /** @param list<string> $found @param array<string, mixed> $a @param array<string, mixed> $o @throws BatchException batch_twice */
    private static function said(array &$found, EduBatch $batch, array $a, Schedule $s, array $o, string $when, bool $ahead): void
    {
        $values = ['when' => $when, 'time' => self::span($o['from'], $o['until'])];
        $s->operation_id === $batch->operation_id && throw new BatchException('batch_twice', $values, 'from');

        if (! $ahead) {
            return;
        }

        $other = EduBatch::query()->withoutGlobalScope('business')->where('operation_id', $s->operation_id)->with('group')->first();
        $name = (string) $other?->name();

        // A tutor is one person: two of his places at a time are said, whatever is written of rooms.
        if ($other !== null && Batches::house($batch) === Houses::TUTOR && Batches::house($other) === Houses::TUTOR) {
            $found[] = __('coaching_batches.clash.tutor', $values + ['batch' => $name]);

            return;
        }

        filled($a['room']) && self::plain($a['room']) === self::plain($o['room'] ?? null) && $found[] = __('coaching_batches.clash.room', $values + ['room' => self::roomText($a['room']), 'batch' => $name]);
        filled($a['teacher']) && (string) $a['teacher'] === (string) $o['teacher'] && $found[] = __('coaching_batches.clash.teacher', $values + ['teacher' => $s->party?->name, 'batch' => $name]);
    }

    /** @param list<string> $found */
    private static function ask(array $found, bool $same): void
    {
        $found === [] || $same || throw new BatchException('clash', ['list' => implode(' ', array_slice(array_values(array_unique($found)), 0, 6))], 'same', true);
    }

    /** Do the hours touch? One that begins when the other ends does not. @param array<string, mixed> $a @param array<string, mixed> $b */
    private static function meets(array $a, array $b): bool
    {
        return $a['from'] < $b['until'] && $b['from'] < $a['until'];
    }

    /** Is there a day, from a day on, that both weekly lessons have? @param array<string, mixed> $a @param array<string, mixed> $b */
    private static function common(array $a, array $b, string $from): bool
    {
        $days = array_intersect($a['weekdays'], $b['weekdays']);
        $last = array_filter([$a['ends_on'], $b['ends_on']]);
        $last = $last === [] ? null : min($last);

        for ($i = 0, $d = CarbonImmutable::parse($from); $i < 7; $i++, $d = $d->addDay()) {
            if ($last !== null && $d->toDateString() > $last) {
                return false;
            }

            if (in_array(self::weekday($d->toDateString()), $days, true)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $row @param array<string, array<string, mixed>> $off */
    private static function make(EduBatch $batch, array $row, ?string $userId, array $off = []): Schedule
    {
        $s = new Schedule;
        $s->forceFill([
            'business_id' => $batch->business_id, 'schedule_type' => self::TYPE, 'title' => self::title($batch), 'operation_id' => $batch->operation_id, 'party_id' => $row['teacher'],
            'rule' => ['freq' => 'weekly', 'interval' => 1, 'by_weekday' => $row['weekdays']], 'starts_on' => $row['starts_on'], 'ends_on' => $row['ends_on'],
            'attributes' => ['from' => $row['from'], 'until' => $row['until'], 'room' => $row['room']] + ($off === [] ? [] : ['off' => $off]), 'created_by' => $userId,
        ])->save();

        return $s->load('party');
    }

    /** The last day of a lesson; before its first day it never was. */
    private static function endOn(Schedule $s, string $last): void
    {
        $s->forceFill(($last < $s->starts_on->toDateString() ? ['status' => Schedule::CANCELLED] : ['ends_on' => $last]) + ['version' => (int) $s->version + 1])->save();
    }

    /** @param array<string, mixed> $value */
    private static function put(Schedule $s, string $key, array $value): void
    {
        $a = self::more($s);
        ksort($value);

        if ($value === [] && $key === 'off') {
            unset($a[$key]);
        } else {
            $a[$key] = $value;
        }

        $s->forceFill(['attributes' => $a, 'version' => (int) $s->version + 1])->save();
    }

    private static function title(EduBatch $batch): string
    {
        return mb_substr($batch->name(), 0, 120);
    }

    private static function room(?string $room): ?string
    {
        $room = mb_substr(Str::squish((string) $room), 0, 40);

        return $room === '' ? null : $room;
    }

    /** "রুম ১", "১" and "1" are one room. */
    private static function plain(?string $room): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/রুম নং|রুম|কক্ষ|room|নং|no\.?/iu', '', mb_strtolower((string) BanglaInput::digits((string) $room)))));
    }

    /** @throws BatchException why */
    private static function why(?string $why): string
    {
        $why = mb_substr(Str::squish((string) $why), 0, 120);

        return mb_strlen($why) >= 2 ? $why : throw new BatchException('why', [], 'why');
    }

    /** Where in the week a lesson stands. */
    private static function order(Schedule $s): string
    {
        return ((string) (array_search(self::weekdays($s)[0] ?? 'fri', ScheduleRules::WEEKDAYS, true))).(self::more($s)['from'] ?? '');
    }

    /** @param array<string, string> $meta */
    private static function audit(string $what, Schedule $s, EduBatch $batch, array $meta = []): void
    {
        Audit::record((Batches::house($batch) === Houses::TUTOR ? 'education.tutor.tuition.' : 'education.coaching.batch.').$what, $batch, summary: (string) Houses::say(Batches::house($batch), 'coaching_batches.audit.'.$what, ['name' => $batch->name()], 'bn'), meta: $meta + ['lesson' => (string) $s->getKey()], business: (string) $s->business_id);
    }
}
