<?php

namespace App\Modules\ChargingGarage\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Budgets\Support\Months;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\VehicleCosts\Support\VehicleCostReport;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M40.04 The garage on paper, in Excel and as CSV, through the one way of every report (ReportExport). Added by hand (batch 26). */
final class ChargingReport
{
    public const LOGS = 'transport.charging.logs';

    public const MONTH = 'transport.charging.month';

    public const POWER = 'transport.charging.power';

    public const DUES = 'transport.charging.dues';

    private const MONEY = ['amount', 'paid', 'due', 'nights_paisa', 'month_paisa', 'total', 'bill', 'income', 'profit', 'income_unit', 'cost_unit', 'income_charge', 'd_0_30', 'd_31_90', 'd_91_plus', 'owes'];

    private const LEFT = ['day', 'vehicle', 'customer', 'state', 'number', 'vehicles', 'month', 'oldest', 'bill_from'];

    /** @param Collection<int, ChargingLog> $logs @param array<string, int> $sums @param array<string, string> $filters */
    public static function logs(Business $business, User $user, ReportPeriod $period, Collection $logs, array $sums, array $filters, string $format): Response
    {
        return self::send(self::LOGS, $business, $user, $period, ['day', 'vehicle', 'customer', 'state', 'units', 'amount', 'paid', 'due', 'number'], $logs->map(fn (ChargingLog $l) => [
            'day' => Fmt::date($l->night_on->toDateString()), 'vehicle' => $l->vehicle_name, 'customer' => self::who($l), 'state' => __('charging.states.'.$l->state), 'units' => $l->units === null ? '' : Words::units($l->units),
            'amount' => Fmt::money($l->amount_paisa), 'paid' => Fmt::money($l->paidPaisa()), 'due' => Fmt::money($l->duePaisa()), 'number' => (string) $l->voucher?->number,
        ])->all(), ['day' => __('charging.columns.all'), 'units' => Words::milli($sums['units']), 'amount' => Fmt::money($sums['amount']), 'paid' => Fmt::money($sums['paid']), 'due' => Fmt::money($sums['due'])], $format, $filters);
    }

    /** @param list<array<string, mixed>> $rows @param array<string, int> $sums */
    public static function month(Business $business, User $user, string $month, array $rows, array $sums, string $format): Response
    {
        $cells = fn (array $r) => ['charged' => Fmt::count($r['charged']), 'parked' => Fmt::count($r['parked']), 'units' => $r['units'] === 0 ? '' : Words::milli($r['units'])] + array_map(fn (int $p) => Fmt::money($p), array_intersect_key($r, array_flip(['nights_paisa', 'month_paisa', 'total', 'paid', 'due'])));

        return self::send(self::MONTH, $business, $user, VehicleCostReport::period($month, 1), ['customer', 'vehicles', 'charged', 'parked', 'units', 'nights_paisa', 'month_paisa', 'total', 'paid', 'due'],
            array_map(fn (array $r) => ['customer' => self::customer($r), 'vehicles' => $r['vehicles']] + $cells($r), $rows), ['customer' => __('charging.columns.all')] + $cells($sums), $format, [__('charging.month') => Months::label($month)]);
    }

    /** @param list<array<string, mixed>> $rows newest first */
    public static function power(Business $business, User $user, array $rows, string $format): Response
    {
        $unit = fn (?int $milli) => $milli === null ? '' : Words::milli($milli);
        $cash = fn (?int $paisa) => $paisa === null ? '' : Fmt::money($paisa);
        $period = ReportPeriod::make('custom', Months::first($rows[count($rows) - 1]['month']), min(Months::last($rows[0]['month']), ChargingSettings::today()));

        return self::send(self::POWER, $business, $user, $period, ['month', 'units', 'bill', 'bill_from', 'charges', 'sold', 'gap', 'income', 'profit', 'income_unit', 'cost_unit', 'income_charge'], array_map(fn (array $r) => [
            'month' => Months::label($r['month']), 'units' => $unit($r['units']), 'bill' => $cash($r['bill']), 'bill_from' => $r['bill_from'] === null ? '' : __('charging.power.from.'.$r['bill_from']), 'charges' => Fmt::count($r['charges']), 'sold' => $unit($r['sold']), 'gap' => $unit($r['gap']),
            'income' => $cash($r['income']), 'profit' => $cash($r['profit']), 'income_unit' => $cash($r['income_unit']), 'cost_unit' => $cash($r['cost_unit']), 'income_charge' => $cash($r['income_charge']),
        ], $rows), null, $format);
    }

    /** @param list<array<string, mixed>> $rows @param array<string, mixed> $totals */
    public static function dues(Business $business, User $user, array $rows, array $totals, string $format): Response
    {
        $ages = fn (array $of) => collect($of['buckets'])->mapWithKeys(fn (int $p, string $b) => ['d_'.$b => Fmt::money($p)])->all();

        return self::send(self::DUES, $business, $user, ReportPeriod::make('today'), ['customer', 'oldest', 'd_0_30', 'd_31_90', 'd_91_plus', 'owes'], array_map(fn (array $r) => [
            'customer' => $r['party_name'], 'oldest' => Fmt::date($r['oldest']), 'owes' => Fmt::money($r['amount']),
        ] + $ages($r), $rows), ['customer' => __('charging.columns.all'), 'owes' => Fmt::money($totals['amount'])] + $ages($totals), $format);
    }

    public static function who(ChargingLog $log): string
    {
        return $log->bill_by === ChargingLog::OWN ? __('charging_vehicles.own') : ($log->party?->name ?? __('charging.once'));
    }

    /** @param array<string, mixed> $row of MonthSheet */
    public static function customer(array $row): string
    {
        return match ($row['key']) {
            MonthSheet::OWN => __('charging_vehicles.own'),
            MonthSheet::ONCE => __('charging.once'),
            default => (string) $row['party']?->name,
        };
    }

    /** @param list<string> $columns @param list<array<string, string>> $rows @param array<string, string>|null $totals @param array<string, string> $filters */
    private static function send(string $key, Business $business, User $user, ReportPeriod $period, array $columns, array $rows, ?array $totals, string $format, array $filters = []): Response
    {
        return ReportExport::respond($business, $user, ReportRegistry::find($key), $period, array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('charging.columns.'.$c), 'money' => in_array($c, self::MONEY, true), 'align' => in_array($c, self::LEFT, true) ? 'left' : 'right'], $columns),
            $rows, $rows === [] ? null : $totals, $format, true, $filters);
    }
}
