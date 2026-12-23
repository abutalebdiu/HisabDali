<?php

namespace App\Modules\FuelLogs\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\User;
use App\Modules\Budgets\Support\Months;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\VehicleCosts\Support\VehicleCostReport;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M40.02 The fuel book on paper, in Excel and as CSV, through the one way of every report (ReportExport). Added by hand (batch 25). */
final class FuelReport
{
    public const FILLS = 'transport.fleet.fills';

    public const ROUNDS = 'transport.fleet.rounds';

    public const MONTH = 'transport.fleet.month';

    public const DRIVERS = 'transport.fleet.drivers';

    public const PUMPS = 'transport.fleet.pumps';

    private const MONEY = ['rate', 'sum', 'booked', 'driver_paid', 'open', 'per_km', 'credit', 'owed'];

    private const LEFT = ['day', 'vehicle', 'driver', 'pump', 'kind', 'paid', 'number', 'from', 'to', 'vehicle_kind'];

    /** @param Collection<int, FuelFill> $fills @param array<string, mixed> $sums @param array<string, string> $filters */
    public static function fills(Business $business, User $user, ReportPeriod $period, Collection $fills, array $sums, array $filters, string $format): Response
    {
        return self::send(self::FILLS, $business, $user, $period, ['day', 'vehicle', 'kind', 'qty', 'rate', 'sum', 'km', 'full', 'driver', 'pump', 'paid', 'number'], $fills->map(fn (FuelFill $f) => [
            'day' => Fmt::date($f->filled_on->toDateString()), 'vehicle' => Vehicles::label($f->asset), 'kind' => __('fuel_logs.kinds.'.$f->kind), 'qty' => FuelSettings::qty($f->qty, $f->kind), 'rate' => Fmt::money($f->rate_paisa), 'sum' => Fmt::money($f->amount_paisa),
            'km' => $f->value === null ? '' : Display::quantity($f->value), 'full' => __($f->is_full ? 'fuel_logs.full' : 'fuel_logs.part'), 'driver' => (string) $f->driver?->displayName(), 'pump' => (string) $f->pump(), 'paid' => __('fuel_logs.paid.'.$f->paid_by), 'number' => (string) $f->voucher?->number,
        ])->all(), ['day' => __('fuel_logs.columns.all'), 'qty' => FuelSheets::quantities($sums['qty']), 'sum' => Fmt::money($sums['paisa'])], $format, $filters);
    }

    /** @param list<array<string, mixed>> $rounds */
    public static function rounds(Business $business, User $user, Asset $vehicle, ReportPeriod $period, array $rounds, string $format): Response
    {
        return self::send(self::ROUNDS, $business, $user, $period, ['from', 'to', 'kind', 'km', 'qty', 'per', 'usual', 'sum'], array_map(fn (array $r) => [
            'from' => Fmt::date($r['from']), 'to' => Fmt::date($r['to']), 'kind' => __('fuel_logs.tanks.'.$r['tank']), 'km' => Display::quantity($r['km']), 'qty' => FuelSettings::qty($r['qty'], $r['tank']),
            'per' => $r['mixed'] ? __('fuel_logs.mixed') : FuelSettings::per($r['per'], $r['tank']), 'usual' => $r['base'] === null ? '' : FuelSettings::per($r['base'], $r['tank']), 'sum' => Fmt::money($r['paisa']),
        ], $rounds), null, $format, [__('fuel_logs.fields.asset_id') => Vehicles::label($vehicle)]);
    }

    /** @param list<array<string, mixed>> $rows @param array<string, mixed> $sums */
    public static function month(Business $business, User $user, string $month, array $rows, array $sums, string $format): Response
    {
        $money = fn (array $s) => ['sum' => Fmt::money($s['paisa']), 'booked' => Fmt::money($s['booked']), 'driver_paid' => Fmt::money($s['driver']), 'open' => Fmt::money($s['open']), 'qty' => FuelSheets::quantities($s['qty']), 'count' => Fmt::count($s['count'])];

        return self::send(self::MONTH, $business, $user, VehicleCostReport::period($month, 1), ['vehicle', 'count', 'qty', 'sum', 'booked', 'driver_paid', 'open', 'per', 'per_km'], array_map(fn (array $r) => $money($r['sums']) + [
            'vehicle' => Vehicles::label($r['vehicle']), 'per' => self::pers($r['per']), 'per_km' => $r['per_km'] === null ? '' : Fmt::money($r['per_km']['per_km']),
        ], $rows), ['vehicle' => __('fuel_logs.columns.all')] + $money($sums), $format, [__('fuel_logs.month') => Months::label($month)]);
    }

    /** @param list<array<string, mixed>> $rows */
    public static function drivers(Business $business, User $user, ReportPeriod $period, array $rows, string $format): Response
    {
        return self::send(self::DRIVERS, $business, $user, $period, ['driver', 'vehicle_kind', 'kind', 'count', 'qty', 'sum', 'km', 'per', 'kind_per'], array_map(fn (array $r) => [
            'driver' => $r['driver']?->displayName() ?? __('fuel_logs.no_driver'), 'vehicle_kind' => Vehicles::kindLabel($r['vehicle_kind']), 'kind' => __('fuel_logs.tanks.'.$r['tank']), 'count' => Fmt::count($r['count']), 'qty' => FuelSettings::qty($r['qty'], $r['tank']), 'sum' => Fmt::money($r['paisa']),
            'km' => $r['km'] > 0 ? Display::quantity(round($r['km'])) : '', 'per' => $r['per'] === null ? '' : FuelSettings::per($r['per'], $r['tank']), 'kind_per' => $r['kind_per'] === null ? '' : FuelSettings::per($r['kind_per'], $r['tank']),
        ], $rows), ['driver' => __('fuel_logs.columns.all'), 'count' => Fmt::count(array_sum(array_column($rows, 'count'))), 'sum' => Fmt::money(array_sum(array_column($rows, 'paisa')))], $format);
    }

    /** @param list<array<string, mixed>> $rows */
    public static function pumps(Business $business, User $user, ReportPeriod $period, array $rows, string $format): Response
    {
        return self::send(self::PUMPS, $business, $user, $period, ['pump', 'count', 'qty', 'sum', 'credit', 'owed'], array_map(fn (array $r) => [
            'pump' => $r['name'] ?? __('fuel_logs.no_pump'), 'count' => Fmt::count($r['count']), 'qty' => FuelSheets::quantities($r['qty']), 'sum' => Fmt::money($r['paisa']), 'credit' => Fmt::money($r['credit']), 'owed' => $r['owed'] === null ? '' : Fmt::money($r['owed']),
        ], $rows), ['pump' => __('fuel_logs.columns.all'), 'count' => Fmt::count(array_sum(array_column($rows, 'count'))), 'sum' => Fmt::money(array_sum(array_column($rows, 'paisa'))), 'credit' => Fmt::money(array_sum(array_column($rows, 'credit'))), 'owed' => Fmt::money(array_sum(array_map(intval(...), array_column($rows, 'owed'))))], $format);
    }

    /** "৮.৫ কিমি/লিটার, ২০ কিমি/ঘনমিটার" @param array<string, float> $per by tank */
    public static function pers(array $per): string
    {
        return implode(', ', array_map(fn (string $tank, float $n) => FuelSettings::per($n, $tank), array_keys($per), $per));
    }

    /** @param list<string> $columns @param list<array<string, string>> $rows @param array<string, string>|null $totals @param array<string, string> $filters */
    private static function send(string $key, Business $business, User $user, ReportPeriod $period, array $columns, array $rows, ?array $totals, string $format, array $filters = []): Response
    {
        return ReportExport::respond($business, $user, ReportRegistry::find($key), $period, array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('fuel_logs.columns.'.$c), 'money' => in_array($c, self::MONEY, true), 'align' => in_array($c, self::LEFT, true) ? 'left' : 'right'], $columns),
            $rows, $rows === [] ? null : $totals, $format, true, $filters);
    }
}
