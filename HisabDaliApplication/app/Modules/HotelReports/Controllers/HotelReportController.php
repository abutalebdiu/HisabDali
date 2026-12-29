<?php

namespace App\Modules\HotelReports\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\HotelReports\Support\Occupancy;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M69.06 How full the rooms were and what they brought. Reads only, so there is no table and nothing from the generator. Added by hand (batch 41). */
class HotelReportController extends Controller
{
    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), Occupancy::BY, true) ? (string) $request->query('by') : Occupancy::BY[0];
        $entry = ReportRegistry::find(Occupancy::REPORT);
        $money = Access::allows('service.hotel.bill.view');
        $report = Occupancy::report($business, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return Occupancy::respond($business, $request->user(), $entry, $period, $by, $report, $money, $format);
        }

        $all = $by === 'source' ? Occupancy::report($business, $period, 'month')['sums'] : $report['sums'];
        // Sums do not even reach the page of who may not see them.
        $bare = fn (array $cells) => $money ? $cells : array_diff_key($cells, ['income' => 1, 'average' => 1, 'each' => 1]);

        return view('hotel_reports::index', ['entry' => $entry, 'period' => $period, 'by' => $by, 'money' => $money, 'all' => $money || $all === null ? $all : ['income' => 0] + $all, 'books' => $money ? Occupancy::books($business, $period) : null, 'mayAgents' => Access::allows('service.hotel.agent.view'), 'unpriced' => $report['unpriced'],
            'columns' => array_values(array_filter(Occupancy::columns($by), fn (array $c) => $money || ! ($c['money'] ?? false))), 'rows' => array_map(fn (array $r) => $bare(Occupancy::cellsOf($r, $by)), $report['rows']), 'totals' => $report['sums'] === null ? null : ['name' => (string) __('reports.total')] + $bare(Occupancy::cellsOf($report['sums'], $by))]);
    }
}
