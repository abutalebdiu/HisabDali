<?php

namespace App\Modules\VehicleCosts\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\User;
use App\Modules\Budgets\Support\Months;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M37.05 The tables on paper, in Excel and as CSV, through the one way of every report (ReportExport). Added by hand (batch 24). */
final class VehicleCostReport
{
    public const COSTS = 'transport.vehicle.costs';

    public const PARTS = 'transport.vehicle.parts';

    /** @param list<array{vehicle: Asset, money: array<string, mixed>, kinds: array<string, int>}> $rows @param array<string, int> $sums */
    public static function costs(Business $business, User $user, string $month, array $rows, array $sums, bool $income, string $format): Response
    {
        $c = fn (string $key) => ['key' => $key, 'label' => __('vehicle_costs.columns.'.$key), 'money' => $key !== 'vehicle', 'align' => $key === 'vehicle' ? 'left' : 'right'];
        $keys = ['vehicle', ...VehicleCostSettings::costKinds($sums), 'cost', ...($income ? ['income', 'left'] : [])];
        $row = fn (string $name, array $v) => ['vehicle' => $name] + array_map(Fmt::money(...), array_intersect_key($v, array_flip($keys)));

        return ReportExport::respond($business, $user, ReportRegistry::find(self::COSTS), self::period($month, 1), array_map($c, $keys),
            array_map(fn (array $r) => $row(Vehicles::label($r['vehicle']), $r['kinds'] + [VehicleCostSettings::WEAR => 0, 'cost' => $r['money']['cost'], 'income' => $r['money']['income'], 'left' => $r['money']['income'] - $r['money']['cost']]), $rows),
            $rows === [] ? null : $row(__('vehicle_costs.all_vehicles'), $sums), $format, true, [__('vehicle_costs.month') => Months::label($month)]);
    }

    /** One vehicle: every cost of the days. @param Collection<int, array<string, mixed>> $lines */
    public static function vehicle(Business $business, User $user, Asset $vehicle, ReportPeriod $period, Collection $lines, int $total, string $format): Response
    {
        $c = fn (string $key) => ['key' => $key, 'label' => __('vehicle_costs.columns.'.$key), 'money' => $key === 'sum', 'align' => $key === 'sum' ? 'right' : 'left'];

        return ReportExport::respond($business, $user, ReportRegistry::find(self::COSTS), $period, array_map($c, ['day', 'kind', 'heading', 'said', 'number', 'sum']),
            $lines->map(fn (array $l) => ['day' => Fmt::date($l['day']), 'kind' => __('vehicle_costs.kinds.'.$l['kind']), 'heading' => $l['heading'], 'said' => $l['said'], 'number' => $l['number'], 'sum' => Fmt::money($l['paisa'])])->all(),
            ['day' => __('vehicle_costs.columns.cost'), 'sum' => Fmt::money($total)], $format, true, [__('vehicle_costs.columns.vehicle') => Vehicles::label($vehicle)]);
    }

    /** @param Collection<int, object> $parts @param array<string, string> $filters */
    public static function parts(Business $business, User $user, ReportPeriod $period, Collection $parts, array $filters, string $format): Response
    {
        $c = fn (string $key, bool $money = false, string $align = 'right') => ['key' => $key, 'label' => __('vehicle_costs.columns.'.$key), 'money' => $money, 'align' => $align];

        return ReportExport::respond($business, $user, ReportRegistry::find(self::PARTS), $period, [$c('part', align: 'left'), $c('times'), $c('vehicles'), $c('last', align: 'left'), $c('sum', true)],
            $parts->map(fn (object $p) => ['part' => $p->name, 'times' => Fmt::count($p->times), 'vehicles' => Fmt::count($p->vehicles), 'last' => Fmt::date($p->last_on), 'sum' => Fmt::money($p->paisa)])->all(),
            ['part' => __('vehicle_costs.columns.cost'), 'sum' => Fmt::money((int) $parts->sum('paisa'))], $format, true, $filters);
    }

    /** So many months up to the end of this one, never later than today. */
    public static function period(string $month, int $span): ReportPeriod
    {
        if ($span === 1 && $month === Months::now()) {
            return ReportPeriod::make('this_month');
        }

        return ReportPeriod::make('custom', Months::first(Months::add($month, 1 - $span)), min(Months::last($month), VehicleCostSettings::today()));
    }

    /** "২,৩০০ কিমি" */
    public static function km(float $km): string
    {
        return Display::quantity(round($km)).' '.__('asset_care.kinds.km');
    }
}
