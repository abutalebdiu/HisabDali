<?php

namespace App\Modules\Appointments\Support;

use App\Models\Business;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Modules\SalonServices\Support\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** M42.02 A day as the page shows it, visits without a bill, and days off on which something was promised. Reads only. Added by hand (batch 26). */
final class DayBoard
{
    /**
     * Who waits by their turn, who sits in a chair, who comes, who is done and who did not come.
     *
     * @param  Collection<int, Appointment>  $visits
     * @return array{active: Collection<int, Appointment>, waiting: Collection<int, Appointment>, planned: Collection<int, Appointment>, done: Collection<int, Appointment>, off: Collection<int, Appointment>}
     */
    public static function groups(Collection $visits, DayPlan $plan): array
    {
        $in = fn (string ...$states) => $visits->whereIn('state', $states);

        return [
            'active' => $in(Appointment::ACTIVE)->sortBy('began_at')->values(),
            'waiting' => $in(Appointment::WAITING)->sortBy(fn (Appointment $v) => [$plan->turns[(string) $v->getKey()]['from'] ?? PHP_INT_MAX, $v->serial])->values(),
            'planned' => $in(Appointment::PLANNED)->sortBy('starts_at')->values(),
            'done' => $in(Appointment::COMPLETED)->sortByDesc('done_at')->values(),
            'off' => $in(Appointment::NO_SHOW, Appointment::CANCELLED)->sortBy('starts_at')->values(),
        ];
    }

    /**
     * The day as a table: who across the hours, each block with its place in percent.
     *
     * @param  Collection<int, Appointment>  $visits
     * @return array{hours: list<array{at: int, left: float}>, now: ?float, rows: list<array{staff: ?SalonStaff, off: bool, work: list<array{left: float, width: float}>, blocks: list<array{visit: Appointment, left: float, width: float, from: int, to: int, text: string}>}>}|null
     */
    public static function grid(Collection $visits, DayPlan $plan): ?array
    {
        $blocks = [];

        foreach ($visits as $visit) {
            if (in_array($visit->state, [Appointment::NO_SHOW, Appointment::CANCELLED], true)) {
                continue;
            }

            $turn = $plan->turns[(string) $visit->getKey()] ?? null;
            $at = $turn['from'] ?? null;

            foreach ($visit->lines as $i => $line) {
                $from = $at ?? $line->starts_at->getTimestamp();
                $to = $from + $line->minutes * 60;
                $at = $at === null ? null : $to;
                $blocks[$turn['staff'][$i] ?? $line->staff_id ?? ''][] = ['visit' => $visit, 'from' => $from, 'to' => $to, 'text' => (string) $line->service?->label()];
            }
        }

        $times = array_merge(...array_map(fn (string $id) => $plan->hours($id), array_keys($plan->staff)) ?: [[]]);
        $all = array_merge(...array_values($blocks) ?: [[]]);

        if ($times === [] && $all === []) {
            return null;
        }

        $begin = intdiv(min([...array_column($times, 0), ...array_column($all, 'from')]), 3600) * 3600;
        $end = (int) ceil(max([...array_column($times, 1), ...array_column($all, 'to')]) / 3600) * 3600;
        $place = fn (int $t) => round((max($begin, min($end, $t)) - $begin) * 100 / ($end - $begin), 3);
        $row = fn (?SalonStaff $s, string $id) => [
            'staff' => $s, 'off' => $s !== null && $plan->hours($id) === [], 'work' => array_map(fn (array $t) => ['left' => $place($t[0]), 'width' => $place($t[1]) - $place($t[0])], $plan->hours($id)),
            'blocks' => array_map(fn (array $b) => $b + ['left' => $place($b['from']), 'width' => $place($b['to']) - $place($b['from'])], $blocks[$id] ?? []),
        ];
        $rows = array_values(array_map(fn (SalonStaff $s) => $row($s, (string) $s->getKey()), $plan->staff));
        // Somebody who works here no more, with visits of the past.
        $gone = array_diff_key($blocks, $plan->staff);
        $names = $visits->flatMap->lines->pluck('staff')->filter()->keyBy(fn (SalonStaff $s) => (string) $s->getKey());

        foreach (array_keys($gone) as $id) {
            $rows[] = $row($names[$id] ?? null, (string) $id);
        }

        $now = CarbonImmutable::now()->getTimestamp();

        return ['hours' => array_map(fn (int $t) => ['at' => $t, 'left' => $place($t)], range($begin, $end - 3600, 3600)), 'now' => $now > $begin && $now < $end ? $place($now) : null, 'rows' => $rows];
    }

    /** Done in the last days, without a bill and without a word that none is needed. @return Collection<int, Appointment> */
    public static function unbilled(Business $business, int $limit = 50): Collection
    {
        return Visits::query($business)->where('state', Appointment::COMPLETED)->whereNull('salon_bill_id')->whereNull('no_bill')
            ->where('day', '>=', CarbonImmutable::now('Asia/Dhaka')->subDays(VisitWords::limit('unbilled_days'))->toDateString())->orderBy('day')->orderBy('starts_at')->limit($limit)->get();
    }

    /**
     * Promised visits on days when the person does not work (a day off, leave, other hours) or works here no more.
     *
     * @return list<array{visit: Appointment, names: string}>
     */
    public static function clashes(Business $business): array
    {
        $visits = Visits::query($business)->where('state', Appointment::PLANNED)->where('starts_at', '>', now())
            ->where('day', '<=', CarbonImmutable::now('Asia/Dhaka')->addDays(VisitWords::limit('clash_days'))->toDateString())->orderBy('starts_at')->get();

        if ($visits->isEmpty()) {
            return [];
        }

        $staff = Staff::active($business);
        $out = [];

        foreach ($visits->groupBy(fn (Appointment $v) => $v->dayText()) as $day => $of) {
            $times = Staff::timesOf($business, $staff, (string) $day);

            foreach ($of as $visit) {
                $names = $visit->lines->reject(fn ($l) => self::within($visit, $times[(string) $l->staff_id] ?? [], VisitWords::clock($l->starts_at), VisitWords::clock($l->ends_at)))->map(fn ($l) => $l->staff?->name ?? (string) __('appointments.nobody'))->unique()->implode(', ');
                $names !== '' && $out[] = ['visit' => $visit, 'names' => $names];
            }
        }

        return $out;
    }

    /** How many clashes there are, for the line on the day page; looked at every few minutes, because each day costs questions to the database. */
    public static function clashCount(Business $business): int
    {
        return (int) Cache::remember(self::clashKey((string) $business->getKey()), 300, fn () => count(self::clashes($business)));
    }

    /** A booking was moved or called off: look again. */
    public static function forgetClashes(string $businessId): void
    {
        Cache::forget(self::clashKey($businessId));
    }

    private static function clashKey(string $businessId): string
    {
        return 'appointments.clashes.'.$businessId.'.'.VisitWords::today();
    }

    /** In the hours of work; a visit agreed on purpose outside of them is no surprise while the person works that day. @param list<array{from: string, to: string}> $times */
    private static function within(Appointment $visit, array $times, string $from, string $to): bool
    {
        return $times !== [] && ($visit->outside || array_filter($times, fn (array $t) => $t['from'] <= $from && $to <= $t['to']) !== []);
    }

    public static function grace(Business $business): int
    {
        return (int) SalonSettings::of($business)['grace_minutes'];
    }
}
