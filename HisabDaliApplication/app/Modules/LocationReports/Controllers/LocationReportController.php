<?php

namespace App\Modules\LocationReports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LocationReports\Models\LocationStat;
use App\Modules\LocationReports\Support\LocationMetrics;
use App\Modules\LocationReports\Support\LocationReportSettings;
use App\Modules\LocationReports\Support\LocationTree;
use App\Modules\LocationReports\Support\PlatformExport;
use App\Modules\LocationReports\Support\PlatformLocationReport;
use App\Modules\LocationReports\Support\StatsPeriods;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * M23.04 RPT-15 Location-wise platform report (PG-D22). Added by hand; read
 * only. Route key admin.report.view (the SRS names admin.location_report.view;
 * the existing key of the admin menu is used). Export (?export=csv|xlsx)
 * uses the same key until admin.report.export exists (SHARED CHANGES).
 * Every number comes from report_location_stats (FR-M23.04-01).
 */
class LocationReportController extends Controller
{
    public const KEY = 'core.report.platform_by_location';

    public function index(Request $request): Response
    {
        $f = PlatformLocationReport::filters($request->query());
        $data = PlatformLocationReport::build($f);

        if ($format = $request->query('export')) {
            abort_unless(in_array($format, ['csv', 'xlsx'], true), 422, __('location_reports.msg.format_not_allowed'));

            return $this->export($f, $data, (string) $format);
        }

        return response()->view('location_reports::location_report.index', [
            'f' => $f,
            'data' => $data,
            'kinds' => LocationStat::KINDS,
            'periodOptions' => StatsPeriods::options($f['period']['kind']),
            'metricOptions' => array_map(fn ($key) => LocationMetrics::label($key), array_combine(array_keys(LocationMetrics::all()), array_keys(LocationMetrics::all()))),
            'businessTypes' => PlatformLocationReport::businessTypes(),
            'crops' => PlatformLocationReport::crops(),
            'breadcrumb' => LocationTree::breadcrumb($f['parent']),
        ]);
    }

    private function export(array $f, array $data, string $format): Response
    {
        $min = $data['min'];
        $header = array_merge([__('location_reports.platform.area'), __('location_reports.platform.crop')], array_map(fn ($m) => LocationMetrics::label($m), $f['metrics']));
        $rows = [];

        foreach ($data['rows'] as $row) {
            $rows[] = array_merge([$row['name'], ''], array_map(fn ($m) => PlatformLocationReport::text($row['cells'][$m], $m, $min, true), $f['metrics']));

            foreach ($row['dims'] as $dim => $cells) {
                $rows[] = array_merge([$row['name'], PlatformLocationReport::dimensionLabel($dim)], array_map(fn ($m) => isset($cells[$m]) ? PlatformLocationReport::text($cells[$m], $m, $min, true) : '', $f['metrics']));
            }
        }

        $rows[] = array_merge([$f['parent'] ? LocationTree::label($f['parent']) : __('location_reports.platform.bangladesh'), __('location_reports.platform.total')], array_map(fn ($m) => PlatformLocationReport::text($data['total'][$m], $m, $min, true), $f['metrics']));

        if (count($rows) > (int) LocationReportSettings::get('export_max_rows')) {
            return back()->with('error', __('location_reports.msg.too_many_rows', ['max' => (int) LocationReportSettings::get('export_max_rows')]));
        }

        // admin.location_report.exported: filters, format and rows only (FR-M23.04-09).
        Audit::record('admin.location_report.exported', null, null, [], [
            'period_kind' => $f['period']['kind'],
            'period_key' => $f['period']['key'],
            'parent' => $f['parent'] ? $f['parent_level'].':'.$f['parent']->getKey() : null,
            'level' => $f['level'],
            'business_type' => $f['business_type'],
            'metrics' => $f['metrics'],
            'crop' => $f['crop'],
            'format' => $format,
            'rows' => count($rows),
        ], false, null, 'admin');

        return PlatformExport::respond($format, 'location-'.$f['period']['key'].'-'.$f['level'], $header, $rows);
    }
}
