<?php

namespace App\Modules\FreeTeam\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeTeam\Support\Earnings;
use App\Modules\FreeTeam\Support\TeamReport;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M47.04 What the team earned and got by person, project or month (?export=pdf|xlsx|csv). Added by hand (batch 29). */
class TeamReportController extends Controller
{
    use TeamPages;

    public const KEY = 'service.freelance.team';

    public function report(Request $request): View|Response
    {
        $business = self::business();
        $by = in_array($request->query('by'), TeamReport::BY, true) ? (string) $request->query('by') : 'person';
        $period = ReportPeriod::fromRequest($request);
        $projects = Projects::seen($business)->pluck('free_projects.id')->map(strval(...))->all();
        $found = TeamReport::rows($business, $projects, $period->from->toDateString(), $period->to->toDateString(), $by);
        $money = ['hours', 'piece', 'percent', 'total', ...($by === 'project' ? [] : ['paid']), ...($by === 'month' ? [] : ['owed'])];
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('free_team.columns.'.($k === 'label' ? $by : $k)), 'money' => in_array($k, $money, true), 'numeric' => $k !== 'label'], ['label', 'minutes', ...$money]);
        $text = fn (array $r) => ['label' => $r['label'], 'minutes' => $r['minutes'] > 0 ? Earnings::time($r['minutes']) : '—'] + array_map(Money::show(...), array_intersect_key($r, array_flip($money)));
        $rows = array_map($text, $found);
        $totals = $found === [] ? null : $text(['label' => (string) __('reports.total')] + collect(['minutes', ...$money])->mapWithKeys(fn (string $k) => [$k => array_sum(array_column($found, $k))])->all());
        $entry = ReportRegistry::find(self::KEY);
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true, []);
        }

        return view('free_team::report', ['entry' => $entry, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'by' => $by, 'period' => $period, 'formats' => ReportAccess::exportFormats($business, $request->user(), $entry)]);
    }
}
