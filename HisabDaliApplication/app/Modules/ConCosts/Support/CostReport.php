<?php

namespace App\Modules\ConCosts\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Symfony\Component\HttpFoundation\Response;

/** M45.02 Costs of the sites on paper, in Excel and as CSV: the same rows as on the page. Added by hand (batch 28). */
final class CostReport
{
    public const KEY = 'service.contractor.costs';

    /** All projects side by side. @param list<array{project: ConProject, sums: array<string, int>}> $rows @param list<string> $kinds @param array{from: ?string, to: ?string} $filter */
    public static function projects(Business $business, User $user, array $rows, array $kinds, array $filter, string $format): Response
    {
        $columns = [['key' => 'project', 'label' => __('con_costs.fields.project_id'), 'money' => false, 'align' => 'left'], ...array_map(fn (string $k) => ['key' => $k, 'label' => __('con_costs.kinds.'.$k), 'money' => true, 'align' => 'right'], $kinds), ['key' => 'cost', 'label' => __('con_costs.total'), 'money' => true, 'align' => 'right']];
        $line = fn (string $name, array $sums) => ['project' => $name] + array_map(Fmt::money(...), $sums);
        $all = array_combine($keys = [...$kinds, 'cost'], array_map(fn (string $k) => array_sum(array_column(array_column($rows, 'sums'), $k)), $keys));

        return ReportExport::respond($business, $user, ReportRegistry::find(self::KEY), self::period($filter, collect($rows)->min(fn (array $r) => $r['project']->starts_on->toDateString())), $columns, array_map(fn (array $r) => $line($r['project']->label(), $r['sums']), $rows), $rows === [] ? null : $line(__('con_costs.all_projects'), $all), $format, true);
    }

    /** One project, as lines or summed. @param array{from: ?string, to: ?string, kind: ?string, party: ?string} $filter @param array<string, string> $parties */
    public static function project(Business $business, User $user, ConProject $project, string $by, array $filter, array $parties, string $format, int $most): Response
    {
        $c = fn (string $key) => ['key' => $key, 'label' => __('con_costs.columns.'.$key), 'money' => $key === 'sum', 'align' => $key === 'sum' ? 'right' : 'left'];
        $words = array_filter([__('con_costs.fields.project_id') => $project->label(), __('con_costs.fields.kind') => $filter['kind'] === null ? null : __('con_costs.kinds.'.$filter['kind']), __('con_costs.fields.party_id') => $parties[$filter['party'] ?? ''] ?? null]);

        if (in_array($by, ['month', 'party', 'heading'], true)) {
            $rows = CostBook::by($project, $by, $filter);
            [$columns, $out, $sum] = [[['key' => 'name', 'label' => __('con_costs.views.'.$by), 'money' => false, 'align' => 'left'], $c('sum')], array_map(fn (array $r) => ['name' => $r['name'], 'sum' => Fmt::money($r['paisa'])], $rows), array_sum(array_column($rows, 'paisa'))];
            $first = 'name';
        } else {
            $rows = CostBook::all($project, $filter, $most);
            [$columns, $out, $sum] = [array_map($c, ['day', 'kind', 'heading', 'said', 'party', 'number', 'sum']), $rows->map(fn (array $l) => ['day' => Fmt::date($l['day']), 'kind' => __('con_costs.kinds.'.$l['kind']), 'heading' => $l['heading'], 'said' => implode(' · ', array_filter([$l['said'], $l['time'], $l['back'] ? __('con_costs.back_line') : null])), 'party' => $l['party'], 'number' => $l['number'], 'sum' => Fmt::money($l['paisa'])])->all(), (int) $rows->sum('paisa')];
            $first = 'day';
        }

        return ReportExport::respond($business, $user, ReportRegistry::find(self::KEY), self::period($filter, $project->starts_on->toDateString()), $columns, $out, [$first => __('con_costs.total'), 'sum' => Fmt::money($sum)], $format, true, $words);
    }

    /** The days asked for, else from the start until today. @param array{from: ?string, to: ?string} $filter */
    private static function period(array $filter, ?string $start): ReportPeriod
    {
        $today = ProjectSettings::today();
        $to = min($filter['to'] ?? $today, $today);

        return ReportPeriod::make('custom', min($filter['from'] ?? $start ?? $today, $to), $to, 'this_year');
    }
}
