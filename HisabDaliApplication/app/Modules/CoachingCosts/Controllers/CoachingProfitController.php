<?php

namespace App\Modules\CoachingCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\CoachingCosts\Support\BatchProfit;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M74.05 "ব্যাচ ধরে লাভ" (/panel/coaching_profit?share=no|students|hours, ?export=pdf|xlsx|csv). Reads only, so there is no table and nothing from the generator. Added by hand (batch 44). */
class CoachingProfitController extends Controller
{
    public function __invoke(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $share = $request->query('share');
        $f = BatchProfit::figures($business, $period->from->toDateString(), $period->to->toDateString(), is_string($share) ? $share : 'no');
        $entry = ReportRegistry::find(BatchProfit::REPORT);
        $columns = BatchProfit::columns($f);
        $cells = BatchProfit::cells($f);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $cells['rows'], $cells['totals'], $format, true, [(string) __('coaching_profit.share_title') => (string) __('coaching_profit.share.'.$f['share'])]);
        }

        return view('coaching_costs::profit', ['entry' => $entry, 'period' => $period, 'f' => $f, 'columns' => $columns, 'mayCosts' => Access::allows('education.coaching.cost.view'),
            'links' => Access::allows('education.coaching.batch.view') ? array_map(fn (array $r) => route('panel.coaching_batches.show', $r['id']), $f['rows']) : []] + $cells);
    }
}
