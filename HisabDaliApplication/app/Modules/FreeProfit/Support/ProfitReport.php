<?php

namespace App\Modules\FreeProfit\Support;

use App\Models\Business;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeTime\Support\Minutes;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportSettings;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M47.06 The figures of Profit as tables: by project, client, source, month or year (July to June). Added by hand (batch 29). */
final class ProfitReport
{
    public const KEY = 'service.freelance.project_profit';

    public const BY = ['project', 'client', 'source', 'month', 'year'];

    private const MONEY = ['invoiced', 'income', 'rate', 'market', 'transfer', 'team', 'other', 'profit'];

    /** What the person asked for; without a period everything since the first entry or hour. */
    public static function period(Business $business, Request $request, ?FreeProject $project = null): ReportPeriod
    {
        if (is_string($request->query('period')) && $request->query('period') !== '') {
            return ReportPeriod::fromRequest($request, 'this_fy');
        }

        $today = FreeSettings::today();
        $ids = $project === null ? Projects::seen($business)->select('free_projects.id') : [$project->getKey()];
        $first = array_filter([DB::table('ledger_lines')->where('business_id', $business->getKey())->whereIn('operation_id', $ids)->min('entry_date'), DB::table('free_times')->where('business_id', $business->getKey())->whereIn('project_id', $ids)->min('on_day')]);
        $years = CarbonImmutable::parse($today)->subYears((int) ReportSettings::get('report.max_years'))->addDay()->toDateString();

        return ReportPeriod::make('custom', max($years, min($today, ...array_map(strval(...), $first ?: [$today]))), $today, 'this_fy');
    }

    /**
     * Projects with an entry or an hour in the period, and the running ones, put together as asked.
     *
     * @return array{rows: list<array<string, mixed>>, total: array<string, mixed>, rest: ?array{cost: int, income: int}}
     */
    public static function by(Business $business, ReportPeriod $period, string $by): array
    {
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $projects = Projects::seen($business)->with('party')->orderBy('name')->get()->keyBy(fn (FreeProject $p) => (string) $p->getKey());
        $table = array_intersect_key(Profit::table($business, null, $from, $to), $projects->all());
        $rows = in_array($by, ['month', 'year'], true) ? self::times($table, $by) : self::things($projects, $table, $by);

        return ['rows' => $rows, 'total' => ['name' => (string) __('reports.total')] + Profit::sum(array_map(fn (array $months) => Profit::sum($months), $table)), 'rest' => self::seesAll($business) ? Profit::rest($business, $from, $to) : null];
    }

    /** Whoever sees only some of the projects is not told of the rest of the business. */
    public static function seesAll(Business $business): bool
    {
        return Projects::seen($business)->count() === FreeProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->count();
    }

    /** @return list<array<string, mixed>> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('free_profit.by.'.$by)], ...($by === 'project' ? [['key' => 'client', 'label' => (string) __('free_profit.by.client')]] : []),
            ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('free_profit.cols.'.$k), 'money' => true, 'align' => 'right'], self::MONEY),
            ['key' => 'margin', 'label' => (string) __('free_profit.cols.margin'), 'money' => true, 'align' => 'right'], ['key' => 'hours', 'label' => (string) __('free_profit.cols.hours'), 'align' => 'right'], ['key' => 'an_hour', 'label' => (string) __('free_profit.cols.an_hour'), 'money' => true, 'align' => 'right']];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        $margin = Profit::margin($row);
        $hour = Profit::anHour($row);

        return ['name' => (string) $row['name'], 'client' => (string) ($row['client'] ?? ''), 'margin' => $margin === null ? '—' : self::percent($margin), 'hours' => $row['minutes'] === 0 ? '—' : Minutes::short($row['minutes']), 'an_hour' => $hour === null ? '—' : Fmt::money($hour)]
            + array_combine(self::MONEY, array_map(fn (string $k) => Fmt::money($row[$k]), self::MONEY));
    }

    /** 12.5 to "১২.৫%". */
    public static function percent(float $value): string
    {
        return ($value < 0 ? '−' : '').Display::digits(rtrim(rtrim(number_format(abs($value), 1, '.', ''), '0'), '.')).'%';
    }

    /** The months of one project as rows, the latest first. @param array<string, array<string, int>> $months @return list<array<string, mixed>> */
    public static function months(array $months): array
    {
        krsort($months);

        return array_values(array_map(fn (string $m, array $row) => ['name' => Fmt::month($m)] + $row, array_keys($months), $months));
    }

    /** What the head of a print or a file says besides. @param array<string, mixed> $report @return array<string, string> */
    public static function notes(array $report): array
    {
        return array_filter([(string) __('free_profit.rest') => empty($report['rest']['cost']) ? null : Fmt::money($report['rest']['cost']), (string) __('free_profit.rest_income') => empty($report['rest']['income']) ? null : Fmt::money($report['rest']['income'])]);
    }

    /** @param Collection<string, FreeProject> $projects @param array<string, array<string, array<string, int>>> $table @return list<array<string, mixed>> */
    private static function things(Collection $projects, array $table, string $by): array
    {
        $groups = [];

        foreach ($projects as $id => $project) {
            // One that was over before this period has nothing to say.
            if (! isset($table[$id]) && ($by !== 'project' || ! in_array($project->state, FreeProject::TO_DO, true))) {
                continue;
            }

            [$key, $name] = match ($by) {
                'client' => [(string) $project->party_id, (string) $project->party->name],
                'source' => [$project->source.'|'.mb_strtolower((string) $project->source_words), $project->sourceLabel()],
                default => [$id, $project->name],
            };
            $groups[$key] ??= ['id' => $by === 'project' ? $id : null, 'name' => $name, 'client' => $project->party->name, 'rows' => []];
            $groups[$key]['rows'][] = Profit::sum($table[$id] ?? []);
        }

        return collect($groups)->map(fn (array $g) => array_diff_key($g, ['rows' => 1]) + Profit::sum($g['rows']))->sortByDesc('profit')->values()->all();
    }

    /** @param array<string, array<string, array<string, int>>> $table @return list<array<string, mixed>> the latest first */
    private static function times(array $table, string $by): array
    {
        $groups = [];

        foreach ($table as $months) {
            foreach ($months as $month => $row) {
                $year = (int) substr($month, 0, 4) - ((int) substr($month, 5, 2) < 7 ? 1 : 0);
                $groups[$by === 'month' ? $month : (string) $year][] = $row;
            }
        }

        krsort($groups);

        return array_values(array_map(fn (int|string $key, array $rows) => ['name' => $by === 'month' ? Fmt::month((string) $key) : Display::digits($key.'-'.substr((string) ((int) $key + 1), 2))] + Profit::sum($rows), array_keys($groups), $groups));
    }
}
