<?php

namespace App\Modules\DairyCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DairyCosts\Support\CostsReport;
use App\Modules\DairyCosts\Support\CowCosts;
use App\Modules\DairyCosts\Support\DairyCostSettings;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\LivestockBooks\Support\UnitMoney;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M58.04 What the cows cost in a month or other days: all of them, and one. Added by hand (batch 35). */
class DairyCostController extends Controller
{
    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $book = CowCosts::of($business, $period->from->toDateString(), $period->to->toDateString());

        if (filled($format = $request->query('export')) && is_string($format)) {
            return CostsReport::respond($business, $request->user(), $period, $book, $format);
        }

        return view('dairy_costs::costs.index', ['period' => $period, 'book' => $book, 'formats' => $book['running'] === 0 ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(CostsReport::KEY))]);
    }

    public function show(Request $request, string $cow): View
    {
        $business = CurrentBusiness::get();
        $unit = Cows::find($business, $cow);
        $period = ReportPeriod::fromRequest($request, 'this_month');
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];

        return view('dairy_costs::costs.show', ['cow' => $unit, 'period' => $period, 'money' => CowCosts::one($business, $unit, $from, $to), 'lines' => UnitMoney::lines($business, $unit, null, $from, $to, (int) DairyCostSettings::get('last_lines'))->filter(fn (object $l) => ! $l->income)->values()]);
    }
}
