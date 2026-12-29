<?php

namespace App\Modules\EventBookings\Support;

use App\Models\Business;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventHalls\Models\EventHall;
use App\Modules\EventHalls\Models\EventShift;
use App\Modules\EventHalls\Support\Halls;
use App\Modules\EventHalls\Support\Shifts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** M68.01 Which hall is free when: a month at a glance, and the answer to "is the 14th free?". A hold whose last day is over does not count. Reads only, with a fixed number of queries. Added by hand (batch 40). */
final class Calendar
{
    /**
     * @return array{first: CarbonImmutable, days: list<array{day: CarbonImmutable, past: bool, today: bool, shut: ?string, halls: list<array{hall: EventHall, slots: list<array{shift: EventShift, booking: ?EventBooking}>}>, outside: list<EventBooking>}>}
     */
    public static function month(Business $business, string $month, ?EventHall $only = null): array
    {
        $first = CarbonImmutable::parse($month.'-01');
        $last = $first->endOfMonth();
        $shifts = Shifts::all($business);
        $halls = $only === null ? Halls::all($business) : collect([$only]);
        $byDay = self::bookings($business, $first->subDay()->toDateString(), $last->addDay()->toDateString())->groupBy(fn (EventBooking $b) => $b->event_on->toDateString());
        $shut = EventSettings::of($business)['shut'];
        $today = EventBooking::today();
        $days = [];

        for ($day = $first; $day <= $last; $day = $day->addDay()) {
            $key = $day->toDateString();
            $mine = $byDay->get($key) ?? collect();
            $days[] = ['day' => $day, 'past' => $key < $today, 'today' => $key === $today, 'shut' => $shut[$key] ?? null, 'halls' => self::slots($halls, $shifts, $key, $mine->concat($byDay->get($day->subDay()->toDateString()) ?? [])->concat($byDay->get($day->addDay()->toDateString()) ?? [])), 'outside' => $only === null ? $mine->whereNull('hall_id')->values()->all() : []];
        }

        return ['first' => $first, 'days' => $days];
    }

    /**
     * One day: which hall and shift is free, and whether the guests fit.
     *
     * @return array{day: string, shut: ?string, halls: list<array{hall: EventHall, fits: bool, slots: list<array{shift: EventShift, booking: ?EventBooking}>}>, free: int, outside: int, most: ?int}
     */
    public static function free(Business $business, string $day, int $guests = 0): array
    {
        $near = self::bookings($business, CarbonImmutable::parse($day)->subDay()->toDateString(), CarbonImmutable::parse($day)->addDay()->toDateString());
        // Those of the day itself first; a night of the day before may run on into it.
        [$mine, $beside] = $near->partition(fn (EventBooking $b) => $b->event_on->toDateString() === $day);
        $halls = array_map(fn (array $h) => $h + ['fits' => $h['hall']->guests_fit === null || $guests <= $h['hall']->guests_fit], self::slots(Halls::all($business), Shifts::all($business), $day, $mine->concat($beside)));
        $free = array_sum(array_map(fn (array $h) => count(array_filter($h['slots'], fn (array $s) => $s['booking'] === null)), $halls));

        return ['day' => $day, 'shut' => EventSettings::shut($business, $day), 'halls' => $halls, 'free' => $free, 'outside' => $mine->whereNull('hall_id')->count(), 'most' => EventSettings::of($business)['outside_most']];
    }

    /** A free place in few letters, for the links of a month: day, end of the hall's id, end of the shift's id. */
    public static function at(CarbonImmutable $day, EventHall $hall, EventShift $shift): string
    {
        return $day->toDateString().'.'.substr((string) $hall->getKey(), -6).'.'.substr((string) $shift->getKey(), -6);
    }

    /** What at() wrote, or nothing when that hall or shift is not there any more. @return array{day?: string, hall?: string, shift?: string} */
    public static function place(Business $business, string $at): array
    {
        if (preg_match('/^(\d{4}-\d\d-\d\d)\.([0-9a-f]{6})\.([0-9a-f]{6})$/', $at, $m) !== 1) {
            return [];
        }

        [$hall, $shift] = array_map(fn (Collection $all, string $end) => $all->filter(fn ($row) => str_ends_with((string) $row->getKey(), $end)), [Halls::all($business), Shifts::all($business)], [$m[2], $m[3]]);

        return ['day' => $m[1]] + ($hall->count() === 1 ? ['hall' => (string) $hall->first()->getKey()] : []) + ($shift->count() === 1 ? ['shift' => (string) $shift->first()->getKey()] : []);
    }

    /** @return Collection<int, EventBooking> */
    private static function bookings(Business $business, string $from, string $to): Collection
    {
        return Bookings::query($business)->standing()->whereBetween('event_on', [$from, $to])->with(['shift', 'hall', 'operation', 'party'])->orderBy('event_on')->orderBy('created_at')->get();
    }

    /**
     * @param  Collection<int, EventHall>  $halls
     * @param  Collection<int, EventShift>  $shifts
     * @param  Collection<int, EventBooking>  $bookings  of the day, then of the one before and the one after
     * @return list<array{hall: EventHall, slots: list<array{shift: EventShift, booking: ?EventBooking}>}>
     */
    private static function slots(Collection $halls, Collection $shifts, string $day, Collection $bookings): array
    {
        return $halls->map(function (EventHall $hall) use ($shifts, $day, $bookings) {
            $mine = $bookings->where('hall_id', (string) $hall->getKey());

            return ['hall' => $hall, 'slots' => $shifts->map(fn (EventShift $s) => ['shift' => $s, 'booking' => $mine->first(fn (EventBooking $b) => Bookings::fills($b, $s, $day))])->values()->all()];
        })->values()->all();
    }
}
