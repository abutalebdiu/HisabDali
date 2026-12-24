<?php

namespace App\Modules\CoreReports\Controllers;

use App\Models\Operation;
use App\Modules\CoreReports\Support\SalesReport;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\ProfitLoss\Support\ProfitSettings;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M23.02 RPT-08 বিক্রির রিপোর্ট (PG-A57 tab "বিক্রি", PG-W19). Added by hand.
 * Cost, margin and margin after charges need core.ledger.ledger.view
 * (FR-M23.02-04); export needs the entry's export key.
 */
class SalesReportController extends CoreReportController
{
    protected function key(): string
    {
        return 'core.report.sales';
    }

    public function index(Request $request): Response|View
    {
        [$business, $user, $entry, $period, $money] = $this->open($request);
        $bid = (string) $business->getKey();
        $from = $period->from->toDateString();
        $to = $period->to->toDateString();
        $f = SalesReport::filters($request);

        $result = ProfitService::snapshot(function () use ($bid, $from, $to, $f) {
            $vouchers = SalesReport::voucherRows($bid, $from, $to, $f);
            $grouped = SalesReport::grouped($bid, $vouchers, $f['group_by']);
            $filtered = $f['party_id'] || $f['item_id'] || $f['item_type'] || $f['operation_id'] || $f['settlement'] !== 'all';

            return $grouped + [
                // BR-M23.02-02 on the whole period: only meaningful without filters that pick some sales.
                'ledger' => $filtered ? null : SalesReport::ledgerCheck($bid, $from, $to, $f['include_returns']),
                'late' => ProfitService::lateEntries($bid, $from, $to),
            ];
        });

        $query = $this->query($request);

        return $this->respond($request, $business, $user, $entry, $period,
            SalesReport::columns($f['group_by']),
            SalesReport::present($result['rows'], $f['group_by'], $query),
            SalesReport::presentTotals($result['totals'], $f['group_by']),
            $money,
            SalesReport::filterWords($business, $f),
            'core_reports::reports.sales',
            [
                'f' => $f,
                'raw' => $result['totals'],
                'ledger' => $result['ledger'],
                'late' => $result['late'],
                'empty' => $result['rows'] === [],
                'parties' => Party::withoutGlobalScope('business')->where('business_id', $bid)->shown()->orderBy('name')->limit(500)->pluck('name', 'id')->all(),
                'items' => Item::withoutGlobalScope('business')->where('business_id', $bid)->orderBy('name')->limit(500)->pluck('name', 'id')->all(),
                'cycles' => Operation::withoutGlobalScope('business')->where('business_id', $bid)
                    ->where('operation_type', (string) ProfitSettings::get('cycle_type'))->orderByDesc('starts_on')->limit(200)->get()
                    ->mapWithKeys(fn (Operation $o) => [(string) $o->id => $o->optionLabel()])->all(),
            ]);
    }
}
