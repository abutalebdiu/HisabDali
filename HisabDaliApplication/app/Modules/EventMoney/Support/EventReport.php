<?php

namespace App\Modules\EventMoney\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M68.03 Events in numbers, by the day of the event: by month, by occasion and by place. Sums are read from the vouchers (EventMoney::figuresOf), so they are those of the books. No names. Reads only. Added by hand (batch 40). */
final class EventReport
{
    public const REPORT = 'service.events.money';

    public const BY = ['month', 'occasion', 'hall'];

    private const COLS = ['events', 'guests', 'booked', 'billed', 'taken', 'kept', 'due'];

    private const COUNTS = ['events', 'guests'];

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, int>, cancelled: int} */
    public static function report(Business $business, ReportPeriod $period, string $by): array
    {
        $rows = [];
        $cancelled = 0;

        Bookings::query($business)->where('state', '!=', EventBooking::HELD)->whereBetween('event_on', [$period->from->toDateString(), $period->to->toDateString()])->with('hall')->orderBy('event_on')->orderBy('id')->chunk(500, function (Collection $chunk) use ($business, $by, &$rows, &$cancelled) {
            $money = EventMoney::figuresOf($business, $chunk);

            foreach ($chunk as $booking) {
                $m = $money[(string) $booking->getKey()];
                $off = $booking->state === EventBooking::CANCELLED;
                $cancelled += $off ? 1 : 0;

                // One that was called off without keeping anything says nothing here.
                if ($off && $m['kept'] === 0) {
                    continue;
                }

                $key = match ($by) {
                    'month' => $booking->event_on->format('Y-m'), 'occasion' => $booking->occasion, default => (string) $booking->hall_id
                };
                $rows[$key] ??= ['name' => self::name($by, $key, $booking)] + array_fill_keys(self::COLS, 0);
                $rows[$key]['events'] += $off ? 0 : 1;
                $rows[$key]['guests'] += $off ? 0 : $booking->guests;
                $rows[$key]['booked'] += $off ? 0 : $booking->total_paisa;
                $rows[$key]['billed'] += $m['billed'];
                // Kept money has its own column.
                $rows[$key]['taken'] += $off ? 0 : $m['paid'];
                $rows[$key]['kept'] += $m['kept'];
                $rows[$key]['due'] += $m['due'];
            }
        });

        $by === 'month' ? ksort($rows) : uasort($rows, fn (array $a, array $b) => $b['events'] <=> $a['events']);
        $rows = array_values($rows);
        $sums = $rows === [] ? null : array_combine(self::COLS, array_map(fn (string $c) => array_sum(array_column($rows, $c)), self::COLS));

        return ['rows' => $rows, 'sums' => $sums, 'cancelled' => $cancelled];
    }

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool}> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('event_money.report.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('event_money.report.cols.'.$c), 'numeric' => true, 'align' => 'right'], self::COLS)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        $out = isset($row['name']) ? ['name' => $row['name']] : [];

        foreach (self::COLS as $c) {
            $out[$c] = in_array($c, self::COUNTS, true) ? Display::number((int) $row[$c]) : Money::show((int) $row[$c]);
        }

        return $out;
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, int>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(self::cells(...), $report['rows']), $report['sums'] === null ? null : ['name' => __('reports.total')] + self::cells($report['sums']), $format, true, [(string) __('event_money.report.by_word') => (string) __('event_money.report.by.'.$by)]);
    }

    private static function name(string $by, string $key, EventBooking $booking): string
    {
        return match ($by) {
            'month' => Display::digits($booking->event_on->format('m-Y')), 'occasion' => $booking->occasionLabel(), default => $key === '' ? (string) __('event_bookings.outside') : (string) $booking->hall?->name
        };
    }
}
