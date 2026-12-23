<?php

namespace App\Modules\FreeProfit\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FreeProfit\Support\ForeignReport;
use App\Modules\FreeProfit\Support\Profit;
use App\Modules\FreeProfit\Support\ProfitReport;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M47.06 Profit by project, client, source, month and year; one project; money from abroad for the tax adviser. Added by hand (batch 29). */
class FreeProfitController extends Controller
{
    /** ?by=…&export=pdf|xlsx|csv. Without a period: from the first entry until today. */
    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $by = in_array($request->query('by'), ProfitReport::BY, true) ? (string) $request->query('by') : 'project';
        $period = ProfitReport::period($business, $request);
        $report = ProfitReport::by($business, $period, $by);
        $entry = ReportRegistry::find(ProfitReport::KEY);
        $rows = array_map(ProfitReport::cells(...), $report['rows']);
        $totals = $rows === [] ? null : ProfitReport::cells($report['total']);

        if (($format = self::format($request, $period)) !== null) {
            return ReportExport::respond($business, $request->user(), $entry, $period, ProfitReport::columns($by), $rows, $totals, $format, true, ProfitReport::notes($report));
        }

        return view('free_profit::index', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => ProfitReport::columns($by), 'rows' => $rows, 'totals' => $totals, 'report' => $report,
            'links' => $by === 'project' ? array_map(fn (array $r) => route('panel.free_profit.show', [$r['id']] + $period->query()), $report['rows']) : [], 'foreign' => ProfitReport::seesAll($business)]);
    }

    public function show(Request $request, FreeProject $freeProject): View|Response
    {
        abort_unless(Projects::mayUse($freeProject), 404);
        $freeProject->load(['party', 'operation']);
        $business = CurrentBusiness::get();
        $period = ProfitReport::period($business, $request, $freeProject);
        $months = Profit::table($business, [(string) $freeProject->getKey()], $period->from->toDateString(), $period->to->toDateString())[(string) $freeProject->getKey()] ?? [];
        $sums = Profit::sum($months);
        $rows = array_map(ProfitReport::cells(...), ProfitReport::months($months));
        $totals = $rows === [] ? null : ProfitReport::cells(['name' => (string) __('reports.total')] + $sums);
        $entry = ReportRegistry::find(ProfitReport::KEY);

        if (($format = self::format($request, $period)) !== null) {
            return ReportExport::respond($business, $request->user(), $entry, $period, ProfitReport::columns('month'), $rows, $totals, $format, true, [(string) __('free_profit.by.project') => $freeProject->name, (string) __('free_profit.by.client') => $freeProject->party->name]);
        }

        return view('free_profit::show', ['project' => $freeProject, 'entry' => $entry, 'period' => $period, 'sums' => $sums, 'rows' => $rows, 'totals' => $totals, 'columns' => ProfitReport::columns('month')]);
    }

    /** Money from abroad, a fiscal year at a time. */
    public function foreign(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        // It is of the whole business: not for somebody who sees only some projects.
        abort_unless(ProfitReport::seesAll($business), 403);
        $period = ReportPeriod::fromRequest($request, 'this_fy');
        $format = self::format($request, $period);
        $report = ForeignReport::of($business, $period, $format === null);
        $settings = FreeSettings::of($business);
        $entry = ReportRegistry::find(ForeignReport::KEY);
        $rows = $report['rows']->map(ForeignReport::cells(...))->all();
        $totals = $rows === [] ? null : ForeignReport::totals($report);

        if ($format !== null) {
            return ReportExport::respond($business, $request->user(), $entry, $period, ForeignReport::columns(), $rows, $totals, $format, true, ForeignReport::notes($report, $settings));
        }

        return view('free_profit::foreign', ['entry' => $entry, 'period' => $period, 'report' => $report, 'columns' => ForeignReport::columns(), 'rows' => $rows, 'totals' => $totals, 'links' => $report['rows']->pluck('link')->all(), 'settings' => $settings, 'mayNote' => Access::allows(Projects::MANAGE), 'today' => FreeSettings::today()]);
    }

    /** What the tax adviser said, in words. Nothing in the software follows from it. */
    public function adviser(Request $request): RedirectResponse
    {
        abort_unless(ProfitReport::seesAll(CurrentBusiness::get()), 403);
        $request->merge(['adviser_words' => BanglaInput::text($request->input('adviser_words')), 'adviser_name' => BanglaInput::text($request->input('adviser_name'))]);
        $data = $request->validate(['adviser_words' => ['nullable', ...FieldRules::longText(1000)], 'adviser_name' => ['nullable', 'required_with:adviser_words', ...FieldRules::shortText(100)], 'adviser_on' => ['nullable', 'required_with:adviser_words', ...FieldRules::businessDate()]], attributes: (array) __('free_profit.adviser.fields'));
        $empty = blank($data['adviser_words'] ?? null);
        FreeSettings::save(CurrentBusiness::get(), ['adviser_words' => $empty ? null : $data['adviser_words'], 'adviser_name' => $empty ? null : $data['adviser_name'], 'adviser_on' => $empty ? null : $data['adviser_on']]);

        return redirect()->route('panel.free_profit.foreign')->with('success', __('free_profit.adviser.done'));
    }

    private static function format(Request $request, ReportPeriod $period): ?string
    {
        $format = $request->query('export');

        return is_string($format) && $format !== '' && $period->error === null ? $format : null;
    }
}
