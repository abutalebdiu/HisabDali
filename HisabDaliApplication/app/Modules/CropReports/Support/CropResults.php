<?php

namespace App\Modules\CropReports\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Crop;
use App\Models\Operation;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Modules\Assets\Support\AreaUnits;
use App\Modules\CropCycles\Support\CropSeasons;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Stock\Support\Costing;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;

/**
 * M23.01 / M08.04 Crop cost and yield, per cycle and grouped (FR-M23.01-01
 * to -05, BR-M23.01-01). Added by hand; reads only.
 *
 * STAND-IN for CropResultService of M08.04, which is not built yet. Every
 * figure is read from the feature that owns it, and only the M08.04 ratios
 * are applied:
 *
 *   H       Costing::harvested()      Σ qty_base of posted main harvest lines (FR-M08.04-02)
 *   C       Costing::cycleCost()      production cost (FR-M13.07-05)
 *   sales   ProfitService::totals()   income of the cycle over its life (as the M13.06 cycle card)
 *   profit  ProfitService::totals()   profit of the cycle over its life (FR-M08.04-10)
 *   left    ProfitService::stockHeld() crop still held from the cycle (FR-M08.04-11)
 *   final   completed and nothing left in stock (FR-M08.04-14)
 *
 * Ratios come from sums, never from an average of ratios (FR-M23.01-01):
 *   yield per area unit = round₃(ΣH × factor ÷ Σarea)    (FR-M08.04-03)
 *   cost per মণ         = round₂(ΣC × kg per মণ ÷ ΣH)     (FR-M08.04-05)
 * Quantities never add up across crops (BR-M23.01-01); money always does.
 *
 * Amounts are paisa (int), quantities thousandths of a kg (int), areas
 * ten-thousandths of a শতাংশ (int).
 */
final class CropResults
{
    /**
     * Normalized filters of PG-A56. Bangla digits in the crop year are read
     * as English (BR-TXT-03).
     *
     * @return array{group_by: string, crop_year: ?int, years: list<int>, season: ?string, crop_id: ?string, asset_id: ?string, statuses: list<string>}
     */
    public static function filters(array $in, ?int $currentYear = null): array
    {
        $currentYear ??= self::currentCropYear();
        $groups = CropReportSettings::list('group_by');
        $groupBy = in_array($in['group_by'] ?? null, $groups, true) ? (string) $in['group_by'] : (string) CropReportSettings::get('default_group_by');

        $year = self::year($in['crop_year'] ?? null);
        $years = array_values(array_unique(array_filter(array_map([self::class, 'year'], (array) ($in['years'] ?? [])))));
        rsort($years);
        $years = array_slice($years, 0, (int) CropReportSettings::get('max_crop_years'));

        if ($years === []) {
            $years = [$currentYear, $currentYear - 1];
        }

        $season = in_array($in['season'] ?? null, CropSeasons::KEYS, true) ? (string) $in['season'] : null;
        $statuses = array_values(array_intersect(array_map('strval', (array) ($in['status'] ?? [])), self::statuses()));

        return [
            'group_by' => $groupBy,
            // The crop year that contains today unless "all" was chosen (crop_year = "all").
            'crop_year' => ($in['crop_year'] ?? null) === 'all' ? null : ($year ?? $currentYear),
            'years' => $years,
            'season' => $season,
            'crop_id' => filled($in['crop_id'] ?? null) ? (string) $in['crop_id'] : null,
            'asset_id' => filled($in['asset_id'] ?? null) ? (string) $in['asset_id'] : null,
            'statuses' => $statuses === [] ? CropReportSettings::list('default_statuses') : $statuses,
        ];
    }

    /** Statuses a cycle can have (entity_types rules), as M41.01 lists them. */
    public static function statuses(): array
    {
        return ['planned', 'active', 'harvesting', 'completed', 'abandoned'];
    }

    public static function currentCropYear(?string $today = null): int
    {
        $today ??= CarbonImmutable::now('Asia/Dhaka')->toDateString();

        return CropSeasons::cropYear(CropSeasons::suggest($today), $today);
    }

    /** Units of the report (FR-M23.01-07): area display unit and its factor, crop display unit in kg. */
    public static function units(Business $business): array
    {
        $areaUnit = AreaUnits::displayUnit($business);
        $factor = AreaUnits::factor($areaUnit, $business) ?? 1.0;

        $kg = (float) CropReportSettings::get('display_unit_kg');
        $unit = Unit::query()->where('key', (string) CropReportSettings::get('display_unit'))->first();
        $row = $unit ? UnitConversion::resolve($unit, $business) : null;
        if ($row && (float) $row->factor > 0) {
            $kg = (float) $row->factor;
        }

        return [
            'area_unit' => $areaUnit,
            'area_name' => AreaUnits::name($areaUnit),
            'area_is_base' => $areaUnit === AreaUnits::base(),
            'factor' => $factor,
            'factor6' => Num::parse((string) $factor, 6),
            'display_unit' => (string) CropReportSettings::get('display_unit'),
            'display_kg' => $kg,
            'display_milli' => Num::parse((string) $kg, 3),
        ];
    }

    /**
     * One entry per cycle matching the filters, with its raw figures. Run
     * it inside ProfitService::snapshot() so the parts add up (FR-M08.04-18).
     *
     * @param  array{crop_year: ?int, years?: list<int>, season: ?string, crop_id: ?string, asset_id: ?string, statuses: list<string>, group_by?: string}  $f
     * @return list<array<string, mixed>>
     */
    public static function cycles(Business $business, array $f, ?string $asOf = null): array
    {
        $bid = (string) $business->getKey();
        $asOf ??= CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $years = ($f['group_by'] ?? null) === 'crop_year' ? ($f['years'] ?? []) : ($f['crop_year'] !== null ? [$f['crop_year']] : []);

        $cycles = Operation::withoutGlobalScope('business')
            ->with(['crop', 'asset' => fn ($q) => $q->withoutGlobalScope('business')])
            ->where('business_id', $bid)
            ->where('operation_type', Operation::CROP_CYCLE)
            ->when($years !== [], fn ($q) => $q->whereIn('crop_year', $years))
            ->when($f['season'], fn ($q) => $q->where('season_key', $f['season']))
            ->when($f['crop_id'], fn ($q) => $q->where('crop_id', $f['crop_id']))
            ->when($f['asset_id'], fn ($q) => $q->where('asset_id', $f['asset_id']))
            ->whereIn('status', $f['statuses'])
            ->orderBy('code')
            ->get();

        $held = ProfitService::stockHeld($bid, $cycles->pluck('id')->map(fn ($id) => (string) $id)->all());
        $out = [];

        foreach ($cycles as $cycle) {
            $id = (string) $cycle->getKey();
            $life = ProfitService::totals($bid, '1900-01-01', $asOf, ['operation_id' => $id]);
            $left = $held[$id] ?? [];
            $asset = $cycle->asset;

            $out[] = [
                'id' => $id,
                'code' => (string) $cycle->code,
                'title' => (string) $cycle->title,
                'status' => (string) $cycle->status,
                'asset_id' => $cycle->asset_id ? (string) $cycle->asset_id : null,
                'asset_name' => $asset?->name,
                'asset_code' => $asset?->code,
                'asset_archived' => $asset !== null && $asset->status !== Asset::ACTIVE,
                'asset_area' => $asset?->area_dec !== null ? Num::parse((string) $asset->area_dec, 4) : null,
                'crop_id' => $cycle->crop_id ? (string) $cycle->crop_id : '',
                'crop_key' => $cycle->crop?->key,
                'crop_name' => $cycle->crop?->label() ?? (string) $cycle->title,
                'season' => $cycle->season_key,
                'crop_year' => $cycle->crop_year,
                'area' => $cycle->area_dec !== null ? Num::parse((string) $cycle->area_dec, 4) : null,
                'h' => Costing::harvested($id),
                'c' => Costing::cycleCost($business, $id),
                'sales' => (int) $life['income'],
                'profit' => (int) $life['profit'],
                'left_qty' => array_sum(array_column($left, 'qty')),
                'left_value' => array_sum(array_column($left, 'value')),
                'final' => $cycle->status === 'completed' && $left === [],
            ];
        }

        return $out;
    }

    /**
     * Sums of a set of cycles, with one block per crop (BR-M23.01-01).
     *
     * @param  list<array<string, mixed>>  $cycles
     */
    public static function sum(array $cycles): array
    {
        $block = ['cycles' => 0, 'area' => 0, 'area_known' => true, 'c' => 0, 'sales' => 0, 'profit' => 0, 'final' => $cycles !== [], 'crops' => [], 'codes' => [], 'asset_area' => null];

        foreach ($cycles as $cy) {
            $block['cycles']++;
            $block['codes'][] = $cy['code'];
            $block['area'] += (int) ($cy['area'] ?? 0);
            $block['area_known'] = $block['area_known'] && $cy['area'] !== null;
            $block['c'] += $cy['c'];
            $block['sales'] += $cy['sales'];
            $block['profit'] += $cy['profit'];
            $block['final'] = $block['final'] && $cy['final'];
            $block['asset_area'] ??= $cy['asset_area'] ?? null;

            $key = $cy['crop_id'];
            $block['crops'][$key] ??= ['crop_id' => $key, 'name' => $cy['crop_name'], 'crop_key' => $cy['crop_key'], 'cycles' => 0, 'area' => 0, 'h' => 0, 'c' => 0];
            $block['crops'][$key]['cycles']++;
            $block['crops'][$key]['area'] += (int) ($cy['area'] ?? 0);
            $block['crops'][$key]['h'] += $cy['h'];
            $block['crops'][$key]['c'] += $cy['c'];
        }

        $block['crops'] = array_values($block['crops']);
        $block['one_crop'] = count($block['crops']) === 1;

        return $block;
    }

    /**
     * Grouped rows of FR-M23.01-01 to -03: key, label, sub label, sums. For
     * "cycle" each row is one cycle. Order: Part 6 §6.4 (plot code; season
     * in the order খরিফ-২, রবি, খরিফ-১; crop by name).
     *
     * @param  list<array<string, mixed>>  $cycles
     * @return list<array{key: string, label: string, sub: string, cycle_id: ?string, sum: array}>
     */
    public static function group(array $cycles, string $groupBy): array
    {
        $buckets = [];

        foreach ($cycles as $cy) {
            [$key, $label, $sub, $order] = match ($groupBy) {
                'crop' => [$cy['crop_id'], $cy['crop_name'], '', $cy['crop_name']],
                'plot' => [(string) ($cy['asset_id'] ?? ''), (string) ($cy['asset_name'] ?? '—'), trim(($cy['asset_code'] ?? '').($cy['asset_archived'] ? ' · '.__('crop_reports.old_plot') : '')), (string) ($cy['asset_code'] ?? 'zzz')],
                'season' => [(string) $cy['season'], CropSeasons::label($cy['season']) ?: '—', CropSeasons::yearLabel($cy['crop_year']), (string) array_search($cy['season'], CropSeasons::KEYS, true)],
                default => [$cy['id'], $cy['code'], $cy['title'], ($cy['asset_code'] ?? '').'|'.$cy['code']],
            };

            $buckets[$key] ??= ['key' => $key, 'label' => $label, 'sub' => $sub, 'order' => $order, 'cycle_id' => $groupBy === 'cycle' ? $cy['id'] : null, 'items' => []];
            $buckets[$key]['items'][] = $cy;
        }

        uasort($buckets, fn ($a, $b) => strcmp((string) $a['order'], (string) $b['order']));

        return array_values(array_map(fn ($b) => [
            'key' => (string) $b['key'], 'label' => (string) $b['label'], 'sub' => (string) $b['sub'],
            'cycle_id' => $b['cycle_id'], 'sum' => self::sum($b['items']),
        ], $buckets));
    }

    /**
     * FR-M23.01-04: one row per crop, one column group per chosen crop year.
     *
     * @param  list<array<string, mixed>>  $cycles
     * @param  list<int>  $years
     * @return list<array{crop_id: string, name: string, by_year: array<int, ?array>}>
     */
    public static function byYear(array $cycles, array $years): array
    {
        $crops = [];

        foreach ($cycles as $cy) {
            $crops[$cy['crop_id']] ??= ['crop_id' => $cy['crop_id'], 'name' => $cy['crop_name'], 'items' => []];
            $crops[$cy['crop_id']]['items'][(int) $cy['crop_year']][] = $cy;
        }

        uasort($crops, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return array_values(array_map(function ($crop) use ($years) {
            $by = [];
            foreach ($years as $y) {
                $by[$y] = isset($crop['items'][$y]) ? self::sum($crop['items'][$y]) : null;
            }

            return ['crop_id' => $crop['crop_id'], 'name' => $crop['name'], 'by_year' => $by];
        }, $crops));
    }

    /** round₃(H × factor ÷ area) in thousandths of a kg per display area unit, or null (FR-M08.04-03). */
    public static function yieldPerArea(int $h, int $area, int $factor6): ?int
    {
        return $area > 0 ? Num::mulDiv($h, $factor6, $area * 100) : null;
    }

    /** round₃(H ÷ area) per শতাংশ, or null. */
    public static function yieldPerDecimal(int $h, int $area): ?int
    {
        return $area > 0 ? Num::mulDiv($h, 10000, $area) : null;
    }

    /** round₂(C × kg per display unit ÷ H) in paisa, or null when H = 0 (FR-M08.04-05). */
    public static function costPerUnit(int $c, int $h, int $displayMilli): ?int
    {
        return $h > 0 ? Num::mulDiv($c, $displayMilli, $h) : null;
    }

    /** round₂(C × factor ÷ area) per display area unit, or null (FR-M08.04-06). */
    public static function costPerArea(int $c, int $area, int $factor6): ?int
    {
        return $area > 0 ? Num::mulDiv($c, $factor6, $area * 100) : null;
    }

    /**
     * FR-M08.04-16: production cost of the crop year that carries no crop
     * cycle (the no-key row of the M13.06 split by cycle), in paisa.
     */
    public static function notInAnyCycle(Business $business, int $year, ?string $asOf = null): int
    {
        [$from] = CropSeasons::window(CropSeasons::KEYS[0], $year);
        [, $to] = CropSeasons::window(CropSeasons::KEYS[2], $year);
        $asOf ??= CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $to = min($to->toDateString(), $asOf);

        if ($from->toDateString() > $to) {
            return 0;
        }

        foreach (ProfitService::split((string) $business->getKey(), $from->toDateString(), $to, 'operation') as $row) {
            if ($row['key'] === null) {
                return (int) $row['expense'];
            }
        }

        return 0;
    }

    /** Crop years that have cycles, newest first (filter options). @return list<int> */
    public static function yearsWithCycles(Business $business): array
    {
        return Operation::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('operation_type', Operation::CROP_CYCLE)->whereNotNull('crop_year')
            ->distinct()->orderByDesc('crop_year')->pluck('crop_year')->map(fn ($y) => (int) $y)->all();
    }

    /** Catalogue crops used by the business's cycles: id => name. @return array<string, string> */
    public static function cropOptions(Business $business): array
    {
        $ids = Operation::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('operation_type', Operation::CROP_CYCLE)->whereNotNull('crop_id')->distinct()->pluck('crop_id')->all();

        return Crop::query()->whereIn('id', $ids)->get()->mapWithKeys(fn (Crop $c) => [(string) $c->id => $c->label()])->sort()->all();
    }

    /** Plots of the business: id => "PL-001 · উত্তরের জমি". @return array<string, string> */
    public static function plotOptions(Business $business): array
    {
        return Asset::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereIn('asset_type', ['land', 'pond'])->orderBy('code')->get()
            ->mapWithKeys(fn (Asset $a) => [(string) $a->id => mb_trim($a->code.' · '.$a->name, ' ·')])->all();
    }

    private static function year(mixed $value): ?int
    {
        $digits = strtr(trim((string) $value), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);

        return preg_match('/^\d{4}$/', $digits) ? (int) $digits : null;
    }
}
