<?php

namespace App\Modules\TravelCosts\Support;

use App\Models\Business;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\TravelCosts\Models\TravelCost;
use App\Modules\TravelPackages\Models\TravelGroup;

/** M44.05 What journeys earned, by group or by package, and the sheet of one group. Reads only. Added by hand (batch 28). */
final class CostReport
{
    public const PROFIT = 'service.travel.package_profit';

    public const GROUP = 'service.travel.group_profit';

    public const BY = ['group', 'package'];

    private const COLUMNS = ['people', 'income', 'kept', 'air', 'more', 'tickets', 'stay', 'other', 'lost', 'extra', 'cost', 'profit', 'each', 'percent', 'left', 'owed'];

    /**
     * Groups by the day of departure; $to null: also all that is still to come. A cancelled group that left nothing behind stays out.
     *
     * @return array{rows: list<array<string, mixed>>, sums: array<string, mixed>, links: list<string>}
     */
    public static function rows(Business $business, string $from, ?string $to, string $by, bool $air): array
    {
        $groups = Profit::groups($business, 'all')->where('departs_on', '>=', $from)->when($to !== null, fn ($q) => $q->where('departs_on', '<=', $to))->get();
        $all = Profit::of($groups, $air);
        $groups = $groups->filter(function (TravelGroup $g) use ($all) {
            $row = $all[(string) $g->getKey()];

            return $g->state !== TravelGroup::CANCELLED || array_filter([$row['cost'], $row['kept'], (int) $row['air'], $row['more'], $row['owed']]) !== [];
        })->values();
        $rows = $by === 'group'
            ? $groups->map(fn (TravelGroup $g) => ['name' => $g->label().($g->state === TravelGroup::CANCELLED ? ' · '.$g->stateLabel() : ''), 'link' => route('panel.travel_costs.show', $g)] + $all[(string) $g->getKey()])
            : $groups->groupBy(fn (TravelGroup $g) => (string) $g->package_id)->map(fn ($of) => ['name' => $of->first()->package->name.' ('.__('travel_costs.report.groups', ['n' => Fmt::count($of->count())]).')', 'link' => route('panel.travel_costs.index', ['show' => 'all', 'package' => $of->first()->package_id])] + Profit::sum($of->map(fn (TravelGroup $g) => $all[(string) $g->getKey()])))->sortByDesc('profit')->values();

        return ['rows' => $rows->all(), 'sums' => ['name' => (string) __('reports.total')] + Profit::sum($rows), 'links' => $rows->pluck('link')->all()];
    }

    /** @return list<array<string, mixed>> */
    public static function columns(string $by, bool $air): array
    {
        $keys = array_values(array_filter(self::COLUMNS, fn (string $k) => $air || $k !== 'air'));

        return [['key' => 'name', 'label' => (string) __('travel_costs.report.by_'.$by)], ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('travel_costs.columns.'.$k), 'align' => 'right'] + (in_array($k, ['people', 'percent'], true) ? ['numeric' => $k === 'people'] : ['money' => true]), $keys)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        $out = ['name' => (string) $row['name'], 'people' => Fmt::count((int) $row['people']), 'percent' => Profit::percent($row) ?? '', 'each' => ($each = Profit::each($row)) === null ? '' : Fmt::money($each)];

        foreach (array_diff(self::COLUMNS, ['people', 'percent', 'each']) as $key) {
            $out[$key] = Fmt::money((int) $row[$key]);
        }

        return $out;
    }

    /**
     * One group on paper: income, costs planned and real, profit.
     *
     * @param  array<string, int|null>  $row  Profit::of()
     * @param  array<string, array{each_paisa: int, fixed_paisa: int}>  $plan
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, string>>, 2: array<string, string>}
     */
    public static function sheet(TravelGroup $group, array $row, array $plan): array
    {
        $word = fn (string $k) => (string) __('travel_costs.columns.'.$k);
        $money = fn (string $k) => ['what' => $word($k), 'planned' => '', 'real' => Fmt::money((int) $row[$k])];
        $rows = [['what' => $word('people'), 'planned' => '', 'real' => Fmt::count((int) $row['people'])], $money('income')];

        foreach (['kept', 'air', 'more'] as $key) {
            (int) $row[$key] !== 0 && $rows[] = $money($key);
        }
        foreach (TravelCost::KINDS as $kind) {
            $rows[] = ['planned' => Fmt::money(self::planned($plan, $kind, (int) $row['people']))] + $money($kind);
        }
        foreach (['lost', 'extra'] as $key) {
            (int) $row[$key] !== 0 && $rows[] = $money($key);
        }

        array_push($rows, ['planned' => Fmt::money((int) $row['planned'])] + $money('cost'), $money('left'), $money('owed'));

        return [
            [['key' => 'what', 'label' => $group->name], ['key' => 'planned', 'label' => (string) __('travel_costs.plan.planned'), 'money' => true, 'align' => 'right'], ['key' => 'real', 'label' => (string) __('travel_costs.plan.real'), 'money' => true, 'align' => 'right']],
            $rows, ['what' => $word('profit'), 'planned' => '', 'real' => Fmt::money((int) $row['profit'])],
        ];
    }

    /** @param array<string, array{each_paisa: int, fixed_paisa: int}> $plan */
    public static function planned(array $plan, string $kind, int $people): int
    {
        return $plan[$kind]['each_paisa'] * $people + $plan[$kind]['fixed_paisa'];
    }
}
