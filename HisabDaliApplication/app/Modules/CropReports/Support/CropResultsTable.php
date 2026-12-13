<?php

namespace App\Modules\CropReports\Support;

use App\Models\Business;
use App\Modules\Assets\Support\AreaUnits;
use App\Modules\CropCycles\Support\CropSeasons;
use App\Modules\ProfitLoss\Support\ProfitFormat;
use App\Support\Display;

/**
 * M23.01 Display rows of PG-A56 / PG-W19 "ফসলের খরচ ও ফলন" in the report
 * registry's table shape (columns, rows of display strings, totals), so
 * the page and its export show the same thing (FR-M23.01-06). Added by
 * hand. Money columns are marked 'money' and are left out by the shared
 * table and export for users without core.ledger.ledger.view
 * (FR-M08.04-17); this class also never fills them when $money is false.
 */
final class CropResultsTable
{
    /**
     * @param  list<array<string, mixed>>  $cycles  CropResults::cycles()
     * @return array{columns: list<array>, rows: list<array<string, string>>, totals: ?array<string, string>, notes: list<string>, empty: bool, links: array<int, ?string>}
     */
    public static function build(Business $business, array $f, array $cycles, array $units, bool $money, int $notInCycle = 0): array
    {
        if ($f['group_by'] === 'crop_year') {
            return self::byYear($business, $f, $cycles, $units, $money);
        }

        $columns = [
            ['key' => 'name', 'label' => __('crop_reports.group_by.'.$f['group_by']), 'money' => false, 'align' => 'left'],
            ['key' => 'detail', 'label' => __('crop_reports.col.detail_'.$f['group_by']), 'money' => false, 'align' => 'left'],
            ['key' => 'crops', 'label' => __('crop_reports.col.crop'), 'money' => false, 'align' => 'left'],
            ['key' => 'cycles', 'label' => __('crop_reports.col.cycles'), 'money' => false, 'align' => 'right'],
            ['key' => 'area', 'label' => __('crop_reports.col.area'), 'money' => false, 'align' => 'right'],
            ['key' => 'harvest', 'label' => __('crop_reports.col.harvest'), 'money' => false, 'align' => 'right'],
            ['key' => 'yield', 'label' => __('crop_reports.col.yield', ['unit' => $units['area_name']]), 'money' => false, 'align' => 'right'],
            ['key' => 'cost', 'label' => __('crop_reports.col.cost'), 'money' => true, 'align' => 'right'],
            ['key' => 'per_unit', 'label' => __('crop_reports.col.per_unit', ['unit' => self::unitName($units)]), 'money' => true, 'align' => 'right'],
            ['key' => 'sales', 'label' => __('crop_reports.col.sales'), 'money' => true, 'align' => 'right'],
            ['key' => 'profit', 'label' => __('crop_reports.col.profit'), 'money' => true, 'align' => 'right'],
            ['key' => 'mark', 'label' => __('crop_reports.col.mark'), 'money' => false, 'align' => 'left'],
        ];

        $rows = [];
        $links = [];
        $notes = [];
        $overPlot = false;

        foreach (CropResults::group($cycles, $f['group_by']) as $group) {
            $sum = $group['sum'];
            $row = self::row($business, $sum, $units, $money, $group['label'], $group['sub']);

            if ($f['group_by'] === 'plot' && $sum['asset_area'] !== null && $sum['area'] > $sum['asset_area']) {
                $row['area'] .= ' *';
                $overPlot = true;
            }

            $rows[] = $row;
            $links[count($rows) - 1] = $group['cycle_id'] ? route('panel.crop_cycles.show', $group['cycle_id']) : null;

            // FR-M23.01-02 / -03: several crops open into one sub-row per crop.
            if (! $sum['one_crop'] || $f['group_by'] === 'season') {
                foreach ($sum['crops'] as $crop) {
                    $rows[] = self::cropRow($business, $crop, $units, $money, '↳ '.$crop['name']);
                    $links[count($rows) - 1] = null;
                }
            }
        }

        $all = CropResults::sum($cycles);
        $totals = $cycles === [] ? null : self::row($business, $all, $units, $money, __('crop_reports.total'), '');

        if ($cycles !== [] && ! $all['one_crop']) {
            foreach ($all['crops'] as $crop) {
                $rows[] = self::cropRow($business, $crop, $units, $money, __('crop_reports.total_of', ['crop' => $crop['name']]));
                $links[count($rows) - 1] = null;
            }
        }

        if ($overPlot) {
            $notes[] = '* '.__('crop_reports.msg.area_over_plot');
        }

        $notes = array_merge($notes, self::commonNotes($cycles, $units, $money, $notInCycle, ! $all['final']));

        return ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'notes' => $notes, 'empty' => $cycles === [], 'links' => $links];
    }

    /** FR-M23.01-04: crop × crop year. */
    private static function byYear(Business $business, array $f, array $cycles, array $units, bool $money): array
    {
        $years = $f['years'];
        sort($years);
        $columns = [['key' => 'crop', 'label' => __('crop_reports.col.crop'), 'money' => false, 'align' => 'left']];

        foreach ($years as $y) {
            $label = CropSeasons::yearLabel($y);
            $columns[] = ['key' => "y{$y}_area", 'label' => $label.' · '.__('crop_reports.col.area'), 'money' => false, 'align' => 'right'];
            $columns[] = ['key' => "y{$y}_harvest", 'label' => $label.' · '.__('crop_reports.col.harvest'), 'money' => false, 'align' => 'right'];
            $columns[] = ['key' => "y{$y}_yield", 'label' => $label.' · '.__('crop_reports.col.yield', ['unit' => $units['area_name']]), 'money' => false, 'align' => 'right'];
            $columns[] = ['key' => "y{$y}_per_unit", 'label' => $label.' · '.__('crop_reports.col.per_unit', ['unit' => self::unitName($units)]), 'money' => true, 'align' => 'right'];
            $columns[] = ['key' => "y{$y}_profit", 'label' => $label.' · '.__('crop_reports.col.profit'), 'money' => true, 'align' => 'right'];
        }

        $rows = [];
        $notes = [];
        $missing = [];

        foreach (CropResults::byYear($cycles, $years) as $crop) {
            $row = ['crop' => $crop['name']];

            foreach ($years as $y) {
                $sum = $crop['by_year'][$y];

                if ($sum === null) {
                    foreach (['area', 'harvest', 'yield', 'per_unit', 'profit'] as $k) {
                        $row["y{$y}_{$k}"] = '—';
                    }

                    continue;
                }

                $one = $sum['crops'][0];
                $row["y{$y}_area"] = self::area($business, $sum);
                $row["y{$y}_harvest"] = self::qty($one['h'], $units);
                $row["y{$y}_yield"] = self::optQty(CropResults::yieldPerArea($one['h'], $one['area'], $units['factor6']), $units);

                if ($money) {
                    $row["y{$y}_per_unit"] = self::optMoney(CropResults::costPerUnit($one['c'], $one['h'], $units['display_milli']));
                    $row["y{$y}_profit"] = ProfitFormat::money($sum['profit']);
                }
            }

            $rows[] = $row;
        }

        $present = array_unique(array_map(fn ($c) => (int) $c['crop_year'], $cycles));
        foreach ($years as $y) {
            if (! in_array($y, $present, true)) {
                $missing[] = __('crop_reports.msg.no_year_data', ['year' => CropSeasons::yearLabel($y)]);
            }
        }

        $notes = array_merge($missing, self::commonNotes($cycles, $units, $money, 0, ! CropResults::sum($cycles)['final']));

        return ['columns' => $columns, 'rows' => $rows, 'totals' => null, 'notes' => $notes, 'empty' => $cycles === [], 'links' => []];
    }

    /** One display row from a sum block. */
    private static function row(Business $business, array $sum, array $units, bool $money, string $name, string $detail): array
    {
        $row = [
            'name' => $name,
            'detail' => $detail,
            'crops' => implode(', ', array_column($sum['crops'], 'name')),
            'cycles' => Display::number($sum['cycles']),
            'area' => self::area($business, $sum),
            'harvest' => __('crop_reports.msg.many_crops'),
            'yield' => '',
            'mark' => $sum['final'] ? __('crop_reports.mark.final') : __('crop_reports.mark.running'),
        ];

        if ($sum['one_crop']) {
            $one = $sum['crops'][0];
            $row['harvest'] = self::qty($one['h'], $units);
            $row['yield'] = self::optQty(CropResults::yieldPerArea($one['h'], $one['area'], $units['factor6']), $units);
        }

        if ($money) {
            $row['cost'] = ProfitFormat::money($sum['c']);
            $row['per_unit'] = $sum['one_crop'] ? self::optMoney(CropResults::costPerUnit($sum['crops'][0]['c'], $sum['crops'][0]['h'], $units['display_milli'])) : '';
            $row['sales'] = ProfitFormat::money($sum['sales']);
            $row['profit'] = ProfitFormat::money($sum['profit']);
        }

        return $row;
    }

    /** Sub-row of one crop: quantities and its own cost per unit. */
    private static function cropRow(Business $business, array $crop, array $units, bool $money, string $name): array
    {
        $row = [
            'name' => $name, 'detail' => '', 'crops' => $crop['name'], 'cycles' => Display::number($crop['cycles']),
            'area' => AreaUnits::show($crop['area'] / 10000, $business),
            'harvest' => self::qty($crop['h'], $units),
            'yield' => self::optQty(CropResults::yieldPerArea($crop['h'], $crop['area'], $units['factor6']), $units),
            'mark' => '',
        ];

        if ($money) {
            $row += ['cost' => ProfitFormat::money($crop['c']), 'per_unit' => self::optMoney(CropResults::costPerUnit($crop['c'], $crop['h'], $units['display_milli'])), 'sales' => '', 'profit' => ''];
        }

        return $row;
    }

    private static function commonNotes(array $cycles, array $units, bool $money, int $notInCycle, bool $running): array
    {
        $notes = [];

        if (! $units['area_is_base']) {
            // MSG-M23.01-04.
            $notes[] = __('crop_reports.msg.factor_line', ['area_unit' => $units['area_name'], 'factor' => Display::quantity($units['factor'])]);
        }

        if ($cycles !== [] && $running) {
            $notes[] = __('crop_reports.msg.running');
        }

        if ($money && $notInCycle !== 0) {
            $notes[] = __('crop_reports.msg.not_in_any_cycle', ['amount' => ProfitFormat::money($notInCycle)]);
        }

        return $notes;
    }

    private static function area(Business $business, array $sum): string
    {
        return $sum['cycles'] > 0 && $sum['area'] === 0 && ! $sum['area_known'] ? '—' : AreaUnits::show($sum['area'] / 10000, $business);
    }

    /** "2,500 কেজি (62 মণ 20 কেজি)" (BR-M09.01-04). */
    public static function qty(int $milli, array $units): string
    {
        $text = Display::quantity($milli / 1000).' '.__('crop_reports.kg');
        $dm = (int) $units['display_milli'];

        if ($dm <= 0 || $milli < $dm) {
            return $text;
        }

        $whole = intdiv($milli, $dm);
        $rest = $milli - $whole * $dm;
        $display = Display::number($whole).' '.self::unitName($units);

        if ($rest > 0) {
            $display .= ' '.Display::quantity($rest / 1000).' '.__('crop_reports.kg');
        }

        return $text.' ('.$display.')';
    }

    private static function optQty(?int $milli, array $units): string
    {
        return $milli === null ? '—' : Display::quantity($milli / 1000).' '.__('crop_reports.kg');
    }

    private static function optMoney(?int $paisa): string
    {
        return $paisa === null ? '—' : ProfitFormat::money($paisa);
    }

    public static function unitName(array $units): string
    {
        return (string) __('crop_reports.units.'.$units['display_unit']);
    }
}
