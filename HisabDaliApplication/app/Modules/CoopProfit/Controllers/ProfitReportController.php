<?php

namespace App\Modules\CoopProfit\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CoopMembers\Controllers\CoopPages;
use App\Modules\CoopProfit\Support\ProfitReport;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M49.05 Shared profit by year or member (?export=pdf|xlsx|csv). Added by hand (batch 31). */
class ProfitReportController extends Controller
{
    use CoopPages;

    public const KEY = 'community.association.profit';

    public function report(Request $request): View|Response
    {
        $business = self::business();
        $by = in_array($request->query('by'), ProfitReport::BY, true) ? (string) $request->query('by') : 'year';
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $found = $period->error ? [] : ProfitReport::rows($business, $period->from->toDateString(), $period->to->toDateString(), $by);
        $money = ProfitReport::COLUMNS[$by];
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('coop_profit.report.columns.'.($k === 'label' ? $by : $k)), 'money' => $k !== 'label', 'numeric' => $k !== 'label'], ['label', ...$money]);
        $text = fn (array $r) => ['label' => (string) $r['label']] + array_map(Money::show(...), array_intersect_key($r, array_flip($money)));
        $rows = array_map($text, $found);
        $totals = $found === [] ? null : $text(['label' => (string) __('reports.total')] + collect($money)->mapWithKeys(fn (string $k) => [$k => array_sum(array_column($found, $k))])->all());
        $entry = ReportRegistry::find(self::KEY);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && ! $period->error) {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true, []);
        }

        return view('coop_profit::report', ['entry' => $entry, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'by' => $by, 'period' => $period]);
    }
}
