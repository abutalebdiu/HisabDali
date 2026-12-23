<?php

namespace App\Modules\ConProfit\Support;

use App\Models\Business;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportSettings;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** M45.06 The figures of Profit as tables, for the pages, the print and the files. Added by hand (batch 28). */
final class ProfitReport
{
    public const KEY = 'service.contractor.project_profit';

    /** Money columns of the list of projects, and of the months of one. */
    public const LIST = ['contract', 'billed', 'income', 'materials', 'wages', 'hire', 'other', 'taken', 'cost', 'profit'];

    public const MONTH = ['billed', 'income', 'materials', 'wages', 'hire', 'other', 'taken', 'cost', 'profit'];

    /**
     * What the person asked for; without a period everything since the first entry (of this project, or of any the person sees).
     */
    public static function period(Business $business, Request $request, ?ConProject $project = null): ReportPeriod
    {
        if (is_string($request->query('period')) && $request->query('period') !== '') {
            return ReportPeriod::fromRequest($request, 'this_fy');
        }

        $today = ProjectSettings::today();
        $operations = $project === null ? Projects::seen($business)->select('operation_id') : [$project->operation_id];
        $first = DB::table('ledger_lines')->where('business_id', $business->getKey())->whereIn('operation_id', $operations)->min('entry_date');
        $years = CarbonImmutable::parse($today)->subYears((int) ReportSettings::get('report.max_years'))->addDay()->toDateString();

        return ReportPeriod::make('custom', max($years, min($today, (string) ($first ?? $today))), $today, 'this_fy');
    }

    /**
     * Projects that are open or have an entry in the period, the largest profit first.
     *
     * @return array{rows: list<array<string, mixed>>, total: array<string, mixed>, overheads: ?array{cost: int, income: int}, on_site: int}
     */
    public static function all(Business $business, ReportPeriod $period): array
    {
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $projects = Projects::seen($business)->with('party')->where(fn ($q) => $q->whereIn('con_projects.state', ConProject::OPEN)
            ->orWhereExists(fn ($e) => $e->from('ledger_lines as l')->whereColumn('l.operation_id', 'con_projects.operation_id')->whereBetween('l.entry_date', [$from, $to])))->orderBy('con_projects.name')->get();
        $sums = Profit::of($business, $projects->map(fn (ConProject $p) => (string) $p->getKey())->all(), $from, $to);
        $rows = $projects->map(fn (ConProject $p) => ['id' => (string) $p->getKey(), 'name' => $p->name, 'client' => $p->party->name, 'state' => $p->stateLabel(), 'margin' => Profit::margin($sums[(string) $p->getKey()])] + $sums[(string) $p->getKey()])->sortByDesc('profit')->values()->all();
        $total = Profit::total($sums);
        // Whoever sees only some of the sites is not told what the rest of the business costs.
        $all = Projects::seen($business)->count() === ConProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->count();

        return ['rows' => $rows, 'total' => ['name' => (string) __('reports.total'), 'margin' => Profit::margin($total)] + $total, 'overheads' => $all ? Profit::overheads($business, $from, $to) : null, 'on_site' => array_sum(Profit::onSite($projects))];
    }

    /** @return list<array<string, mixed>> */
    public static function columns(): array
    {
        return [['key' => 'name', 'label' => (string) __('con_profit.cols.name')], ['key' => 'client', 'label' => (string) __('con_profit.cols.client')], ...self::moneyColumns(self::LIST), ['key' => 'margin', 'label' => (string) __('con_profit.cols.margin'), 'align' => 'right', 'money' => true]];
    }

    /** @return list<array<string, mixed>> */
    public static function monthColumns(): array
    {
        return [['key' => 'month', 'label' => (string) __('con_profit.cols.month')], ...self::moneyColumns(self::MONTH)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        return ['name' => (string) $row['name'], 'client' => (string) ($row['client'] ?? ''), 'margin' => $row['margin'] === null ? '—' : self::percent($row['margin'])] + self::moneyCells($row, self::LIST);
    }

    /** @param array<string, int> $sums @return array<string, string> */
    public static function monthCells(string $month, array $sums): array
    {
        return ['month' => Fmt::month($month)] + self::moneyCells($sums, self::MONTH);
    }

    /** VAT, tax and securities that did not come back stand in one column. @param array<string, mixed> $row @param list<string> $keys @return array<string, string> */
    public static function moneyCells(array $row, array $keys): array
    {
        $row['taken'] = ($row['tax'] ?? 0) + ($row['lost'] ?? 0);

        return array_combine($keys, array_map(fn (string $k) => ($row[$k] ?? null) === null ? '—' : Fmt::money((int) $row[$k]), $keys));
    }

    /** 12.5 to "১২.৫%". */
    public static function percent(float $value): string
    {
        return ($value < 0 ? '−' : '').Display::digits(rtrim(rtrim(number_format(abs($value), 1, '.', ''), '0'), '.')).'%';
    }

    /** One kind as percent of the whole cost, in words. */
    public static function part(int $sum, int $cost): string
    {
        return $cost <= 0 ? '' : self::percent(round($sum * 100 / $cost, 1));
    }

    /** What the head of a print or a file says besides. @param array<string, mixed> $report @return array<string, string> */
    public static function notes(array $report): array
    {
        $overheads = (int) ($report['overheads']['cost'] ?? 0);

        return array_filter([(string) __('con_profit.on_site') => $report['on_site'] === 0 ? null : Fmt::money($report['on_site']), (string) __('con_profit.overheads') => $overheads === 0 ? null : Fmt::money($overheads)]);
    }

    /** @param array<string, mixed> $sums @return array<string, string> */
    public static function projectNotes(ConProject $project, array $sums): array
    {
        return [(string) __('con_profit.cols.name') => $project->name, (string) __('con_profit.cols.client') => $project->party->name] + ($project->hasContract() ? [(string) __('con_profit.cols.contract') => Fmt::money($project->contract_paisa)] : []);
    }

    /** @param list<string> $keys @return list<array<string, mixed>> */
    private static function moneyColumns(array $keys): array
    {
        return array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('con_profit.cols.'.$k), 'money' => true, 'align' => 'right'], $keys);
    }
}
