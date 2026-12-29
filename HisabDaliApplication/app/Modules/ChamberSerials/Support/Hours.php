<?php

namespace App\Modules\ChamberSerials\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\Operations\Support\ScheduleRules;
use App\Modules\TravelReminders\Support\Gather;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M76.01 When the doctor sits: schedules of M41 (type chamber_time, every
 * week on some days). In schedules.attributes:
 *
 *   from, until   "17:00", "21:00"
 *   max           at most how many serials, or null
 *   minutes       for one patient, or null; none is proposed
 *   place         id of the chamber (M76.04, batch 45); not there while the doctor has only one
 *   off           {"2027-01-20": {"why": "...", "moved": {"from", "until"} or null}}
 *
 * The days are worked out here and never stored. Another time from a day on
 * ends the old one and begins a new one. One doctor sits at one place at a
 * time, so two sittings never overlap. Serials that were given already go
 * along with a new time; where there is no sitting any more they stay and are
 * said first. The only writer of these schedules. The way of
 * EduBatches\Support\Lessons. Added by hand (batch 44).
 */
final class Hours
{
    public const TYPE = 'chamber_time';

    // --------------------------------------------------------------- reading

    /** @return Builder<Schedule> */
    public static function query(Business|string $b): Builder
    {
        return Schedule::query()->withoutGlobalScope('business')->where('schedules.business_id', $b instanceof Business ? $b->getKey() : $b)->where('schedule_type', self::TYPE)->where('schedules.status', '!=', Schedule::CANCELLED);
    }

    public static function find(Business $b, ?string $id): ?Schedule
    {
        return $id !== null && Str::isUuid($id) ? self::query($b)->find($id) : null;
    }

    /** Those of one chamber, or of all (null). @return Builder<Schedule> */
    private static function of(Business $b, ?string $place): Builder
    {
        return self::query($b)->when($place !== null, fn (Builder $q) => $q->whereRaw("schedules.attributes->>'place' = ?", [$place]));
    }

    /** At which chamber; null while there is only one. */
    public static function place(Schedule $s): ?string
    {
        return self::more($s)['place'] ?? null;
    }

    /** Sittings that hold on the day or begin later, in the order of the week. @return Collection<int, Schedule> */
    public static function all(Business $b, ?string $day = null, ?string $place = null): Collection
    {
        $day ??= ChamberSettings::today();

        return self::of($b, $place)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $day))->get()
            ->sortBy(fn (Schedule $s) => [(int) array_search(self::weekdays($s)[0] ?? '', ScheduleRules::WEEKDAYS, true), (string) self::more($s)['from'], $s->starts_on->toDateString()])->values();
    }

    /**
     * The sittings of a day by the clock, those that are off with them.
     *
     * @return Collection<int, object{schedule: Schedule, day: string, from: string, until: string, max: ?int, minutes: ?int, off: bool, why: ?string, moved: bool, usual: string, place: ?string}>
     */
    public static function on(Business $b, string $day, ?string $place = null): Collection
    {
        return self::between($b, $day, $day, $place)[$day];
    }

    /** @return array<string, Collection<int, object>> day => its sittings, every day from the first to the last */
    public static function between(Business $b, string $from, string $to, ?string $place = null): array
    {
        $rows = self::of($b, $place)->where('starts_on', '<=', $to)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $from))->get();
        $out = [];

        for ($d = CarbonImmutable::parse($from); ($day = $d->toDateString()) <= $to; $d = $d->addDay()) {
            $out[$day] = $rows->filter(fn (Schedule $s) => self::falls($s, $day))->map(fn (Schedule $s) => self::one($s, $day))->sortBy('from')->values();
        }

        return $out;
    }

    /** Is the day one of the week days of this sitting, between its first and its last day? */
    public static function falls(Schedule $s, string $day): bool
    {
        return $day >= $s->starts_on->toDateString() && ($s->ends_on === null || $day <= $s->ends_on->toDateString()) && in_array(self::weekday($day), self::weekdays($s), true);
    }

    /** @return list<string> sat, sun ... in the order of the week */
    public static function weekdays(Schedule $s): array
    {
        return array_values(array_intersect(ScheduleRules::WEEKDAYS, (array) $s->ruleValue('by_weekday', [])));
    }

    /** @return array<string, mixed> from, until, max, minutes, off */
    public static function more(Schedule $s): array
    {
        return (array) $s->getAttribute('attributes');
    }

    /** Days off and days with another time, from a day on: day => list of sittings. @return array<string, list<object>> */
    public static function changes(Business $b, string $from, ?string $place = null): array
    {
        $out = [];

        foreach (self::of($b, $place)->whereRaw("schedules.attributes->'off' is not null")->get() as $s) {
            foreach (array_keys((array) (self::more($s)['off'] ?? [])) as $day) {
                (string) $day >= $from && self::falls($s, (string) $day) && $out[(string) $day][] = self::one($s, (string) $day);
            }
        }

        ksort($out);

        return $out;
    }

    /** "শনি, সোম, বুধ" */
    public static function daysText(Schedule $s): string
    {
        return implode(', ', array_map(fn (string $d) => __('chamber_hours.weekdays.'.$d), self::weekdays($s)));
    }

    /** "শনি, সোম · বিকাল ৫:০০ থেকে রাত ৯:০০" */
    public static function text(Schedule $s): string
    {
        return self::daysText($s).' · '.self::span((string) self::more($s)['from'], (string) self::more($s)['until']);
    }

    public static function span(string $from, string $until): string
    {
        return (string) __('chamber_hours.span', ['from' => self::clock($from), 'until' => self::clock($until)]);
    }

    /** "বিকাল ৫:০০", "5:00 PM" */
    public static function clock(string $time): string
    {
        return Gather::hour(CarbonImmutable::parse('2027-01-01 '.$time));
    }

    /** "শনিবার, ০২-০১-২০২৭" */
    public static function dayText(string $day): string
    {
        return __('chamber_hours.day_names.'.self::weekday($day)).', '.Display::date(CarbonImmutable::parse($day));
    }

    public static function weekday(string $day): string
    {
        return strtolower(CarbonImmutable::parse($day)->format('D'));
    }

    // --------------------------------------------------------------- writing

    /**
     * A new sitting of every week.
     *
     * @param  array{weekdays: list<string>, from: string, until: string, max?: int|string|null, minutes?: int|string|null, starts_on?: ?string, ends_on?: ?string, place?: ?string}  $data
     *
     * @throws ChamberException which, shut (M76.04), weekdays, times, ends_before, no_day, many, overlap
     */
    public static function write(Business $given, array $data, ?string $userId): Schedule
    {
        return DB::transaction(function () use ($given, $data, $userId) {
            $b = self::lock((string) $given->getKey());
            $row = self::row($data, Places::open($b, $data['place'] ?? null));
            $twin = self::all($b)->first(fn (Schedule $s) => self::rowOf($s) == $row);

            // The very same sitting once more is the same form sent twice.
            if ($twin !== null) {
                return $twin;
            }

            self::all($b)->count() >= ($most = (int) ChamberSettings::get('sittings_max')) && throw self::no('many', ['n' => Display::number($most)]);
            self::check($b, $row, null);
            $s = self::make($b, $row, $userId);
            self::audit('written', $s);

            return $s;
        });
    }

    /**
     * Another time, other days or another most from a day on. Serials that are
     * given for later go along where the new sitting falls on their day; the
     * others are said first ($sure).
     *
     * @param  array<string, mixed>  $data  as write(); starts_on = from which day the new holds
     *
     * @throws ChamberException as write(), over, booked (asks), taken
     */
    public static function change(Schedule $given, array $data, ?string $userId, bool $sure = false): Schedule
    {
        return DB::transaction(function () use ($given, $data, $userId, $sure) {
            [$b, $old] = self::lockOne($given);
            // A sitting stays at its chamber: at another one it is a new sitting.
            $row = self::row($data, self::place($old));

            if (self::rowOf($old) == $row) {
                return $old;
            }

            $day = $row['starts_on'];
            $old->ends_on !== null && $old->ends_on->toDateString() < $day && throw self::no('over', [], 'starts_on');
            self::check($b, $row, $old);
            $fits = fn (string $d) => $d >= $day && in_array(self::weekday($d), $row['weekdays'], true) && ($row['ends_on'] === null || $d <= $row['ends_on']);
            self::askBooked($b, $old, fn (string $d) => $d >= $day && ! $fits($d), $sure);
            $off = array_filter((array) (self::more($old)['off'] ?? []), fn (string $d) => $fits($d), ARRAY_FILTER_USE_KEY);
            self::endOn($old, CarbonImmutable::parse($day)->subDay()->toDateString());
            $new = self::make($b, $row, $userId, $off);

            foreach (Serials::daysOf($b, (string) $old->getKey(), $day) as $d) {
                $fits($d) && Serials::toSitting($b, $old, $new, $d, self::one($new, $d)->from);
            }

            self::audit('changed', $new, ['from' => $day]);

            return $new;
        });
    }

    /** No more sitting after a day. @throws ChamberException over, booked (asks) */
    public static function stop(Schedule $given, string $last, bool $sure = false): Schedule
    {
        return DB::transaction(function () use ($given, $last, $sure) {
            [$b, $s] = self::lockOne($given);
            $s->ends_on !== null && $s->ends_on->toDateString() < $last && throw self::no('over', [], 'last');
            self::askBooked($b, $s, fn (string $d) => $d > $last, $sure);
            self::endOn($s, $last);
            self::audit('stopped', $s, ['last' => $last]);

            return $s;
        });
    }

    /**
     * The doctor does not sit on one day, or at another time of that day
     * ($moved). Serials of the day go along with another time.
     *
     * @param  ?array{from: string, until: string}  $moved
     *
     * @throws ChamberException not_a_day, why, times, overlap, booked (asks), taken
     */
    public static function off(Schedule $given, string $day, ?string $why, ?array $moved = null, bool $sure = false): Schedule
    {
        return DB::transaction(function () use ($given, $day, $why, $moved, $sure) {
            [$b, $s] = self::lockOne($given);
            self::falls($s, $day) || throw self::no('not_a_day', [], 'day');
            $why = mb_substr(Str::squish((string) $why), 0, 60);
            $why === '' && $moved === null && throw self::no('why', [], 'why');

            if ($moved === null) {
                self::askBooked($b, $s, fn (string $d) => $d === $day, $sure);
            } else {
                self::times($moved['from'], $moved['until']);
                self::checkDay($b, $s, $day, $moved);
            }

            self::put($s, [$day => ['why' => $why === '' ? null : $why, 'moved' => $moved === null ? null : ['from' => $moved['from'], 'until' => $moved['until']]]] + (array) (self::more($s)['off'] ?? []));
            $moved === null || Serials::toSitting($b, $s, $s, $day, $moved['from']);
            self::audit($moved === null ? 'off' : 'moved', $s, ['day' => $day]);

            return $s;
        });
    }

    /** Nobody sits on that day at all (at one chamber, or at none of them), or on the days up to $last. @return int days with a sitting @throws ChamberException not_a_day, why, booked (asks) */
    public static function closed(Business $given, string $day, string $last, ?string $why, bool $sure = false, ?string $place = null): int
    {
        return DB::transaction(function () use ($given, $day, $last, $why, $sure, $place) {
            $b = self::lock((string) $given->getKey());
            $all = array_filter(self::between($b, $day, min(max($day, $last), CarbonImmutable::parse($day)->addDays(60)->toDateString()), $place), fn (Collection $list) => $list->isNotEmpty());
            $all === [] && throw self::no('not_a_day', [], 'day');
            $n = Serials::openOn($b, array_keys($all), place: $place);
            $n > 0 && ! $sure && throw self::no('booked', ['n' => Display::number($n)], 'sure', true);

            foreach ($all as $d => $list) {
                $list->each(fn (object $x) => self::off($x->schedule, $d, $why, null, true));
            }

            return count($all);
        });
    }

    /** That day is as every week again. @throws ChamberException overlap, taken */
    public static function offBack(Schedule $given, string $day): Schedule
    {
        return DB::transaction(function () use ($given, $day) {
            [$b, $s] = self::lockOne($given);
            $off = (array) (self::more($s)['off'] ?? []);

            if (isset($off[$day])) {
                $a = self::more($s);
                self::checkDay($b, $s, $day, ['from' => $a['from'], 'until' => $a['until']]);
                unset($off[$day]);
                self::put($s, $off);
                Serials::toSitting($b, $s, $s, $day, (string) $a['from']);
                self::audit('back', $s, ['day' => $day]);
            }

            return $s;
        });
    }

    // --------------------------------------------------------------- inside

    private static function one(Schedule $s, string $day): object
    {
        $a = self::more($s);
        $x = $a['off'][$day] ?? null;
        $time = $x['moved'] ?? $a;

        return (object) ['schedule' => $s, 'day' => $day, 'from' => (string) $time['from'], 'until' => (string) $time['until'], 'max' => isset($a['max']) ? (int) $a['max'] : null, 'minutes' => isset($a['minutes']) ? (int) $a['minutes'] : null,
            'off' => $x !== null && ($x['moved'] ?? null) === null, 'why' => $x['why'] ?? null, 'moved' => ($x['moved'] ?? null) !== null, 'usual' => (string) $a['from'], 'place' => $a['place'] ?? null];
    }

    private static function lock(string $id): Business
    {
        ChamberSettings::lock($id);

        return Business::query()->findOrFail($id);
    }

    /** @return array{0: Business, 1: Schedule} */
    private static function lockOne(Schedule $given): array
    {
        $b = self::lock((string) $given->business_id);

        return [$b, self::query($b)->whereKey($given->getKey())->lockForUpdate()->firstOrFail()];
    }

    /** @param array<string, mixed> $data @return array{weekdays: list<string>, from: string, until: string, max: ?int, minutes: ?int, starts_on: string, ends_on: ?string, place: ?string} */
    private static function row(array $data, ?string $place): array
    {
        $n = fn (string $k, string $most) => blank($data[$k] ?? null) ? null : max(1, min((int) $data[$k], (int) ChamberSettings::get($most)));
        $row = ['weekdays' => array_values(array_intersect(ScheduleRules::WEEKDAYS, (array) ($data['weekdays'] ?? []))), 'from' => (string) ($data['from'] ?? ''), 'until' => (string) ($data['until'] ?? ''), 'max' => $n('max', 'max_max'), 'minutes' => $n('minutes', 'minutes_max'),
            'starts_on' => blank($data['starts_on'] ?? null) ? ChamberSettings::today() : (string) $data['starts_on'], 'ends_on' => blank($data['ends_on'] ?? null) ? null : (string) $data['ends_on'], 'place' => $place];
        $row['weekdays'] !== [] || throw self::no('weekdays', [], 'weekdays');
        self::times($row['from'], $row['until']);
        $row['ends_on'] === null || $row['ends_on'] >= $row['starts_on'] || throw self::no('ends_before', [], 'ends_on');
        self::common($row, $row) || throw self::no('no_day', [], 'ends_on');

        return $row;
    }

    /** @return array<string, mixed> as row() */
    private static function rowOf(Schedule $s): array
    {
        $a = self::more($s);

        return ['weekdays' => self::weekdays($s), 'from' => (string) $a['from'], 'until' => (string) $a['until'], 'max' => $a['max'] ?? null, 'minutes' => $a['minutes'] ?? null, 'starts_on' => $s->starts_on->toDateString(), 'ends_on' => $s->ends_on?->toDateString(), 'place' => $a['place'] ?? null];
    }

    /** @throws ChamberException times */
    private static function times(string $from, string $until): void
    {
        preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $from) === 1 && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $until) === 1 && $from < $until || throw self::no('times', [], 'until');
    }

    /** Against every other sitting of the week, and those with another time on one day. @param array<string, mixed> $row @throws ChamberException overlap */
    private static function check(Business $b, array $row, ?Schedule $old): void
    {
        foreach (self::all($b, $row['starts_on']) as $s) {
            if ($s->getKey() === $old?->getKey()) {
                continue;
            }

            $o = self::rowOf($s);
            self::meets($row, $o) && self::common($row, $o) && throw self::overlap($b, self::text($s), $o['place']);

            foreach ((array) (self::more($s)['off'] ?? []) as $day => $x) {
                ($x['moved'] ?? null) !== null && $day >= $row['starts_on'] && in_array(self::weekday((string) $day), $row['weekdays'], true) && ($row['ends_on'] === null || $day <= $row['ends_on']) && self::meets($row, $x['moved'])
                    && throw self::overlap($b, self::dayText((string) $day).', '.self::span($x['moved']['from'], $x['moved']['until']), $o['place']);
            }
        }
    }

    /** One day against what is there. @param array{from: string, until: string} $time @throws ChamberException overlap */
    private static function checkDay(Business $b, Schedule $s, string $day, array $time): void
    {
        foreach (self::on($b, $day) as $x) {
            ! $x->off && $x->schedule->getKey() !== $s->getKey() && self::meets($time, ['from' => $x->from, 'until' => $x->until]) && throw self::overlap($b, self::dayText($day).', '.self::span($x->from, $x->until), $x->place);
        }
    }

    /** One doctor sits at one place at a time; with several chambers it is said at which one. */
    private static function overlap(Business $b, string $when, ?string $place): ChamberException
    {
        return self::no($place === null ? 'overlap' : 'overlap_at', ['when' => $when, 'place' => (string) Places::name($b, $place)], 'from');
    }

    /** One that begins when the other ends does not meet it. @param array<string, mixed> $a @param array<string, mixed> $b */
    private static function meets(array $a, array $b): bool
    {
        return $a['from'] < $b['until'] && $b['from'] < $a['until'];
    }

    /** Is there a day that both weekly sittings have? @param array<string, mixed> $a @param array<string, mixed> $b */
    private static function common(array $a, array $b): bool
    {
        $days = array_intersect($a['weekdays'], $b['weekdays']);
        $ends = array_filter([$a['ends_on'], $b['ends_on']]);
        $last = $ends === [] ? null : min($ends);

        for ($i = 0, $d = CarbonImmutable::parse(max($a['starts_on'], $b['starts_on'])); $i < 7; $i++, $d = $d->addDay()) {
            if (($last === null || $d->toDateString() <= $last) && in_array(self::weekday($d->toDateString()), $days, true)) {
                return true;
            }
        }

        return false;
    }

    /** Serials of days that lose their sitting are said first. @param callable(string): bool $lost @throws ChamberException booked */
    private static function askBooked(Business $b, Schedule $s, callable $lost, bool $sure): void
    {
        $n = $sure ? 0 : Serials::openOn($b, array_values(array_filter(Serials::daysOf($b, (string) $s->getKey(), ChamberSettings::today()), $lost)), (string) $s->getKey());
        $n > 0 && throw self::no('booked', ['n' => Display::number($n)], 'sure', true);
    }

    /** @param array<string, mixed> $row @param array<string, array<string, mixed>> $off */
    private static function make(Business $b, array $row, ?string $userId, array $off = []): Schedule
    {
        $s = new Schedule;
        $s->forceFill([
            'business_id' => $b->getKey(), 'schedule_type' => self::TYPE, 'title' => __('chamber_hours.sitting', [], 'bn'), 'rule' => ['freq' => 'weekly', 'interval' => 1, 'by_weekday' => $row['weekdays']], 'starts_on' => $row['starts_on'], 'ends_on' => $row['ends_on'],
            'attributes' => ['from' => $row['from'], 'until' => $row['until'], 'max' => $row['max'], 'minutes' => $row['minutes']] + ($row['place'] === null ? [] : ['place' => $row['place']]) + ($off === [] ? [] : ['off' => $off]), 'created_by' => $userId,
        ])->save();

        return $s->refresh();
    }

    /** The last day of a sitting; before its first day it never was. */
    private static function endOn(Schedule $s, string $last): void
    {
        $s->forceFill(($last < $s->starts_on->toDateString() ? ['status' => Schedule::CANCELLED] : ['ends_on' => $last]) + ['version' => (int) $s->version + 1])->save();
    }

    /** @param array<string, mixed> $off */
    private static function put(Schedule $s, array $off): void
    {
        $a = self::more($s);
        ksort($off);
        unset($a['off']);
        $s->forceFill(['attributes' => $a + ($off === [] ? [] : ['off' => $off]), 'version' => (int) $s->version + 1])->save();
    }

    /** @param array<string, mixed> $meta */
    private static function audit(string $what, Schedule $s, array $meta = []): void
    {
        Audit::record('health.chamber.hours.'.$what, $s, summary: __('chamber_hours.audit.'.$what, [], 'bn'), meta: $meta, business: (string) $s->business_id);
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = [], string $field = 'form', bool $asks = false): ChamberException
    {
        return new ChamberException($reason, $values, $field, 'chamber_hours', $asks);
    }
}
