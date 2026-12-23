<?php

namespace App\Modules\PressStock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PressStock\Support\PaperStock;
use App\Modules\PressStock\Support\StockReport;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M46.04 Reports: paper and ink by job and by item, what jobs cost. On the page, on paper, in Excel. Added by hand (batch 29). */
class PressStockReportController extends Controller
{
    public function report(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $by = in_array($request->query('by'), StockReport::BY, true) ? (string) $request->query('by') : StockReport::BY[0];
        [$from, $until] = [$period->from->toDateString(), $period->to->toDateString()];
        $data = $by === 'job' ? StockReport::byJob($business, $from, $until) : StockReport::byItem($business, $from, $until);
        $sees = PaperStock::seesValue();

        return $this->answer($request, 'press_stock::report', StockReport::USED, $period, StockReport::columns($by), $data, $sees, ['by' => $by]);
    }

    public function costs(Request $request): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'this_year');

        return $this->answer($request, 'press_stock::costs', StockReport::COSTS, $period, StockReport::costColumns(), StockReport::costs(CurrentBusiness::get(), $period->from->toDateString(), $period->to->toDateString()), true, []);
    }

    /** @param list<array<string, mixed>> $columns @param array{rows: list<array<string, string>>, totals: ?array<string, string>, jobs?: list<string>} $data @param array<string, mixed> $more */
    private function answer(Request $request, string $view, string $key, ReportPeriod $period, array $columns, array $data, bool $money, array $more): View|Response
    {
        $entry = ReportRegistry::find($key);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return ReportExport::respond(CurrentBusiness::get(), $request->user(), $entry, $period, $columns, $data['rows'], $data['totals'], $format, $money);
        }

        $links = Access::allows('service.press.job.view') ? array_map(fn (string $id) => route('panel.press_jobs.show', $id), $data['jobs'] ?? []) : [];

        return view($view, $more + ['entry' => $entry, 'period' => $period, 'columns' => $columns, 'rows' => $data['rows'], 'totals' => $data['totals'], 'money' => $money, 'links' => $links]);
    }
}
