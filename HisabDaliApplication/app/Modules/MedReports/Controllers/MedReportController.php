<?php

namespace App\Modules\MedReports\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\MedReports\Support\MedBook;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M83 Sales, profit and losses of a pharmacy: today at first, any day, a month day by day (?export=pdf|xlsx). Written by hand (batch 46): it only reads. */
class MedReportController extends Controller
{
    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);
        $period = ReportPeriod::fromRequest($request, 'today');
        [$from, $until] = [$period->from->toDateString(), $period->to->toDateString()];
        $seesPay = MedBook::seesPay();
        $found = MedBook::days($business, $from, $until, $seesPay);
        // What was left would tell the pay of staff to who may not see it.
        $keys = $seesPay ? MedBook::KEYS : array_values(array_diff(MedBook::KEYS, ['left']));
        $total = MedBook::total($found);
        $text = fn (string $label, array $r) => ['label' => $label] + array_combine($keys, array_map(fn (string $k) => Money::signed((int) $r[$k]), $keys));
        $rows = array_map(fn (array $r) => $text(Display::date(CarbonImmutable::parse((string) $r['day'])), $r), $found);
        $totals = $found === [] ? null : $text((string) __('reports.total'), $total);
        $columns = [['key' => 'label', 'label' => (string) __('med_report.columns.day')], ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('med_report.columns.'.$k), 'align' => 'right', 'numeric' => true, 'money' => true], $keys)];
        $entry = ReportRegistry::find('commerce.pharmacy.report');

        if (is_string($format = $request->query('export')) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true, []);
        }

        $by = in_array($request->query('by'), MedBook::BY, true) ? (string) $request->query('by') : 'medicine';
        // One more than is shown, so that the page can say there are others.
        $parts = MedBook::parts($business, $from, $until, $by, 31);
        $all = count($parts) <= 30;
        $parts = array_slice($parts, 0, 30);

        return view('med_reports::index', [
            'entry' => $entry, 'period' => $period, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'total' => $total, 'seesPay' => $seesPay, 'oneDay' => $period->isOneDay(),
            'by' => $by, 'parts' => $parts, 'rest' => $total['sold'] - array_sum(array_column($parts, 'sum')), 'all' => $all, 'money' => MedBook::moneyBy($business, $from, $until), 'costs' => MedBook::costs($business, $from, $until, $seesPay),
            'losses' => MedBook::losses($business, $from, $until), 'companies' => MedBook::companies($business, $until), 'owed' => MedBook::owed($business, $from, $until), 'query' => array_filter($request->only(['period', 'from', 'to']), is_string(...)),
            'links' => array_filter([
                'returns' => Access::allows('commerce.pharmacy.return.view') ? route('panel.med_returns.index') : null, 'companies' => Access::allows('commerce.pharmacy.company.view') ? route('panel.company_dues.index') : null,
                'cost' => Access::allows('core.ledger.expense.create') && Route::has('panel.expenses.create') ? route('panel.expenses.create') : null,
            ]),
        ]);
    }
}
