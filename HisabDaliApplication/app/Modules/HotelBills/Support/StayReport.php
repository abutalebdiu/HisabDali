<?php

namespace App\Modules\HotelBills\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M69.04 Bills of guests by the month they came: what it comes to, what is billed, paid and left. Sums are read from the vouchers (StayMoney::figuresOf), so they are those of the books. No names. Reads only. Added by hand (batch 41). */
final class StayReport
{
    public const REPORT = 'service.hotel.bills';

    private const COLS = ['stays', 'rooms', 'charges', 'total', 'billed', 'paid', 'due', 'over', 'kept'];

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, int>, off: int} */
    public static function report(Business $business, ReportPeriod $period): array
    {
        $rows = [];
        $off = 0;

        Stays::query($business)->whereBetween('arrive_on', [$period->from->toDateString(), $period->to->toDateString()])->orderBy('arrive_on')->orderBy('id')->chunk(500, function (Collection $chunk) use ($business, &$rows, &$off) {
            $money = StayMoney::figuresOf($business, $chunk);

            foreach ($chunk as $stay) {
                /** @var HotelStay $stay */
                $m = $money[(string) $stay->getKey()];
                $off += $stay->isOff() ? 1 : 0;

                // One that was called off without any money left says nothing here.
                if ($stay->isOff() && $m['kept'] === 0 && $m['over'] === 0) {
                    continue;
                }

                $key = $stay->arrive_on->format('Y-m');
                $rows[$key] ??= ['name' => Display::digits($stay->arrive_on->format('m-Y'))] + array_fill_keys(self::COLS, 0);
                $rows[$key]['stays'] += $stay->isOff() ? 0 : 1;

                foreach (array_slice(self::COLS, 1) as $c) {
                    $rows[$key][$c] += $m[$c];
                }
            }
        });

        ksort($rows);
        $rows = array_values($rows);
        $sums = $rows === [] ? null : array_combine(self::COLS, array_map(fn (string $c) => array_sum(array_column($rows, $c)), self::COLS));

        return ['rows' => $rows, 'sums' => $sums, 'off' => $off];
    }

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool}> */
    public static function columns(): array
    {
        return [['key' => 'name', 'label' => (string) __('hotel_bills.report.month')], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('hotel_bills.report.cols.'.$c), 'numeric' => true, 'align' => 'right'], self::COLS)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        $out = isset($row['name']) ? ['name' => $row['name']] : [];

        foreach (self::COLS as $c) {
            $out[$c] = $c === 'stays' ? Display::number((int) $row[$c]) : Money::show((int) $row[$c]);
        }

        return $out;
    }

    /** @param array<string, mixed> $entry @param array{rows: list<array<string, mixed>>, sums: ?array<string, int>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns(), array_map(self::cells(...), $report['rows']), $report['sums'] === null ? null : ['name' => __('reports.total')] + self::cells($report['sums']), $format, true);
    }
}
