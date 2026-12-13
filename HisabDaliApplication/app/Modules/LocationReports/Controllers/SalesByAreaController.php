<?php

namespace App\Modules\LocationReports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LocationReports\Support\SalesByArea;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M23.04 RPT-14 Sales and receivables by area (PG-A57 tab "এলাকা", PG-W19).
 * Added by hand; read only (export writes the registry's "report.exported").
 * The route key core.report.area.view is the first gate; the registry entry
 * (ReportAccess) checks the module switch (core.sales) and the same key.
 * Without the money key the money columns leave the rows (FR-M23.06-07).
 * Online only (FR-M23.04-13).
 */
class SalesByAreaController extends Controller
{
    public const KEY = 'core.report.sales_by_area';

    public function index(Request $request): Response|View
    {
        $business = CurrentBusiness::get();
        $user = $request->user();
        $entry = ReportRegistry::find(self::KEY);

        ReportAccess::authorize($business, $user, $entry);

        $period = ReportPeriod::fromRequest($request, 'this_month');
        $money = ReportAccess::canSeeMoney($business, $user, $entry);
        $level = SalesByArea::level($request->query('level'));
        $columns = SalesByArea::columns($level);
        $visible = array_values(array_filter($columns, fn ($c) => $money || ! ($c['money'] ?? false)));
        $keys = array_flip(array_column($visible, 'key'));

        $data = $period->error ? null : SalesByArea::build($business, $period->from->toDateString(), $period->to->toDateString(), $level);
        [$rows, $totals] = $data ? SalesByArea::present($data) : [[], null];
        // The server leaves money out of the rows, it does not merely hide it.
        $rows = array_map(fn (array $r) => array_intersect_key($r, $keys), $rows);
        $totals = $totals === null ? null : array_intersect_key($totals, $keys);

        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $data !== null) {
            return ReportExport::respond($business, $user, $entry, $period, $visible, $rows, $totals, $format, $money, [
                __('location_reports.area.level') => __('location_reports.levels.'.$level),
            ]);
        }

        return view('location_reports::sales_by_area.index', [
            'entry' => $entry,
            'period' => $period,
            'level' => $level,
            'levels' => SalesByArea::levels(),
            'columns' => $visible,
            'rows' => $rows,
            'totals' => $rows === [] ? null : $totals,
            'money' => $money,
            'unknownParties' => $data['unknown_parties'] ?? 0,
            'empty' => $data !== null && $rows === [],
        ]);
    }
}
