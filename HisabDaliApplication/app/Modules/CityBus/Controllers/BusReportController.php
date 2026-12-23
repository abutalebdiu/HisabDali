<?php

namespace App\Modules\CityBus\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\CityBus\Support\BusPeople;
use App\Modules\CityBus\Support\BusReport;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M40.03 Tickets, costs, money that did not add up, and days not run, over a time; ?export=pdf|xlsx|csv. Added by hand (batch 26). */
class BusReportController extends Controller
{
    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), BusReport::BY, true) ? (string) $request->query('by') : BusReport::BY[0];
        $vehicles = BusPeople::vehicles($business);
        $asked = $request->query('vehicle');
        $asset = is_string($asked) && Str::isUuid($asked) && isset($vehicles[$asked]) ? $asked : null;
        $entry = ReportRegistry::find(BusReport::KEY);
        $report = BusReport::of($business, $period, $by, $asset);
        $columns = BusReport::columns($by);
        $rows = array_map(BusReport::cells(...), $report['rows']);
        $totals = $rows === [] || $report['sums'] === null ? null : BusReport::cells($report['sums']);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals === null ? null : ['name' => __('reports.total')] + $totals, $format, true,
                array_filter([(string) __('city_bus.by_word') => (string) __('city_bus.by.'.$by), (string) __('city_bus.fields.asset_id') => $asset === null ? null : $vehicles[$asset]]));
        }

        return view('city_bus::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'asset' => $asset, 'vehicles' => $vehicles, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals,
            'links' => array_filter(array_map(fn (array $r) => ($r['sheet'] ?? null) === null ? null : route('panel.bus_sheets.show', $r['sheet']), $report['rows']))]);
    }
}
