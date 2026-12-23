<?php

namespace App\Modules\ConMaterials\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Items\Models\Item;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M45.04 Materials of a site and of all sites on paper, in Excel and as CSV. Added by hand (batch 28). */
final class MaterialReport
{
    public const KEY = 'service.contractor.materials';

    private const QTY = ['came', 'back', 'used', 'missing', 'now'];

    /**
     * The rows of SiteStock::of() turned round: one item, its sites.
     *
     * @param  array<string, list<array<string, mixed>>>  $stock
     * @param  Collection<int, ConProject>  $sites
     * @return list<array{item: Item, now: int, value: int, sites: list<array{project: ConProject, now: int, used: int, value: int}>}>
     */
    public static function byItem(array $stock, Collection $sites): array
    {
        $out = [];

        foreach ($sites as $project) {
            foreach ($stock[(string) $project->getKey()] ?? [] as $r) {
                $id = (string) $r['item']->getKey();
                $out[$id] ??= ['item' => $r['item'], 'now' => 0, 'value' => 0, 'sites' => []];
                $out[$id]['now'] += $r['now'];
                $out[$id]['value'] += $r['value'];
                $out[$id]['sites'][] = ['project' => $project, 'now' => $r['now'], 'used' => $r['used'], 'value' => $r['value']];
            }
        }

        usort($out, fn (array $a, array $b) => strnatcmp($a['item']->name, $b['item']->name));

        return $out;
    }

    /** @param list<array<string, mixed>> $rows */
    public static function site(Business $business, User $user, ConProject $project, array $rows, bool $sees, string $format): Response
    {
        $c = fn (string $key) => ['key' => $key, 'label' => __('con_materials.columns.'.$key), 'money' => $key === 'value', 'align' => $key === 'item' ? 'left' : 'right'];

        return ReportExport::respond($business, $user, ReportRegistry::find(self::KEY), self::period($project->starts_on->toDateString()), array_map($c, ['item', ...self::QTY, 'value']),
            array_map(fn (array $r) => ['item' => $r['item']->name, 'value' => Fmt::money($r['value'])] + array_map(fn (string $k) => $r[$k] === 0 ? '' : Fmt::qty($r[$k], $r['item']->unitSymbol()), array_combine(self::QTY, self::QTY)), $rows),
            ['item' => __('con_materials.columns.all'), 'value' => Fmt::money(array_sum(array_column($rows, 'value')))], $format, $sees, [__('con_materials.fields.project_id') => $project->name]);
    }

    /** @param list<array<string, mixed>> $rows */
    public static function items(Business $business, User $user, array $rows, bool $sees, string $format): Response
    {
        $c = fn (string $key) => ['key' => $key, 'label' => __('con_materials.columns.'.$key), 'money' => $key === 'value', 'align' => in_array($key, ['item', 'site'], true) ? 'left' : 'right'];
        $flat = [];

        foreach ($rows as $r) {
            foreach ($r['sites'] as $s) {
                $flat[] = ['item' => $r['item']->name, 'site' => $s['project']->name, 'used' => Fmt::qty($s['used'], $r['item']->unitSymbol()), 'now' => Fmt::qty($s['now'], $r['item']->unitSymbol()), 'value' => Fmt::money($s['value'])];
            }
        }

        return ReportExport::respond($business, $user, ReportRegistry::find(self::KEY), self::period(null), array_map($c, ['item', 'site', 'used', 'now', 'value']), $flat, ['item' => __('con_materials.columns.all'), 'value' => Fmt::money(array_sum(array_column($rows, 'value')))], $format, $sees);
    }

    /** From the start of the project until today. */
    private static function period(?string $from): ReportPeriod
    {
        $today = ProjectSettings::today();

        return $from === null ? ReportPeriod::make('this_year') : ReportPeriod::make('custom', min($from, $today), $today, 'this_year');
    }
}
