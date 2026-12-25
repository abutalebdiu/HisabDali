<?php

namespace App\Modules\RentProfit\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Properties\Controllers\RentPages;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentProfit\Support\HouseProfit;
use App\Modules\RentProfit\Support\ProfitSheet;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M55.06 Profit and loss by house (/panel/rent_profit), with paper and file. By hand and not from hisab:crud: it only reads. Added by hand (batch 34). */
class RentProfitController extends Controller
{
    use RentPages;

    /** ?export=pdf|xlsx|csv. Without a time: this month. */
    public function index(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $report = HouseProfit::of($business, $period->from->toDateString(), $period->to->toDateString());
        $entry = ReportRegistry::find(ProfitSheet::KEY);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return ReportExport::respond($business, $request->user(), $entry, $period, ProfitSheet::columns(), ProfitSheet::rows($report), ProfitSheet::totals($report), $format, true, ProfitSheet::notes());
        }

        return view('rent_profit::index', ['entry' => $entry, 'period' => $period, 'report' => $report, 'times' => ProfitSheet::times(RentSettings::today()), 'may' => self::may()]);
    }
}
