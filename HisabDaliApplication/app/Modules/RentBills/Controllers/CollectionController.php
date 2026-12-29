<?php

namespace App\Modules\RentBills\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\RentBills\Support\CollectionReport;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M55.03 What was billed and what was taken, by house, tenant or month (?export=pdf|xlsx|csv). Added by hand (batch 34). */
class CollectionController extends Controller
{
    use BillPages;

    public const KEY = 'home.rent.collection';

    public function __invoke(Request $request): View|Response
    {
        $business = self::business();
        $by = in_array($request->query('by'), CollectionReport::BY, true) ? (string) $request->query('by') : 'house';
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $found = CollectionReport::rows($business, $period->from->toDateString(), $period->to->toDateString(), $by);
        $money = ['rent', 'bills', 'billed', 'taken', 'set_off', 'let_off'];
        // Who may not see the advances is not told that something was taken from one.
        $heading = fn (string $k) => $k === 'set_off' && ! Access::allows('home.rent.advance.view') ? 'rent_account.types.other' : 'rent_bills.report.columns.'.($k === 'label' ? $by : $k);
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => (string) __($heading($k)), 'money' => $k !== 'label', 'numeric' => $k !== 'label', 'plain' => $k === 'label' && $by === 'tenant'], ['label', ...$money]);
        $text = fn (array $r) => ['label' => $r['label']] + array_map(Money::show(...), array_intersect_key($r, array_flip($money)));
        $rows = array_map($text, $found);
        $totals = $found === [] ? null : $text(['label' => (string) __('reports.total')] + collect($money)->mapWithKeys(fn (string $k) => [$k => array_sum(array_column($found, $k))])->all());
        $entry = ReportRegistry::find(self::KEY);
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true, []);
        }

        return view('rent_bills::report', ['entry' => $entry, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'by' => $by, 'period' => $period, 'may' => self::may()]);
    }
}
