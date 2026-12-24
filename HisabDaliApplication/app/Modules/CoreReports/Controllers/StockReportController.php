<?php

namespace App\Modules\CoreReports\Controllers;

use App\Modules\CoreReports\Support\Fmt;
use App\Modules\CoreReports\Support\StockReport;
use App\Modules\Items\Models\Item;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Stock\Models\StockLocation;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M23.02 RPT-10 মজুদের রিপোর্ট (PG-A57 tab "মজুদ", PG-W19). Added by hand.
 * view=balance: stock on the period's end date (as_of; "this month" = today);
 * view=movement: how each item came and went in the period. Average and
 * value need core.ledger.ledger.view (Part 6a §6.2).
 */
class StockReportController extends CoreReportController
{
    protected function key(): string
    {
        return 'core.report.stock';
    }

    public function index(Request $request): Response|View
    {
        [$business, $user, $entry, $period, $money] = $this->open($request);
        $bid = (string) $business->getKey();
        $from = $period->from->toDateString();
        $to = $period->to->toDateString();
        $f = StockReport::filters($request);
        // Batch 30 (M45.01): who sees only the own sites meets no other store, in the filter, the rows, the print and the files.
        $only = StockReport::ownStores($business);
        $f['store_id'] = $only === null || in_array($f['store_id'], $only, true) ? $f['store_id'] : null;
        $query = $this->query($request);
        $data = ['f' => $f, 'asOf' => $to, 'accounts' => [], 'tooMany' => false, 'total' => null];

        if ($f['view'] === 'balance') {
            $result = ProfitService::snapshot(function () use ($business, $to, $f, $only) {
                $items = StockReport::items($business, $to);

                return StockReport::balanceRows($business, StockReport::filterItems(StockReport::inStores($items, $only), $f), $f) + [
                    'accounts' => $only === null ? StockReport::accounts($business, $items, $to) : [],
                ];
            });
            $rows = StockReport::presentBalance($result['rows'], $f, $query);
            $first = StockReport::columns($f)[0]['key'];
            $totals = [$first => __('core_reports.stock.total_value'), 'value' => Fmt::money($result['total'])];
            $data['accounts'] = $result['accounts'];
            $data['total'] = $result['total'];
            $data['empty'] = $result['rows'] === [];
        } else {
            $result = ProfitService::snapshot(fn () => StockReport::movement($business, $from, $to, $f, $only));
            $rows = StockReport::presentMovement($result['rows'], $f);
            $totals = null;
            $data['tooMany'] = $result['too_many'];
            $data['empty'] = $result['rows'] === [];
        }

        return $this->respond($request, $business, $user, $entry, $period,
            StockReport::columns($f), $rows, $totals, $money,
            StockReport::filterWords($business, $f, $to),
            'core_reports::reports.stock',
            $data + [
                'stores' => \App\Modules\ConProjects\Support\OwnSites::stores(StockLocation::withoutGlobalScope('business')->where('business_id', $bid), (string) $bid)->orderBy('name')->pluck('name', 'id')->all(),
                'items' => Item::withoutGlobalScope('business')->where('business_id', $bid)->where('track_stock', true)->orderBy('name')->limit(500)->pluck('name', 'id')->all(),
            ]);
    }
}
