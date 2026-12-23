<?php

namespace App\Modules\Trips\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Trips\Support\TripList;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M39.04 Income, cost and profit of trips over a time, by vehicle, trip, driver or route; ?export=pdf|xlsx|csv. Added by hand (batch 24). */
class TripReportController extends Controller
{
    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), TripList::BY, true) ? (string) $request->query('by') : TripList::BY[0];
        $filters = TripController::filters($request);
        $entry = ReportRegistry::find(TripList::REPORT);
        $report = TripList::report((string) $business->getKey(), $period, $by, $filters);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return TripList::respond($business, $request->user(), $entry, $period, $by, $report, $filters, $format);
        }

        return view('trips::trips.report', [
            'entry' => $entry, 'period' => $period, 'by' => $by, 'filters' => $filters, 'columns' => TripList::columns($by), 'rows' => array_map(TripList::cells(...), $report['rows']),
            'totals' => $report['rows'] === [] ? null : TripList::cells($report['sums']), 'links' => array_filter(array_map(fn (array $r) => $r['trip'] === null ? null : route('panel.trips.show', $r['trip']), $report['rows'])),
            'vehicles' => TripController::vehicles(), 'drivers' => TripController::drivers(true),
        ]);
    }
}
