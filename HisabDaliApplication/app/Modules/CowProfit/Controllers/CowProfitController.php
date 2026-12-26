<?php

namespace App\Modules\CowProfit\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CowProfit\Support\CowProfitReport;
use App\Modules\CowProfit\Support\CowProfitSettings;
use App\Modules\CowProfit\Support\CowResults;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\LivestockBooks\Support\UnitMoney;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M58.06 Profit by cow: all side by side for a month or other days, and one cow by month. Added by hand (batch 36). */
class CowProfitController extends Controller
{
    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $book = CowResults::of($business, $period->from->toDateString(), $period->to->toDateString());
        $common = $request->query('common') === '1' && $book['sharers'] > 0;

        if (filled($format = $request->query('export')) && is_string($format)) {
            return CowProfitReport::respond($business, $request->user(), $period, $book, $common, $format);
        }

        return view('cow_profit::index', [
            'period' => $period, 'book' => $book, 'common' => $common, 'behind' => CowResults::behind($business),
            'formats' => $book['rows']->isEmpty() ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(CowProfitReport::KEY)),
        ]);
    }

    public function show(string $cow): View
    {
        $business = CurrentBusiness::get();
        $unit = Cows::find($business, $cow);

        return view('cow_profit::show', [
            'cow' => $unit, 'group' => Cows::group($unit), 'days' => Cows::daysInMilk($unit), 'months' => CowResults::year($business, $unit), 'behind' => CowResults::behind($business)[(string) $unit->getKey()] ?? null,
            'whole' => UnitMoney::of($business, null, CowProfitSettings::today())['u-'.$unit->getKey()] ?? UnitMoney::NONE, 'lines' => UnitMoney::lines($business, $unit, null, null, CowProfitSettings::today(), (int) CowProfitSettings::get('last_lines')),
        ]);
    }
}
