<?php

namespace App\Modules\MosquePay\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Support\MosquePay;
use App\Modules\MosquePay\Support\PayHouses;
use App\Modules\MosquePay\Support\PayReport;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M48.03 Pay of a year by person, or by month for everybody or one person (?export=pdf|xlsx|csv). Added by hand (batch 30). */
class PayReportController extends Controller
{
    use PayPages;

    public function report(Request $request): View|Response
    {
        $business = self::business();
        $people = MosquePay::staff((string) $business->getKey())->with('party')->get()->mapWithKeys(fn (MosqueStaff $s) => [(string) $s->getKey() => $s->name()])->sort()->all();
        $person = is_string($request->query('person')) && isset($people[$request->query('person')]) ? $request->query('person') : null;
        $by = in_array($request->query('by'), PayReport::BY, true) ? (string) $request->query('by') : ($person === null ? 'person' : 'month');
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $found = PayReport::rows($business, $period->from->toDateString(), $period->to->toDateString(), $by, $person);
        $money = ['pay', 'add', 'less', 'total', 'paid', ...($by === 'person' ? ['owed'] : [])];
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => (string) PayHouses::say('columns.'.($k === 'label' ? $by : $k)), 'money' => $k !== 'label', 'numeric' => $k !== 'label'], ['label', ...$money]);
        $text = fn (array $r) => ['label' => $r['label']] + array_map(Money::show(...), array_intersect_key($r, array_flip($money)));
        $rows = array_map($text, $found);
        $totals = $found === [] ? null : $text(['label' => (string) __('reports.total')] + collect($money)->mapWithKeys(fn (string $k) => [$k => array_sum(array_column($found, $k))])->all());
        $entry = ReportRegistry::find(PayHouses::get(PayHouses::of($business))['area'].'.pay');
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true, $person === null ? [] : [(string) PayHouses::say('columns.person') => $people[$person]]);
        }

        return view('mosque_pay::report', ['entry' => $entry, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'by' => $by, 'people' => $people, 'person' => $person, 'period' => $period, 'formats' => ReportAccess::exportFormats($business, $request->user(), $entry)]);
    }
}
