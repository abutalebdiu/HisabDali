<?php

namespace App\Modules\VetReports\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\VetReports\Support\ClinicBook;
use App\Modules\VetVisits\Support\VisitBills;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M78 Income and costs of a vet clinic: today at first, any day, a month day by day (?export=pdf|xlsx), without a name of an owner; and the visits at farms. Written by hand (batch 45): it only reads. */
class VetReportController extends Controller
{
    private const NUMBERS = ['clinic', 'farm'];

    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);
        $period = ReportPeriod::fromRequest($request, 'today');
        [$from, $until] = [$period->from->toDateString(), $period->to->toDateString()];
        $seesPay = ClinicBook::seesPay();
        $found = ClinicBook::days($business, $from, $until, $seesPay);
        // What was left would tell the pay of staff to who may not see it.
        $keys = $seesPay ? ClinicBook::KEYS : array_values(array_diff(ClinicBook::KEYS, ['left']));
        $total = ClinicBook::total($found);
        $text = fn (string $label, array $r) => ['label' => $label] + array_combine($keys, array_map(fn (string $k) => in_array($k, self::NUMBERS, true) ? Display::number($r[$k]) : Money::signed((int) $r[$k]), $keys));
        $rows = array_map(fn (array $r) => $text(Display::date(CarbonImmutable::parse((string) $r['day'])), $r), $found);
        $totals = $found === [] ? null : $text((string) __('reports.total'), $total);
        $columns = [['key' => 'label', 'label' => (string) __('vet_report.columns.day')], ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('vet_report.columns.'.$k), 'align' => 'right', 'numeric' => true] + (in_array($k, self::NUMBERS, true) ? [] : ['money' => true]), $keys)];
        $entry = ReportRegistry::find('health.vet.report');

        if (is_string($format = $request->query('export')) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true, []);
        }

        return view('vet_reports::index', [
            'entry' => $entry, 'period' => $period, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'total' => $total, 'seesPay' => $seesPay, 'oneDay' => $period->isOneDay(), 'kinds' => $kinds = ClinicBook::kinds($business, $from, $until), 'rest' => $total['fees'] - array_sum(array_column($kinds, 'sum')),
            'goods' => ClinicBook::goods($business, $from, $until), 'species' => ClinicBook::species($business, $from, $until), 'costs' => ClinicBook::headings($business, $from, $until, true, $seesPay), 'other' => ClinicBook::headings($business, $from, $until, false), 'owed' => ClinicBook::owed($business, $from, $until),
            'cost' => Access::allows('core.ledger.expense.create') && Route::has('panel.expenses.create') ? route('panel.expenses.create') : null, 'farms' => Access::allows('health.vet.visit.view'),
        ]);
    }

    /** Visits at farms: where, how far, the bill and what is owed. For who writes the visits, not only for who sees the income. */
    public function farm(Request $request): View
    {
        $business = CurrentBusiness::get();
        $day = is_string($request->query('day')) && preg_match('/^\d{4}-\d\d-\d\d$/', $request->query('day')) && strtotime($request->query('day')) !== false ? $request->query('day') : ClinicBook::today();
        $until = $request->query('week') === '1' ? CarbonImmutable::parse($day)->addDays(6)->toDateString() : $day;
        $visits = ClinicBook::atFarms($business, $day, $until);

        return view('vet_reports::farm', ['visits' => $visits, 'bills' => VisitBills::figures($business, $visits), 'day' => $day, 'week' => $until !== $day]);
    }
}
