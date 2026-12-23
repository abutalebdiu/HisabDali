<?php

namespace App\Modules\ConProfit\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ConProfit\Support\Profit;
use App\Modules\ConProfit\Support\ProfitReport;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M45.06 Profit and loss of the projects: all of them, and one by kind and month. Added by hand (batch 28). */
class ConProfitController extends Controller
{
    /** ?export=pdf|xlsx|csv. Without a period: from the first entry of a project until today. */
    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ProfitReport::period($business, $request);
        $report = ProfitReport::all($business, $period);
        $entry = ReportRegistry::find(ProfitReport::KEY);
        $rows = array_map(ProfitReport::cells(...), $report['rows']);
        $totals = $rows === [] ? null : ProfitReport::cells($report['total']);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return ReportExport::respond($business, $request->user(), $entry, $period, ProfitReport::columns(), $rows, $totals, $format, true, ProfitReport::notes($report));
        }

        return view('con_profit::index', ['entry' => $entry, 'period' => $period, 'columns' => ProfitReport::columns(), 'rows' => $rows, 'totals' => $totals, 'report' => $report,
            'links' => array_map(fn (array $r) => route('panel.con_profit.show', [$r['id']] + $period->query()), $report['rows'])]);
    }

    public function show(Request $request, ConProject $conProject): View|Response
    {
        abort_unless(Projects::mayUse($conProject), 404);
        $conProject->load(['party', 'operation']);
        $business = CurrentBusiness::get();
        $id = (string) $conProject->getKey();
        $period = ProfitReport::period($business, $request, $conProject);
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $sums = Profit::of($business, [$id], $from, $to)[$id];
        $months = array_map(ProfitReport::monthCells(...), array_keys($by = Profit::months($conProject, $from, $to)), $by);
        $totals = $months === [] ? null : ['month' => (string) __('reports.total')] + ProfitReport::moneyCells($sums, ProfitReport::MONTH);
        $entry = ReportRegistry::find(ProfitReport::KEY);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return ReportExport::respond($business, $request->user(), $entry, $period, ProfitReport::monthColumns(), $months, $totals, $format, true, ProfitReport::projectNotes($conProject, $sums));
        }

        return view('con_profit::show', ['project' => $conProject, 'entry' => $entry, 'period' => $period, 'sums' => $sums, 'months' => $months, 'totals' => $totals, 'columns' => ProfitReport::monthColumns(),
            'onSite' => Access::allows('service.contractor.material.view') ? Profit::onSite([$conProject])[$id] : null, 'whole' => Profit::of($business, [$id])[$id], 'today' => ProjectSettings::today()]);
    }
}
