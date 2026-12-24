<?php

namespace App\Modules\Funds\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Funds\Support\FundReport;
use App\Modules\Funds\Support\FundSheet;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M48.05 The accounts by fund for a month or a year (/panel/funds/report): page, print, Excel. Added by hand (batch 30). */
class FundReportController extends Controller
{
    use SaysNo;

    public const KEY = 'community.mosque.funds';

    public function __invoke(Request $request): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $rows = FundReport::month(self::business(), $period->from->toDateString(), $period->to->toDateString());
        $sheet = FundSheet::of($rows);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return ReportExport::respond(self::business(), $request->user(), ReportRegistry::find(self::KEY), $period, $sheet['columns'], $sheet['rows'], $sheet['totals'], $format, true);
        }

        return view('funds::report', ['entry' => ReportRegistry::find(self::KEY), 'period' => $period, 'funds' => $rows, 'whole' => FundReport::whole($rows)] + $sheet);
    }
}
