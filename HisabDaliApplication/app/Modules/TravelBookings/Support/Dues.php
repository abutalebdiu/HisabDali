<?php

namespace App\Modules\TravelBookings\Support;

use App\Models\Business;
use App\Modules\Instalments\Support\InstalmentMath;
use App\Modules\Ledger\Support\Money;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Models\TravelDue;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M44.03 The instalments of a booking: how a plan is made, how it is shared
 * out again when the sum changes, and which of them is paid. The only writer
 * of travel_dues. Money comes in any size and pays the oldest first; that is
 * never stored, only worked out from what the ledger says is paid. A row is
 * [due_on, paisa]; the rows of a booking always add up to its sum. The parts
 * are made by the arithmetic of M13.10 (InstalmentMath). Added by hand
 * (batch 27).
 */
final class Dues
{
    /** How the plan is typed: once (all on one day), months (a first sum, then equal parts), own (days and sums). */
    public const KINDS = ['once', 'months', 'own'];

    /**
     * @param  array<string, mixed>  $plan  kind; once: from_on; months: first_paisa (today), times, from_on; own: rows list of {due_on, paisa: ?int}, one sum may be left empty and is then the rest
     * @return list<array{due_on: string, paisa: int}>
     *
     * @throws BookingException dues_first, dues_times, dues_day, dues_rest, dues_sum, dues_many
     */
    public static function plan(int $total, array $plan, ?string $today = null): array
    {
        $today ??= BookingSettings::today();

        if ($total <= 0) {
            return [];
        }

        $rows = match ($plan['kind'] ?? 'once') {
            'months' => self::byMonth($total, (int) ($plan['first_paisa'] ?? 0), (int) ($plan['times'] ?? 0), $plan['from_on'] ?? null, $today),
            'own' => self::typed($total, array_values((array) ($plan['rows'] ?? []))),
            default => [['due_on' => $plan['from_on'] ?? $today, 'paisa' => $total]],
        };

        return self::tidy($rows, $today);
    }

    /** @return list<array{due_on: string, paisa: int}> */
    private static function byMonth(int $total, int $first, int $times, ?string $from, string $today): array
    {
        if ($first < 0 || $first > $total) {
            throw new BookingException('dues_first', ['amount' => Money::show($total)], 'first');
        }

        $rows = $first > 0 ? [['due_on' => $today, 'paisa' => $first]] : [];

        if ($first === $total) {
            return $rows;
        }

        if ($times < 1 || $times > (int) BookingSettings::get('max_dues')) {
            throw new BookingException('dues_times', ['max' => Display::number((int) BookingSettings::get('max_dues'))], 'times');
        }

        $from ??= CarbonImmutable::parse($today)->addMonthNoOverflow()->toDateString();

        // The first sum is for today; what comes monthly begins later.
        if ($first > 0 && $from <= $today) {
            throw new BookingException('dues_from', [], 'from_on');
        }

        $days = InstalmentMath::dates($from, 'monthly', 1, $times);

        foreach (InstalmentMath::equal($total - $first, $times) as $i => $paisa) {
            $rows[] = ['due_on' => $days[$i], 'paisa' => $paisa];
        }

        return $rows;
    }

    /** @param list<array{due_on: ?string, paisa: ?int}> $given @return list<array{due_on: string, paisa: int}> */
    private static function typed(int $total, array $given): array
    {
        $rows = [];
        $rest = null;

        foreach ($given as $i => $row) {
            if (blank($row['due_on'] ?? null) && ($row['paisa'] ?? null) === null) {
                continue;
            }

            if (blank($row['due_on'] ?? null)) {
                throw new BookingException('dues_day', [], 'rows.'.$i.'.due_on');
            }

            if (($row['paisa'] ?? null) === null) {
                if ($rest !== null) {
                    throw new BookingException('dues_rest', [], 'rows.'.$i.'.amount');
                }
                $rest = $i;
            }

            $rows[$i] = ['due_on' => (string) $row['due_on'], 'paisa' => (int) ($row['paisa'] ?? 0)];
        }

        $sum = array_sum(array_column($rows, 'paisa'));

        if ($rest !== null && $sum < $total) {
            $rows[$rest]['paisa'] = $total - $sum;
            $sum = $total;
        } elseif ($rest !== null) {
            unset($rows[$rest]);
        }

        if ($sum !== $total) {
            throw new BookingException('dues_sum', ['sum' => Money::show($sum), 'total' => Money::show($total)], 'rows');
        }

        return array_values($rows);
    }

    /** In order of days, two on one day made one, nothing empty. @param list<array{due_on: string, paisa: int}> $rows @return list<array{due_on: string, paisa: int}> */
    private static function tidy(array $rows, string $today): array
    {
        $byDay = [];

        foreach ($rows as $row) {
            if ($row['paisa'] > 0) {
                $byDay[$row['due_on']] = ($byDay[$row['due_on']] ?? 0) + $row['paisa'];
            }
        }

        ksort($byDay);

        if (count($byDay) > (int) BookingSettings::get('max_dues')) {
            throw new BookingException('dues_many', ['max' => Display::number((int) BookingSettings::get('max_dues'))], 'rows');
        }

        if ($byDay !== [] && array_key_last($byDay) > CarbonImmutable::parse($today)->addDays((int) BookingSettings::get('ahead_days'))->toDateString()) {
            throw new BookingException('dues_far', [], 'rows');
        }

        return array_map(fn (string $day, int $paisa) => ['due_on' => $day, 'paisa' => $paisa], array_keys($byDay), array_values($byDay));
    }

    /**
     * The sum of the booking changed: what was agreed for days gone by and
     * what is paid already stays as it is, and the instalments still ahead
     * share the difference. More with none ahead: one more row, on the last
     * day before the journey (or today). Less than those ahead can carry:
     * the latest ones go first.
     *
     * @param  list<array{due_on: string, paisa: int}>  $rows
     * @return list<array{due_on: string, paisa: int}>
     */
    public static function share(array $rows, int $paid, int $total, string $today, string $departsOn): array
    {
        $change = $total - array_sum(array_column($rows, 'paisa'));

        if ($change === 0) {
            return $rows;
        }

        // What of each row is paid; that part is never touched.
        $floor = [];
        $left = max(0, $paid);

        foreach ($rows as $i => $row) {
            $floor[$i] = min($row['paisa'], $left);
            $left -= $floor[$i];
        }

        $ahead = array_values(array_filter(array_keys($rows), fn (int $i) => $rows[$i]['due_on'] > $today && $floor[$i] < $rows[$i]['paisa']));

        if ($change > 0) {
            if ($ahead === []) {
                $day = max($today, CarbonImmutable::parse($departsOn)->subDay()->toDateString());

                return self::tidy([...$rows, ['due_on' => $day, 'paisa' => $change]], $today);
            }

            foreach (InstalmentMath::equal($change, count($ahead)) as $n => $more) {
                $rows[$ahead[$n]]['paisa'] += $more;
            }

            return self::tidy($rows, $today);
        }

        // Less: first equally from those ahead, then what is over from the last row backwards.
        $off = -$change;

        if ($ahead !== []) {
            foreach (InstalmentMath::equal($off, count($ahead)) as $n => $less) {
                $i = $ahead[$n];
                $can = min($less, $rows[$i]['paisa'] - $floor[$i]);
                $rows[$i]['paisa'] -= $can;
                $off -= $can;
            }
        }

        for ($i = count($rows) - 1; $i >= 0 && $off > 0; $i--) {
            $can = min($off, $rows[$i]['paisa'] - $floor[$i]);
            $rows[$i]['paisa'] -= $can;
            $off -= $can;
        }

        // More is paid than the new sum: the paid rows shrink too, the rest is given back.
        for ($i = count($rows) - 1; $i >= 0 && $off > 0; $i--) {
            $can = min($off, $rows[$i]['paisa']);
            $rows[$i]['paisa'] -= $can;
            $off -= $can;
        }

        return self::tidy($rows, $today);
    }

    /**
     * Which row is paid, the oldest first.
     *
     * @param  iterable<TravelDue>  $dues
     * @return list<array{no: int, due_on: string, paisa: int, paid: int, left: int, state: string}> state: paid, part, late, today, soon, ahead
     */
    public static function states(iterable $dues, int $paid, ?string $today = null): array
    {
        $today ??= BookingSettings::today();
        $soon = CarbonImmutable::parse($today)->addDays((int) BookingSettings::get('due_soon_days'))->toDateString();
        $out = [];

        foreach ($dues as $due) {
            $on = $due->due_on->toDateString();
            $got = max(0, min($due->amount_paisa, $paid));
            $paid -= $got;
            $out[] = ['no' => $due->no, 'due_on' => $on, 'paisa' => $due->amount_paisa, 'paid' => $got, 'left' => $due->amount_paisa - $got, 'state' => match (true) {
                $got >= $due->amount_paisa => 'paid',
                $on < $today => 'late',
                $on === $today => 'today',
                $on <= $soon => 'soon',
                default => 'ahead',
            }];
        }

        return $out;
    }

    /** @param iterable<TravelDue> $dues @return list<array{due_on: string, paisa: int}> */
    public static function rows(iterable $dues): array
    {
        return collect($dues)->map(fn (TravelDue $d) => ['due_on' => $d->due_on->toDateString(), 'paisa' => $d->amount_paisa])->values()->all();
    }

    /** The rows of a booking, all written anew. The caller holds the lock of the booking. @param list<array{due_on: string, paisa: int}> $rows */
    public static function write(TravelBooking $booking, array $rows): void
    {
        if (array_sum(array_column($rows, 'paisa')) !== $booking->total_paisa) {
            throw new BookingException('dues_sum', ['sum' => Money::show((int) array_sum(array_column($rows, 'paisa'))), 'total' => Money::show($booking->total_paisa)], 'rows');
        }

        DB::table('travel_dues')->where('booking_id', $booking->getKey())->delete();

        foreach ($rows as $i => $row) {
            (new TravelDue)->forceFill(['business_id' => $booking->business_id, 'booking_id' => $booking->getKey(), 'no' => $i + 1, 'due_on' => $row['due_on'], 'amount_paisa' => $row['paisa']])->save();
        }

        $booking->unsetRelation('dues');
    }

    /** Another plan for a booking that stands, agreed with the customer. @param array<string, mixed> $plan as plan() @throws BookingException */
    public static function change(TravelBooking $booking, array $plan, string $userId): TravelBooking
    {
        return DB::transaction(function () use ($booking, $plan) {
            $row = Bookings::lock($booking);

            if ($row->state === TravelBooking::CANCELLED) {
                throw new BookingException('state', ['state' => $row->stateLabel()]);
            }

            $before = self::rows($row->dues()->get());
            $after = self::plan($row->total_paisa, $plan);

            if ($before === $after) {
                return $row;
            }

            self::write($row, $after);
            DueSchedule::sync($row);
            Audit::record('service.travel.booking.dues_changed', $row->operation, summary: __('travel_bookings.audit.dues', ['code' => $row->number()], 'bn'),
                changes: ['dues' => [self::text($before), self::text($after)]], business: Business::query()->findOrFail($row->business_id));

            return $row;
        });
    }

    /** "2027-01-23: 50000.00; …" for the change log. @param list<array{due_on: string, paisa: int}> $rows */
    public static function text(array $rows): string
    {
        return implode('; ', array_map(fn (array $r) => $r['due_on'].': '.Money::toTaka($r['paisa']), $rows));
    }

    /** The last instalment is on or after the day of departure: a warning, never a stop. @param list<array{due_on: string}> $rows */
    public static function tooLate(array $rows, string $departsOn): bool
    {
        return $rows !== [] && max(array_column($rows, 'due_on')) > $departsOn;
    }
}
