<?php

namespace App\Modules\CoopPassbook\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CoopMembers\Controllers\CoopPages;
use App\Modules\CoopPassbook\Support\SocietyReport;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M49.04 The report of the society by month (/panel/coop_report; ?print=1 on paper, ?export=pdf|xlsx|csv). Added by hand (batch 30). */
class SocietyReportController extends Controller
{
    use CoopPages;

    public const KEY = 'community.association.society';

    /** Columns in the order of the table. */
    private const COLUMNS = ['members', 'saving_in', 'saving_out', 'saving', 'share', 'loan_given', 'loan_back', 'loan', 'fee', 'fine', 'charge', 'other_income', 'cost', 'money'];

    public function index(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $entry = ReportRegistry::find(self::KEY);
        $months = $period->error ? [] : SocietyReport::months($business, $period->from->toDateString(), $period->to->toDateString());
        // Added up, or as it stands at the end.
        $total = $months === [] ? null : array_replace(end($months), ['label' => (string) __('reports.total')], collect(SocietyReport::MOVED)->mapWithKeys(fn (string $k) => [$k => array_sum(array_column($months, $k))])->all());
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('coop_passbook.columns.'.$k), 'money' => ! in_array($k, ['label', 'members'], true), 'numeric' => $k !== 'label'], ['label', ...self::COLUMNS]);
        $text = fn (array $r) => ['label' => (string) $r['label'], 'members' => Display::number($r['members'])] + array_map(Money::show(...), array_intersect_key($r, array_flip(array_diff(self::COLUMNS, ['members']))));
        $rows = array_map($text, $months);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && ! $period->error) {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $total === null ? null : $text($total), $format, true, []);
        }

        if ($request->boolean('print') && $total !== null) {
            $layout = PrintLayout::for($business, 'invoice', paper: 'a4');

            return view('coop_passbook::print.report', ['layout' => ['language' => app()->getLocale()] + $layout, 'title' => __('coop_passbook.report.title'), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')), 'columns' => $columns, 'rows' => $rows, 'total' => $text($total), 'period' => $period]);
        }

        return view('coop_passbook::report', ['entry' => $entry, 'columns' => $columns, 'rows' => $rows, 'total' => $total, 'totals' => $total === null ? null : $text($total), 'period' => $period, 'formats' => ReportAccess::exportFormats($business, $request->user(), $entry)]);
    }
}
