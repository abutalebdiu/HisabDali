<?php

namespace App\Modules\LaundryWork\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\LaundryPrices\Support\LaundryWords;
use App\Modules\LaundryWork\Requests\WorkSettingsRequest;
use App\Modules\LaundryWork\Support\WorkBoard;
use App\Modules\LaundryWork\Support\WorkReport;
use App\Modules\LaundryWork\Support\WorkSteps;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M43.03 The board of the work, the same on paper, clothes nobody came for, the report and the steps of the laundry. Added by hand (batch 27). */
class LaundryWorkController extends Controller
{
    /** ?group=late|today|tomorrow|later|ready shows one part whole. */
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $only = in_array($request->query('group'), WorkBoard::GROUPS, true) ? (string) $request->query('group') : null;
        $groups = WorkBoard::groups($business, $only);

        return view('laundry_work::work.index', [
            'groups' => $groups, 'only' => $only, 'steps' => WorkSteps::of($business), 'may' => Access::allows('service.laundry.work.manage'), 'marked' => $only === null ? WorkBoard::marked($business) : collect(),
            'uncollected' => $only === null ? WorkBoard::uncollected($business)->count() : 0, 'days' => WorkBoard::days($business),
        ]);
    }

    /** What has to be done today, on paper: late, today and tomorrow. No mobile. */
    public function print(): View
    {
        $business = CurrentBusiness::get();
        $groups = [];

        foreach (['late', 'today', 'tomorrow'] as $key) {
            $groups[$key] = WorkBoard::full(WorkBoard::part($business, $key)->orderBy('due_on')->orderByRaw('due_at NULLS LAST')->orderBy('serial'))->limit(300)->get();
        }

        return view('laundry_work::work.print', ['business' => $business, 'groups' => $groups, 'today' => LaundryWords::today()]);
    }

    public function uncollected(): View
    {
        $business = CurrentBusiness::get();

        return view('laundry_work::work.uncollected', ['orders' => WorkBoard::full(WorkBoard::uncollected($business))->paginate((int) LaundrySettings::get('per_page')), 'days' => WorkBoard::days($business)]);
    }

    /** ?by=day|step|member, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), WorkReport::BY, true) ? (string) $request->query('by') : WorkReport::BY[0];
        $entry = ReportRegistry::find(WorkReport::REPORT);
        $report = WorkReport::report($business, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return WorkReport::respond($business, $request->user(), $entry, $period, $by, $report, $format);
        }

        return view('laundry_work::work.report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => WorkReport::columns($by), 'rows' => array_map(fn (array $r) => WorkReport::cells($r, $by), $report['rows']), 'totals' => $report['sums'] === null ? null : WorkReport::cells($report['sums'], $by)]);
    }

    public function settings(): View
    {
        $business = CurrentBusiness::get();

        return view('laundry_work::work.settings', ['steps' => WorkSteps::of($business), 'days' => WorkBoard::days($business), 'months' => (int) LaundrySettings::of($business)['trip_keep_months']]);
    }

    public function saveSettings(WorkSettingsRequest $request): RedirectResponse
    {
        LaundrySettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.laundry_work.settings')->with('success', __('laundry_work.done.settings'));
    }

    /** "১২৩ (করিম)": how messages call an order. */
    public static function called(LaundryOrder $order): string
    {
        return $order->number().(filled($order->customer_name) ? ' ('.$order->customer_name.')' : '');
    }

    public static function count(int $n): string
    {
        return Display::number($n);
    }
}
