<?php

namespace App\Modules\LocationReports\Support;

use App\Models\Crop;
use App\Modules\BusinessTypes\Models\BusinessType;
use App\Modules\CropCycles\Support\CropSeasons;
use App\Modules\LocationReports\Models\LocationStat;
use App\Modules\Locations\Support\Levels;
use App\Modules\Operations\Models\JobRun;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M23.04 RPT-15 read side (PG-D22). Added by hand. Reads only
 * report_location_stats (FR-M23.04-01) and the location tree for names; no
 * business table, no business id or name, no money (FR-M23.04-07).
 *
 * Small cells (FR-M23.04-06, BR-M23.04-04): a cell made from fewer than
 * report.location_min_businesses businesses is hidden ("<৫"). When exactly
 * one area of the parent is hidden for a metric (and dimension), the shown
 * area with the next smallest business count is hidden too, so the hidden
 * value cannot be worked out from the parent total. A place with no
 * business shows 0 registered businesses (that reveals nobody) and hides
 * every other metric. The parent total is shown when its own count reaches
 * the threshold.
 */
final class PlatformLocationReport
{
    /** Normalized filters. */
    public static function filters(array $in): array
    {
        $kind = in_array($in['period_kind'] ?? null, LocationStat::KINDS, true) ? (string) $in['period_kind'] : 'crop_year';
        $period = StatsPeriods::make($kind, (string) ($in['period_key'] ?? '')) ?? StatsPeriods::make($kind, StatsPeriods::current($kind));

        [$parentLevel, $parentId] = array_pad(explode(':', (string) ($in['parent'] ?? ''), 2), 2, null);
        $parent = LocationTree::find($parentLevel ?: null, $parentId);

        $all = array_keys(LocationMetrics::all());
        $metrics = array_values(array_intersect((array) ($in['metrics'] ?? []), $all));

        return [
            'period' => $period,
            'parent' => $parent,
            'parent_level' => $parent ? $parent::LEVEL : null,
            'level' => $parent ? Levels::childOf($parent::LEVEL) : 'division',
            'business_type' => filled($in['business_type'] ?? null) ? (string) $in['business_type'] : null,
            'metrics' => $metrics === [] ? array_values(array_intersect((array) LocationReportSettings::get('default_metrics'), $all)) : $metrics,
            'crop' => filled($in['crop'] ?? null) ? (string) $in['crop'] : null,
        ];
    }

    /**
     * @return array{rows: list<array>, total: array, computed_at: ?CarbonImmutable, min: int, stale: bool, has_dims: bool}
     */
    public static function build(array $f): array
    {
        $min = (int) LocationReportSettings::get('min_businesses');
        $children = LocationTree::children($f['parent_level'], $f['parent'] ? (string) $f['parent']->getKey() : null);
        $ids = array_column($children, 'id');
        $parentId = $f['parent'] ? (string) $f['parent']->getKey() : null;

        $stats = LocationStat::query()
            ->where('period_kind', $f['period']['kind'])->where('period_key', $f['period']['key'])
            ->whereIn('location_id', $parentId ? array_merge($ids, [$parentId]) : $ids)
            ->whereIn('metric', $f['metrics'])
            ->when($f['business_type'], fn ($q) => $q->where('business_type_key', $f['business_type']))
            ->when($f['crop'], fn ($q) => $q->where(fn ($w) => $w->where('dimension', '')->orWhere('dimension', 'like', 'crop:'.$f['crop'].'%')))
            ->get(['location_id', 'metric', 'dimension', 'value', 'business_count', 'computed_at']);

        // Sum over business types: a business has one type, so counts add up exactly.
        $cells = [];
        $computed = null;
        foreach ($stats as $s) {
            $k = $s->location_id.'|'.$s->metric.'|'.$s->dimension;
            $cells[$k] ??= ['value' => 0.0, 'count' => 0];
            $cells[$k]['value'] += (float) $s->value;
            $cells[$k]['count'] += (int) $s->business_count;
            $computed = $computed === null || $s->computed_at > $computed ? $s->computed_at : $computed;
        }

        $dimensions = [];
        foreach (array_keys($cells) as $k) {
            [, , $dim] = explode('|', $k, 3);
            if ($dim !== '' && ($f['crop'] === null || str_starts_with($dim, 'crop:'.$f['crop']))) {
                $dimensions[$dim] = true;
            }
        }
        $dimensions = array_keys($dimensions);
        sort($dimensions);

        // Raw cells per child row.
        $rows = [];
        foreach ($children as $child) {
            $row = ['id' => $child['id'], 'name' => $child['name'], 'level' => $f['level'], 'drill' => in_array($f['level'], ['division', 'district', 'upazila'], true), 'cells' => [], 'dims' => []];
            foreach ($f['metrics'] as $metric) {
                $row['cells'][$metric] = self::raw($cells, $child['id'], $metric, '');
            }
            foreach ($dimensions as $dim) {
                $dimCells = [];
                foreach ($f['metrics'] as $metric) {
                    if (self::dimensional($metric)) {
                        $dimCells[$metric] = self::raw($cells, $child['id'], $metric, $dim);
                    }
                }
                if (array_filter($dimCells, fn ($c) => $c['count'] > 0) !== []) {
                    $row['dims'][$dim] = $dimCells;
                }
            }
            $rows[] = $row;
        }

        // Primary and secondary suppression, per metric (main cells) and per metric and dimension.
        foreach ($f['metrics'] as $metric) {
            self::suppress($rows, $metric, $min);
            foreach ($dimensions as $dim) {
                if (self::dimensional($metric)) {
                    self::suppressDim($rows, $metric, $dim, $min);
                }
            }
        }

        // Parent total: the parent's own rows, or the sum of the divisions for Bangladesh.
        $total = [];
        foreach ($f['metrics'] as $metric) {
            $cell = $parentId ? self::raw($cells, $parentId, $metric, '') : self::sumOf($rows, $metric);
            $cell['hidden'] = self::hiddenAlone($cell, $metric, $min);
            $total[$metric] = $cell;
        }

        return [
            'rows' => $rows,
            'total' => $total,
            'computed_at' => $computed ? CarbonImmutable::parse($computed)->timezone('Asia/Dhaka') : null,
            'min' => $min,
            'stale' => self::stale(),
            'has_dims' => $dimensions !== [],
        ];
    }

    /** Text of a cell: "<৫", or the value in its unit. */
    public static function text(array $cell, string $metric, int $min, bool $forExport = false): string
    {
        if ($cell['hidden']) {
            return $forExport ? '<'.$min : '<'.Display::number($min);
        }

        $entry = LocationMetrics::find($metric);
        $unit = $entry['unit'] ?? 'count';
        $value = $cell['value'];

        if ($forExport) {
            return $unit === 'count' ? (string) (int) round($value) : number_format($value, $unit === 'area_dec' ? 4 : 3, '.', '');
        }

        return match ($unit) {
            'area_dec' => Display::quantity(round($value, 4)).' '.__('location_reports.units.area_dec'),
            'qty_base_kg' => Display::quantity(round($value, 3)).' '.__('location_reports.units.kg'),
            default => Display::number((int) round($value)),
        };
    }

    /** "ধান · খরিফ-২", or "অন্যান্য ফসল" (MSG-M23.04-09). */
    public static function dimensionLabel(string $dim): string
    {
        $parts = [];
        foreach (explode('|', $dim) as $part) {
            [$k, $v] = array_pad(explode(':', $part, 2), 2, '');
            if ($k === 'crop') {
                $crop = $v !== 'other' ? Crop::query()->find($v) : null;
                $parts[] = $crop ? $crop->label() : __('location_reports.msg.other_crops');
            } elseif ($k === 'season') {
                $parts[] = CropSeasons::label($v);
            }
        }

        return implode(' · ', $parts);
    }

    /** Business types that have rows: key => name. @return array<string, string> */
    public static function businessTypes(): array
    {
        $keys = LocationStat::query()->distinct()->pluck('business_type_key')->all();
        $names = class_exists(BusinessType::class)
            ? BusinessType::query()->whereIn('key', $keys)->get()->mapWithKeys(fn ($t) => [(string) $t->key => app()->getLocale() === 'en' ? (string) $t->name_en : (string) $t->name_bn])->all()
            : [];

        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $names[$key] ?? $key;
        }
        asort($out);

        return $out;
    }

    /** Crops that appear in the rows: id => name. @return array<string, string> */
    public static function crops(): array
    {
        $ids = [];
        foreach (LocationStat::query()->where('dimension', 'like', 'crop:%')->distinct()->pluck('dimension') as $dim) {
            if (preg_match('/^crop:([0-9a-f-]{36})/i', (string) $dim, $m)) {
                $ids[$m[1]] = true;
            }
        }

        return Crop::query()->whereIn('id', array_keys($ids))->get()->mapWithKeys(fn ($c) => [(string) $c->id => $c->label()])->sort()->all();
    }

    /** True when the last nightly rebuild failed or today's has not finished after the run time (MSG-M23.04-04). */
    public static function stale(): bool
    {
        $last = JobRun::query()->where('job', LocationStatsJob::NAME)->orderByDesc('started_at')->first();
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($last === null) {
            return true;
        }

        if ($last->status !== JobRun::DONE) {
            return true;
        }

        return $last->run_for->toDateString() < $now->toDateString() && $now->format('H:i') > (string) LocationReportSettings::get('stats_time');
    }

    public static function dimensional(string $metric): bool
    {
        return (LocationMetrics::find($metric)['dimension'] ?? 'none') !== 'none';
    }

    // ------------------------------------------------------------------ parts

    private static function raw(array $cells, string $locationId, string $metric, string $dim): array
    {
        $c = $cells[$locationId.'|'.$metric.'|'.$dim] ?? ['value' => 0.0, 'count' => 0];

        return $c + ['hidden' => false];
    }

    private static function hiddenAlone(array $cell, string $metric, int $min): bool
    {
        if ($cell['count'] === 0) {
            // Nobody to recognise: zero registered businesses shows 0, every other metric is hidden.
            return $metric !== 'businesses_total';
        }

        return $cell['count'] < $min;
    }

    /** Suppression of the main cells of one metric across the rows. */
    private static function suppress(array &$rows, string $metric, int $min): void
    {
        $small = 0;
        foreach ($rows as $i => $row) {
            $cell = $row['cells'][$metric];
            $rows[$i]['cells'][$metric]['hidden'] = self::hiddenAlone($cell, $metric, $min);
            if ($cell['count'] > 0 && $cell['count'] < $min) {
                $small++;
            }
        }

        if ($small === 1) {
            self::hideNextSmallest($rows, fn ($row) => $row['cells'][$metric] ?? null, function (array &$row) use ($metric) {
                $row['cells'][$metric]['hidden'] = true;
            });
        }
    }

    private static function suppressDim(array &$rows, string $metric, string $dim, int $min): void
    {
        $small = 0;
        foreach ($rows as $i => $row) {
            if (! isset($row['dims'][$dim][$metric])) {
                continue;
            }
            $cell = $row['dims'][$dim][$metric];
            $rows[$i]['dims'][$dim][$metric]['hidden'] = $cell['count'] === 0 || $cell['count'] < $min;
            if ($cell['count'] > 0 && $cell['count'] < $min) {
                $small++;
            }
        }

        if ($small === 1) {
            self::hideNextSmallest($rows, fn ($row) => $row['dims'][$dim][$metric] ?? null, function (array &$row) use ($metric, $dim) {
                $row['dims'][$dim][$metric]['hidden'] = true;
            });
        }
    }

    /** Hide the shown cell with the smallest business count (BR-M23.04-04). */
    private static function hideNextSmallest(array &$rows, callable $get, callable $hide): void
    {
        $best = null;
        foreach ($rows as $i => $row) {
            $cell = $get($row);
            if ($cell === null || $cell['hidden'] || $cell['count'] === 0) {
                continue;
            }
            if ($best === null || $cell['count'] < $get($rows[$best])['count']) {
                $best = $i;
            }
        }

        if ($best !== null) {
            $hide($rows[$best]);
        }
    }

    private static function sumOf(array $rows, string $metric): array
    {
        $out = ['value' => 0.0, 'count' => 0, 'hidden' => false];
        foreach ($rows as $row) {
            $out['value'] += $row['cells'][$metric]['value'];
            $out['count'] += $row['cells'][$metric]['count'];
        }

        return $out;
    }
}
