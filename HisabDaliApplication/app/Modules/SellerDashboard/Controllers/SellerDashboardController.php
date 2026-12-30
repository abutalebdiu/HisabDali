<?php

namespace App\Modules\SellerDashboard\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cod\Support\CodRecords;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Ledger\Support\Money;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\SellerDashboard\Support\SellerFigures;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** M15.07 Online sales of the open business: what to do now, orders, earnings, who has the money. Added by hand (batch 15). */
class SellerDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        [$from, $to] = SellerFigures::before($period->from, $period->to);
        // Earnings and dues for those who may see the account with HisabDali; the others see the orders.
        $money = Access::allows('commerce.seller.dues.view');

        return view('seller_dashboard::dashboard.index', [
            'business' => $business,
            'period' => $period,
            'by' => $by = $this->by($request, $period),
            'todo' => SellerFigures::todo($business),
            'now' => SellerFigures::total($business, $period->from, $period->to),
            'was' => SellerFigures::total($business, $from, $to),
            'before' => [$from, $to],
            'series' => SellerFigures::series($business, $period->from, $period->to, $by),
            'ended' => SellerFigures::ended($business, $period->from, $period->to),
            'products' => SellerFigures::products($business, $period->from, $period->to),
            'money' => $money,
            'cod' => $money ? CodRecords::summary($business) : null,
            'holds' => $money ? Holds::summary($business) : null,
            'dues' => $money ? SellerFigures::dues($business) : 0,
            'limit' => $money ? SellerLedger::account($business)->limit() : 0,
        ]);
    }

    /** One row for each day, week or month: plain numbers, for Excel. */
    public function csv(Request $request): StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);
        $business = CurrentBusiness::get();
        $columns = ['orders', 'sold', 'goods', 'vat', 'delivery', 'returned', ...(Access::allows('commerce.seller.dues.view') ? ['commission', 'commission_vat', 'tax', 'stays'] : [])];
        $rows = SellerFigures::series($business, $period->from, $period->to, $this->by($request, $period));
        $total = SellerFigures::total($business, $period->from, $period->to);

        return response()->streamDownload(function () use ($columns, $rows, $total) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $figures = fn (array $row) => array_map(fn (string $c) => in_array($c, ['orders', 'sold'], true) ? $row[$c] : Money::toTaka((int) $row[$c]), $columns);
            \App\Support\Csv::put($out, [__('seller_dashboard.csv.from'), __('seller_dashboard.csv.to'), ...array_map(fn (string $c) => __('seller_dashboard.figures.'.$c), $columns)], escape: '');

            foreach ($rows as $row) {
                \App\Support\Csv::put($out, [$row['from'], $row['to'], ...$figures($row)], escape: '');
            }

            \App\Support\Csv::put($out, [__('seller_dashboard.csv.total'), '', ...$figures($total)], escape: '');
            fclose($out);
        }, 'online-sales-'.$period->from->toDateString().'-'.$period->to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function by(Request $request, ReportPeriod $period): string
    {
        $by = $request->query('by');
        $days = (int) $period->from->diffInDays($period->to) + 1;

        return match (true) {
            // A year by day is too long to look at.
            is_string($by) && in_array($by, SellerFigures::BY, true) && ($by !== 'day' || $days <= (int) config('hisabdali.seller_dashboard.by_week', 120)) => $by,
            $days <= (int) config('hisabdali.seller_dashboard.by_day', 31) => 'day',
            $days <= (int) config('hisabdali.seller_dashboard.by_week', 120) => 'week',
            default => 'month',
        };
    }
}
