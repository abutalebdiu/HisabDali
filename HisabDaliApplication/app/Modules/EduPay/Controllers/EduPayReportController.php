<?php

namespace App\Modules\EduPay\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduPay\Support\PayReport;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M74.04 Pay by teacher, by batch or by month (?export=pdf|xlsx|csv). Added by hand (batch 44). */
class EduPayReportController extends Controller
{
    use PayPages;

    public function report(Request $request): View|Response
    {
        $b = self::business();
        $teachers = Teachers::all($b)->mapWithKeys(fn (EduTeacher $t) => [(string) $t->getKey() => $t->name()])->all();
        $one = is_string($request->query('teacher')) && isset($teachers[$request->query('teacher')]) ? $request->query('teacher') : null;
        $by = in_array($request->query('by'), PayReport::BY, true) ? (string) $request->query('by') : ($one === null ? 'teacher' : 'batch');
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $found = PayReport::rows($b, $period->from->toDateString(), $period->to->toDateString(), $by, $one);
        $money = ['teacher' => ['total', 'paid', 'owed'], 'batch' => ['total'], 'month' => ['total', 'paid']][$by];
        $counts = ['lessons', 'students'];
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('edu_pay.columns.'.($k === 'label' ? $by : $k)), 'money' => in_array($k, $money, true), 'numeric' => $k !== 'label'], ['label', ...$counts, ...$money]);
        $text = fn (array $r) => ['label' => $r['label']] + array_map(fn (int $n) => $n === 0 ? '' : Display::number($n), array_intersect_key($r, array_flip($counts))) + array_map(Money::show(...), array_intersect_key($r, array_flip($money)));
        $rows = array_map($text, $found);
        $totals = $found === [] ? null : $text(['label' => (string) __('reports.total')] + collect([...$counts, ...$money])->mapWithKeys(fn (string $k) => [$k => (int) array_sum(array_column($found, $k))])->all());
        $entry = ReportRegistry::find('education.coaching.pay');
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return ReportExport::respond($b, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true, $one === null ? [] : [(string) __('edu_pay.columns.teacher') => $teachers[$one]]);
        }

        return view('edu_pay::report', ['entry' => $entry, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'by' => $by, 'teachers' => $teachers, 'one' => $one, 'period' => $period, 'formats' => ReportAccess::exportFormats($b, $request->user(), $entry)]);
    }
}
