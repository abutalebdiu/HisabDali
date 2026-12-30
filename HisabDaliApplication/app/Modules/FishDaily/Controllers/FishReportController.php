<?php

namespace App\Modules\FishDaily\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FishDaily\Support\FishBook;
use App\Modules\FishDaily\Support\FishDailySettings;
use App\Modules\FishDaily\Support\Ponds;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M85.03 What went into the ponds, by month and by cycle; the money only for who may see profit. Written by hand (batch 47). */
class FishReportController extends Controller
{
    use FishPages;

    public function index(Request $request): View|Response
    {
        $business = $this->business();
        $only = is_string($request->query('batch')) ? Ponds::cycle($business, $request->query('batch')) : null;
        // Of one cycle its whole time, unless he asks for less.
        $period = $only !== null && blank($request->query('period'))
            ? ReportPeriod::make('custom', $only->operation->starts_on->toDateString(), $only->isRunning() ? FishDailySettings::today() : ($only->operation->ends_on?->toDateString() ?? FishDailySettings::today()))
            : ReportPeriod::fromRequest($request, 'this_month');
        $book = FishBook::of($business, $period->from->toDateString(), $period->to->toDateString(), $only);
        $money = Access::allows('agri.livestock.profit.view');

        if (filled($format = $request->query('export')) && is_string($format)) {
            return FishBook::respond($business, $request->user(), $period, $book, $money, $only, $format);
        }

        return view('fish_daily::report.index', ['book' => $book, 'period' => $period, 'only' => $only, 'money' => $money, 'cycles' => Ponds::cycles($business)->mapWithKeys(fn (LivestockBatch $b) => [(string) $b->getKey() => Ponds::name($b)])->all(), 'formats' => $book['rows'] === [] ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(FishBook::KEY))]);
    }
}
