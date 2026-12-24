<?php

namespace App\Modules\FlatCharges\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FlatCharges\Support\ChargeReport;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M50.02 What flats paid by month, flat or kind (?export=pdf|xlsx|csv). Added by hand (batch 31). */
class ReportController extends Controller
{
    use ChargePages;

    public const KEY = 'community.building.charges';

    public function report(Request $request): View|Response
    {
        $business = self::business();
        $by = in_array($request->query('by'), ChargeReport::BY, true) ? (string) $request->query('by') : 'month';
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $found = ChargeReport::rows($business, $period->from->toDateString(), $period->to->toDateString(), $by);
        $money = $by === 'kind' ? ['total'] : ['charge', 'reserve', 'extra', 'fine', 'total', ...($by === 'flat' ? ['owed'] : [])];
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('flat_charges.columns.'.($k === 'label' ? $by : $k)), 'money' => $k !== 'label', 'numeric' => $k !== 'label'], ['label', ...$money]);
        $text = fn (array $r) => ['label' => $r['label']] + array_map(Money::show(...), array_intersect_key($r, array_flip($money)));
        $rows = array_map($text, $found);
        $totals = $found === [] ? null : $text(['label' => (string) __('reports.total')] + collect($money)->mapWithKeys(fn (string $k) => [$k => array_sum(array_column($found, $k))])->all());
        $entry = ReportRegistry::find(self::KEY);
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true, []);
        }

        return view('flat_charges::report', $this->page('report') + ['entry' => $entry, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'by' => $by, 'period' => $period]);
    }
}
