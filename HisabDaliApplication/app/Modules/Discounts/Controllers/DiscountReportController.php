<?php

namespace App\Modules\Discounts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Discounts\Support\DiscountReport;
use App\Modules\Discounts\Support\DiscountSettings;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M12.05 Discount report: the discount given on sales in a period
 * (default this month), by person with each one's role limit, and the
 * sales that had a discount. Read only. Added by hand (a report page, not
 * a CRUD). When the report registry (Reports module) is on main, the
 * lead may list it there (batch report, SHARED CHANGES).
 */
class DiscountReportController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        [$from, $to] = $this->period($request);
        $people = DiscountReport::personOptions($business);
        $userId = array_key_exists((string) $request->query('user'), $people) ? (string) $request->query('user') : null;

        $sales = DiscountReport::sales($from, $to, $userId)
            ->with(['party'])
            ->orderByDesc('voucher_date')->orderByDesc('created_at')
            ->paginate((int) DiscountSettings::get('report.per_page'))
            ->withQueryString();

        return view('discounts::discounts.index', [
            'from' => $from,
            'to' => $to,
            'userId' => $userId,
            'people' => $people,
            'totals' => DiscountReport::totals($from, $to, $userId),
            'byPerson' => $userId ? [] : DiscountReport::people($business, $from, $to),
            'sales' => $sales,
        ]);
    }

    /** From and to dates (YYYY-MM-DD); default the first of this month to today, Asia/Dhaka. */
    private function period(Request $request): array
    {
        $today = Carbon::now('Asia/Dhaka');
        $valid = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false;

        $from = $valid($request->query('from')) ? (string) $request->query('from') : $today->copy()->startOfMonth()->toDateString();
        $to = $valid($request->query('to')) ? (string) $request->query('to') : $today->toDateString();

        return $from <= $to ? [$from, $to] : [$to, $from];
    }
}
