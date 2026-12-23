<?php

namespace App\Modules\Appointments\Support;

use App\Models\Business;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Modules\SalonServices\Support\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M42.02 One day of a salon as time that is taken and time that is free: who
 * works when, what was promised, who sits in a chair and who waits. Free
 * times, the soonest turn and the "about 20 minutes" of the waiting room all
 * come from here, so they never say different things.
 *
 * What takes time:
 *  - planned: the time that was promised;
 *  - in the chair: from the beginning to the end by the list, and a few
 *    minutes from now when it takes longer;
 *  - waiting: nobody can know, so it is laid out anew each time: first those
 *    who had a time, then by serial number, each at the first gap.
 *
 * Times are seconds (Unix) inside. Reads only; whoever writes a time locks
 * the day first (Visits). Added by hand (batch 26).
 */
final class DayPlan
{
    /** Somebody who is over the time is taken to need so many minutes more. */
    private const MORE = 5;

    /** @var array<string, SalonStaff> by the order of the list */
    public array $staff = [];

    /** @var array<string, list<array{0: int, 1: int}>> when each one works */
    private array $work = [];

    /** @var list<array{staff: ?string, from: int, to: int, visit: string}> */
    public array $blocks = [];

    /** @var array<string, array{from: int, staff: list<?string>, over: bool}> visit id => when the turn of somebody who waits is expected */
    public array $turns = [];

    /** Minutes that are given already. @var array<string, int> */
    private array $load = [];

    private int $chairs;

    private int $now;

    private function __construct(public readonly Business $business, public readonly string $day)
    {
        $this->now = CarbonImmutable::now()->startOfMinute()->getTimestamp();
        $this->chairs = (int) SalonSettings::of($business)['chairs'];

        $staff = Staff::active($business);
        $times = Staff::timesOf($business, $staff, $day);

        foreach ($staff as $one) {
            $this->staff[(string) $one->getKey()] = $one;
            $this->work[(string) $one->getKey()] = array_map(fn (array $t) => [self::at($day, $t['from']), self::at($day, $t['to'])], $times[(string) $one->getKey()] ?? []);
        }
    }

    /** @param Collection<int, Appointment>|null $visits the open ones of the day with their lines, when they are read already */
    public static function of(Business $business, string $day, ?string $exceptId = null, ?Collection $visits = null): self
    {
        $plan = new self($business, $day);
        $visits = ($visits ?? Appointment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('day', $day)->whereIn('state', Appointment::OPEN)->with(['lines.service'])->get())
            ->filter(fn (Appointment $v) => $v->isOpen() && (string) $v->getKey() !== $exceptId);
        $today = $day === VisitWords::today();

        foreach ($visits as $visit) {
            // Somebody who waits is laid out below; on another day nobody waits.
            if ($visit->state === Appointment::WAITING && $today) {
                continue;
            }

            $last = $visit->lines->last();

            foreach ($visit->lines as $line) {
                $to = $line->ends_at->getTimestamp();
                $plan->take($line->staff_id, $line->starts_at->getTimestamp(), $visit->state === Appointment::ACTIVE && $line->is($last) && $today ? max($to, $plan->now + self::MORE * 60) : $to, (string) $visit->getKey());
            }
        }

        if ($today) {
            $waiting = $visits->filter(fn (Appointment $v) => $v->state === Appointment::WAITING);
            [$booked, $queue] = $waiting->partition(fn (Appointment $v) => $v->booked_at !== null);
            $booked->sortBy(fn (Appointment $v) => $v->booked_at->getTimestamp())->concat($queue->sortBy('serial'))->each(fn (Appointment $v) => $plan->turn($v));
        }

        return $plan;
    }

    /** Where somebody who waits is expected to have the turn, and that time taken. */
    private function turn(Appointment $visit): void
    {
        // Somebody who was given away already (a member of the staff who left) may be replaced by anybody.
        $wishes = $visit->lines->map(fn ($l) => ['service' => $l->service, 'minutes' => $l->minutes, 'staff' => $l->any_staff || ! isset($this->staff[(string) $l->staff_id]) ? null : (string) $l->staff_id])->all();
        $from = max($this->now, $visit->booked_at?->getTimestamp() ?? $this->now);
        $chain = $this->soonest($wishes, $from) ?? $this->soonest($wishes, $from, true);

        if ($chain === null) {
            return;
        }

        $this->turns[(string) $visit->getKey()] = ['from' => $chain[0]['from'], 'staff' => array_column($chain, 'staff'), 'over' => array_filter(array_column($chain, 'out')) !== []];

        foreach ($chain as $one) {
            $this->take($one['staff'], $one['from'], $one['to'], (string) $visit->getKey());
        }
    }

    private function take(?string $staffId, int $from, int $to, string $visit): void
    {
        $this->blocks[] = ['staff' => $staffId, 'from' => $from, 'to' => $to, 'visit' => $visit];
        $staffId !== null && $this->load[$staffId] = ($this->load[$staffId] ?? 0) + $to - $from;
    }

    // --------------------------------------------------------------- questions

    /**
     * The services one after the other from this time on, or null when somebody or the chairs are not free.
     *
     * @param  list<array{service: SalonService, minutes: int, staff: ?string, prefer?: ?string}>  $wishes  staff null = anybody who does it
     * @param  bool  $outside  also outside the hours of work
     * @return list<array{staff: string, from: int, to: int, out: bool}>|null
     */
    public function chain(array $wishes, int $from, bool $outside = false): ?array
    {
        $out = [];
        $before = null;

        foreach ($wishes as $wish) {
            $to = $from + $wish['minutes'] * 60;
            $free = array_filter($wish['staff'] !== null ? [$wish['staff']] : $this->able($wish['service']), fn (string $id) => $this->free($id, $from, $to, $outside));

            if ($free === [] || ! $this->chairFree($from, $to)) {
                return null;
            }

            // Anybody: the one it had, the one who has the customer already, else the one with the least to do that day.
            $id = array_values(array_intersect([$wish['prefer'] ?? null, $before], $free))[0] ?? collect($free)->sortBy(fn (string $i) => $this->load[$i] ?? 0)->first();
            $out[] = ['staff' => $id, 'from' => $from, 'to' => $to, 'out' => $outside && ! $this->works($id, $from, $to)];
            [$from, $before] = [$to, $id];
        }

        return $out;
    }

    /** The first time from $from on at which all of it fits. @return list<array{staff: string, from: int, to: int, out: bool}>|null */
    public function soonest(array $wishes, int $from, bool $outside = false): ?array
    {
        $starts = [$from];
        $offset = 0;

        // It can only become free where something ends or somebody's work begins, seen from each of the services.
        foreach ($wishes as $wish) {
            foreach ($this->blocks as $block) {
                $starts[] = $block['to'] - $offset;
            }

            foreach ($outside ? [] : $this->work as $times) {
                foreach ($times as [$begin]) {
                    $starts[] = $begin - $offset;
                }
            }

            $offset += $wish['minutes'] * 60;
        }

        $starts = array_unique(array_filter($starts, fn (int $t) => $t >= $from));
        sort($starts);

        foreach ($starts as $start) {
            if (($chain = $this->chain($wishes, $start, $outside)) !== null) {
                return $chain;
            }
        }

        return null;
    }

    /** Beginnings in steps of the salon at which all of it fits in the hours of work. @return list<int> */
    public function starts(array $wishes): array
    {
        $works = array_merge(...array_values($this->work) ?: [[]]);

        if ($works === []) {
            return [];
        }

        $step = max(5, (int) SalonSettings::of($this->business)['slot_minutes']) * 60;
        $midnight = self::at($this->day, '00:00');
        $first = max(min(array_column($works, 0)), $this->now);
        $out = [];

        for ($t = $midnight + (int) ceil(($first - $midnight) / $step) * $step, $end = max(array_column($works, 1)); $t < $end; $t += $step) {
            $this->chain($wishes, $t) !== null && $out[] = $t;
        }

        return $out;
    }

    /**
     * Why it does not fit: nobody_does, not_working, taken (with a name) or chairs.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    public function why(array $wishes, int $from, bool $outside = false): array
    {
        foreach ($wishes as $wish) {
            $to = $from + $wish['minutes'] * 60;
            $able = $wish['staff'] !== null ? [$wish['staff']] : $this->able($wish['service']);
            $names = ['service' => $wish['service']->label(), 'staff' => $wish['staff'] !== null ? (string) ($this->staff[$wish['staff']]->name ?? '') : '', 'time' => VisitWords::time($from)];

            if ($able === []) {
                return ['nobody_does', $names];
            }

            if (array_filter($able, fn (string $id) => $this->free($id, $from, $to, $outside)) === []) {
                $works = $outside || array_filter($able, fn (string $id) => $this->works($id, $from, $to)) !== [];

                return [($works ? 'taken' : 'not_working').($wish['staff'] === null ? '_all' : ''), $names];
            }

            if (! $this->chairFree($from, $to)) {
                return ['chairs', $names];
            }

            $from = $to;
        }

        return ['taken_all', ['service' => '', 'staff' => '', 'time' => VisitWords::time($from)]];
    }

    /** Works all of this time. */
    public function works(string $staffId, int $from, int $to): bool
    {
        foreach ($this->work[$staffId] ?? [] as [$begin, $end]) {
            if ($begin <= $from && $to <= $end) {
                return true;
            }
        }

        return false;
    }

    /** Hours of work of somebody on this day. @return list<array{0: int, 1: int}> */
    public function hours(string $staffId): array
    {
        return $this->work[$staffId] ?? [];
    }

    public function anybodyWorks(): bool
    {
        return array_filter($this->work) !== [];
    }

    /** Who sits with this person now, besides one visit: its id, or null. */
    public function busyWith(string $staffId, int $at, ?string $exceptId = null): ?string
    {
        foreach ($this->blocks as $block) {
            if ($block['staff'] === $staffId && $block['from'] <= $at && $at < $block['to'] && $block['visit'] !== $exceptId) {
                return $block['visit'];
            }
        }

        return null;
    }

    /** @return list<string> staff ids */
    private function able(SalonService $service): array
    {
        return array_keys(array_filter($this->staff, fn (SalonStaff $s) => Staff::can($s, $service)));
    }

    private function free(string $staffId, int $from, int $to, bool $outside): bool
    {
        if (! isset($this->staff[$staffId]) || (! $outside && ! $this->works($staffId, $from, $to))) {
            return false;
        }

        foreach ($this->blocks as $block) {
            if ($block['staff'] === $staffId && $block['from'] < $to && $from < $block['to']) {
                return false;
            }
        }

        return true;
    }

    /** As many people as chairs: at every moment of this time one is left. */
    private function chairFree(int $from, int $to): bool
    {
        if ($this->chairs === 0) {
            return true;
        }

        $over = array_filter($this->blocks, fn (array $b) => $b['from'] < $to && $from < $b['to']);

        foreach ([$from, ...array_filter(array_column($over, 'from'), fn (int $t) => $t > $from)] as $moment) {
            if (count(array_unique(array_column(array_filter($over, fn (array $b) => $b['from'] <= $moment && $moment < $b['to']), 'visit'))) >= $this->chairs) {
                return false;
            }
        }

        return true;
    }

    /** "10:30" of a day in Dhaka; "24:00" is the end of it. */
    public static function at(string $day, string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return CarbonImmutable::parse($day, 'Asia/Dhaka')->startOfDay()->getTimestamp() + ($h * 60 + $m) * 60;
    }
}
