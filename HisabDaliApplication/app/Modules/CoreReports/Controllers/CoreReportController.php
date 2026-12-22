<?php

namespace App\Modules\CoreReports\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\CoreReportsSettings;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M23.02 The report controller pattern of the registry contract (M23.06),
 * shared by the stock, sales, expense, dues, trial balance and account
 * statement reports. Added by hand. Read only: reading writes no audit
 * event; ReportExport writes "report.exported" for each file.
 *
 *  1. open(): the registry entry; 403/404 by ReportAccess (module off →
 *     MODULE_DISABLED text, otherwise FORBIDDEN; FR-M23.06-06); the period;
 *     whether the reader may see money (FR-M23.06-07).
 *  2. the report's Support class computes rows in one snapshot.
 *  3. respond(): money columns and keys leave the rows when money is not
 *     visible (the server refuses, it does not merely hide); ?export=csv|xlsx|pdf
 *     goes to ReportExport (it checks the format and canExport); otherwise the page, with the rows
 *     paged by "limit" (25, max 100) and totals over the whole filter.
 */
abstract class CoreReportController extends Controller
{
    /** Registry key of the report, e.g. core.report.sales. */
    abstract protected function key(): string;

    /** @return array{0: Business, 1: User, 2: array, 3: ReportPeriod, 4: bool} */
    protected function open(Request $request, ?string $defaultPeriod = 'this_month'): array
    {
        $business = CurrentBusiness::get();
        $user = $request->user();
        $entry = ReportRegistry::find($this->key());

        ReportAccess::authorize($business, $user, $entry);

        return [$business, $user, $entry, ReportPeriod::fromRequest($request, $defaultPeriod), ReportAccess::canSeeMoney($business, $user, $entry)];
    }

    /**
     * @param  list<array{key: string, label: string, money?: bool, align?: string}>  $columns
     * @param  list<array<string, string>>  $rows  display strings (plus an optional "url")
     * @param  array<string, string>|null  $totals
     * @param  array<string, string>  $filterWords  the filters in words for the file header (FR-M23.06-10)
     * @param  list<array<string, string>>  $extraExportRows  rows only the file gets (e.g. the dues side totals)
     */
    protected function respond(Request $request, Business $business, User $user, array $entry, ReportPeriod $period,
        array $columns, array $rows, ?array $totals, bool $money, array $filterWords, string $view, array $data = [],
        array $extraExportRows = []): Response|View
    {
        $visible = Fmt::columns($columns, $money);
        $rows = array_map(fn (array $row) => Fmt::strip($row, $visible), $rows);
        $totals = $totals === null ? null : array_diff_key(Fmt::strip($totals, $visible), ['url' => true]);
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            // ReportExport checks the format (MSG-M23.06-11), the export key, the row cap and the hourly limit.
            $fileRows = array_map(fn (array $row) => array_diff_key($row, ['url' => true]),
                [...$rows, ...array_map(fn (array $row) => Fmt::strip($row, $visible), $extraExportRows)]);

            return ReportExport::respond($business, $user, $entry, $period, $visible, $fileRows, $totals, $format, $money, $filterWords);
        }

        $perPage = CoreReportsSettings::perPage($request->query('limit'));
        $page = max(1, (int) $request->query('page', 1));
        $paginator = new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $perPage, $perPage),
            count($rows),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->except('page')],
        );

        return view($view, $data + [
            'entry' => $entry,
            'period' => $period,
            'columns' => $visible,
            'rows' => $paginator->items(),
            'paginator' => $paginator,
            'totals' => $totals,
            'money' => $money,
            // The money columns are already gone here, so the page is told that there were some (MSG-M23.06-08).
            'hadMoney' => count($visible) < count($columns),
            'filterWords' => $filterWords,
            'query' => $this->query($request),
        ]);
    }

    /** The current query without paging and export, for links that keep the filters. */
    protected function query(Request $request): array
    {
        return $request->except(['page', 'export']);
    }
}
