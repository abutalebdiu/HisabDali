<?php

namespace App\Modules\CropReports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CropCycles\Support\CropSeasons;
use App\Modules\CropReports\Support\CropReportSettings;
use App\Modules\CropReports\Support\CropResults;
use App\Modules\CropReports\Support\CropResultsTable;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * M23.01 RPT-11 "ফসলের খরচ ও ফলন" (PG-A56 / PG-W19 tab). Added by hand; read
 * only. Declared by agri.harvest in ../reports.php and listed by the report
 * hub (M23.06). Filters of M08.04 with group_by cycle, crop, plot, season
 * and crop_year (FR-M23.01-01 to -05); export by ?export=pdf|xlsx|csv
 * through the registry's ReportExport (FR-M23.01-06). Users without
 * core.ledger.ledger.view get quantities only (FR-M08.04-17); the money
 * columns are never computed into their rows.
 */
class CropResultsController extends Controller
{
    public const KEY = 'agri.harvest.crop_results';

    public function index(Request $request): Response
    {
        $business = CurrentBusiness::get();
        $user = $request->user();
        $entry = ReportRegistry::find(self::KEY);
        abort_if($entry === null, 404);
        abort_unless(ReportAccess::canView($business, $user, $entry), 403);

        $money = ReportAccess::canSeeMoney($business, $user, $entry);
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $f = CropResults::filters($request->query());
        $units = CropResults::units($business);
        $asOf = CarbonImmutable::now('Asia/Dhaka');

        [$cycles, $notInCycle] = ProfitService::snapshot(fn () => [
            CropResults::cycles($business, $f, $asOf->toDateString()),
            $money && $f['crop_year'] !== null && $f['group_by'] !== 'crop_year' ? CropResults::notInAnyCycle($business, $f['crop_year'], $asOf->toDateString()) : 0,
        ]);

        $table = CropResultsTable::build($business, $f, $cycles, $units, $money, $notInCycle);

        if ($format = $request->query('export')) {
            $format = (string) $format;
            abort_unless(in_array($format, (array) ($entry['formats'] ?? []), true), 422, __('crop_reports.msg.format_not_allowed'));
            abort_unless(ReportAccess::canExport($business, $user, $entry, $format), 403);

            if ($table['empty']) {
                return back()->with('error', __('crop_reports.msg.empty'));
            }

            if (count($table['rows']) > (int) CropReportSettings::get('export_max_rows')) {
                return back()->with('error', __('crop_reports.msg.too_many_rows', ['max' => (int) CropReportSettings::get('export_max_rows')]));
            }

            return ReportExport::respond($business, $user, $entry, $period, $table['columns'], $table['rows'], $table['totals'], $format, $money, $this->filterSummary($f));
        }

        $formats = array_values(array_filter((array) ($entry['formats'] ?? []), fn ($fmt) => ReportAccess::canExport($business, $user, $entry, (string) $fmt)));

        return response()->view('crop_reports::crop_results.index', [
            'business' => $business,
            'entry' => $entry,
            'f' => $f,
            'table' => $table,
            'money' => $money,
            'units' => $units,
            'formats' => $table['empty'] ? [] : $formats,
            'asOf' => $asOf,
            'cycles' => $cycles,
            'years' => array_values(array_unique(array_merge(CropResults::yearsWithCycles($business), [CropResults::currentCropYear()]))),
            'seasons' => CropSeasons::options(),
            'crops' => CropResults::cropOptions($business),
            'plots' => CropResults::plotOptions($business),
            'groups' => CropReportSettings::list('group_by'),
        ]);
    }

    /** Filters as written in the export header and audit (no amounts). */
    private function filterSummary(array $f): array
    {
        return array_filter([
            'group_by' => $f['group_by'],
            'crop_year' => $f['group_by'] === 'crop_year' ? implode(',', $f['years']) : $f['crop_year'],
            'season' => $f['season'],
            'crop_id' => $f['crop_id'],
            'asset_id' => $f['asset_id'],
            'status' => implode(',', $f['statuses']),
        ], fn ($v) => $v !== null && $v !== '');
    }
}
