<?php

namespace App\Modules\CoreReports\Controllers;

use App\Modules\CoreReports\Support\DuesReport;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Receivables\Support\ReceivablesSettings;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M23.02 the "বাকি" tab of PG-A57: RPT-04 of M13.04 unchanged
 * (FR-M23.02-12), as of the period's end date, with its csv / pdf export
 * under core.ledger.dues.export. Added by hand.
 */
class DuesReportController extends CoreReportController
{
    protected function key(): string
    {
        return 'core.report.dues_ageing';
    }

    public function index(Request $request): Response|View
    {
        [$business, $user, $entry, $period, $money] = $this->open($request);
        $asOf = $period->to->toDateString();
        $f = DuesReport::filters($request);
        $result = ProfitService::snapshot(fn () => DuesReport::build((string) $business->getKey(), $asOf, $f));
        $totals = DuesReport::presentTotals($result['totals']);

        return $this->respond($request, $business, $user, $entry, $period,
            DuesReport::columns(),
            DuesReport::present($result['rows'], $asOf),
            null,
            $money,
            DuesReport::filterWords($f, $asOf),
            'core_reports::reports.dues',
            [
                'f' => $f,
                'asOf' => $asOf,
                'sides' => $result['totals'],
                'sideRows' => $totals,
                'groups' => array_keys(ReceivablesSettings::groups()),
                'empty' => $result['rows'] === [],
            ],
            array_values($totals));
    }
}
