<?php

namespace App\Modules\CoopSavings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CoopSavings\Support\SavingReport;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M49.02 Savings, paying back and fines by month, group or member (?export=pdf|xlsx|csv). Added by hand (batch 30). */
class SavingReportController extends Controller
{
    use SavingPages;

    public const KEY = 'community.association.savings';

    public function report(Request $request): View|Response
    {
        $business = self::business();
        $by = in_array($request->query('by'), SavingReport::BY, true) ? (string) $request->query('by') : 'month';
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $found = SavingReport::rows($business, $period->from->toDateString(), $period->to->toDateString(), $by);
        $money = ['in', 'old', 'out', 'net', 'fine', ...($by === 'month' ? [] : ['balance'])];
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('coop_savings.columns.'.($k === 'label' ? $by : $k)), 'money' => $k !== 'label', 'numeric' => $k !== 'label'], ['label', ...$money]);
        $text = fn (array $r) => ['label' => $r['label']] + array_map(Money::show(...), array_intersect_key($r, array_flip($money)));
        $rows = array_map($text, $found);
        $totals = $found === [] ? null : $text(['label' => (string) __('reports.total')] + collect($money)->mapWithKeys(fn (string $k) => [$k => array_sum(array_column($found, $k))])->all());
        $entry = ReportRegistry::find(self::KEY);
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true, []);
        }

        return view('coop_savings::report', $this->page('report') + ['entry' => $entry, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'by' => $by, 'period' => $period, 'total' => Savings::total($business)]);
    }
}
