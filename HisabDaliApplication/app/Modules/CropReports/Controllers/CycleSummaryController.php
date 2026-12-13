<?php

namespace App\Modules\CropReports\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Operation;
use App\Modules\CropReports\Support\CycleSummary;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M23.01 RPT-12 Crop cycle summary sheet on the web (FR-M23.01-08 to -11).
 * Added by hand. Needs agri.crop_cycle.cycle.view and .export (route
 * middleware); the money block needs core.ledger.ledger.view as well, and
 * asking for it without that key is refused (AC-M23.01-06).
 *
 * STAND-IN: the SRS makes a PDF or PNG with the M12.04 renderer (headless
 * browser, OI-113). R1 web shows a one-page print layout (A5) that the
 * browser prints or saves as PDF; PNG is the phone's job. Nothing is
 * stored and no link is made (FR-M23.01-11).
 */
class CycleSummaryController extends Controller
{
    public const KEY = 'agri.harvest.cycle_summary';

    public function show(Request $request, string $cycle): View
    {
        $business = CurrentBusiness::get();
        $user = $request->user();
        $entry = ReportRegistry::find(self::KEY);
        abort_if($entry === null, 404);
        abort_unless(ReportAccess::canView($business, $user, $entry), 403);

        $operation = Operation::query()->with(['crop', 'variety'])->where('operation_type', Operation::CROP_CYCLE)->findOrFail($cycle);

        $canMoney = Access::allows('core.ledger.ledger.view');
        $showMoney = $request->has('show_money') ? $request->boolean('show_money') : $canMoney;
        abort_if($showMoney && ! $canMoney, 422, __('crop_reports.summary.money_not_allowed'));
        $costLines = $showMoney && ($request->has('show_cost_lines') ? $request->boolean('show_cost_lines') : true);

        $language = in_array($request->query('language'), ['bn', 'en'], true) ? (string) $request->query('language') : app()->getLocale();
        app()->setLocale($language);

        $sheet = CycleSummary::build($business, $operation, $showMoney, $costLines, (string) $user->name);

        if ($request->query('format') === 'pdf') {
            Audit::record('agri.harvest.cycle_summary.downloaded', $operation, null, [], [
                'format' => 'pdf', 'language' => $language, 'show_money' => $showMoney,
            ], $business);
        }

        return view('crop_reports::cycle_summary.show', [
            'cycle' => $operation,
            'sheet' => $sheet,
            'showMoney' => $showMoney,
            'costLines' => $costLines,
            'canMoney' => $canMoney,
            'language' => $language,
            'print' => $request->query('format') === 'pdf',
        ]);
    }
}
