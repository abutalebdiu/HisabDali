<?php

namespace App\Modules\Cashbook\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\CashBook;
use App\Modules\Cashbook\Support\CashbookSettings;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\LedgerReport;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M13.02 The daily cashbook (PG-A48 → an account; web PG-W17). Not a CRUD
 * page (nothing is typed here), written by hand:
 *  - day view: opening, the day's lines with in, out and the running
 *    balance, totals and closing, arrows to the day before and after
 *    (FR-M13.02-06); "সব টাকা" adds every payment account and shows own
 *    transfers as one line with no effect (FR-M13.02-07);
 *  - range view: one row per day (opening, in, out, closing), lines on
 *    expand; at most 92 days, default this week from Saturday.
 * Read with core.ledger.ledger.view (Owner, Manager, Viewer); data entry
 * never sees it (FR-M13.02-15). Export (FR-M13.02-09) waits for the report
 * registry of M23.06.
 */
class CashbookController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $options = MoneyAccounts::options();
        $today = LedgerReport::today();
        $account = (string) $request->query('account', CashBook::ALL);

        if ($account !== CashBook::ALL && ! isset($options[$account])) {
            // An archived account can still be read: its lines stay in the books.
            $account = in_array($account, CashBook::accountIds($business), true) ? $account : CashBook::ALL;
        }

        $isOwner = (bool) CurrentBusiness::membership()?->isOwner();
        $view = $request->query('view') === 'range' ? 'range' : 'day';

        if ($view === 'range') {
            $to = LedgerReport::pickDate($request->query('to'), $today);
            $from = LedgerReport::pickDate($request->query('from'), CashBook::weekStart($to));
            $max = (int) CashbookSettings::get('range_max_days');
            $rangeError = null;

            if ($from > $to) {
                [$from, $to, $rangeError] = [CashBook::weekStart($today), $today, __('cashbook.range_order')];
            } elseif ((int) abs(Carbon::parse($from)->diffInDays(Carbon::parse($to))) + 1 > $max) {
                [$from, $rangeError] = [Carbon::parse($to)->subDays($max - 1)->toDateString(), __('cashbook.range_too_long', ['max' => $max])];
            }

            return view('cashbook::cashbook.range', [
                'options' => $options,
                'account' => $account,
                'accountName' => $this->name($account, $options),
                'from' => $from,
                'to' => $to,
                'rangeError' => $rangeError,
                'book' => CashBook::range($business, $account, $from, $to, $isOwner),
            ]);
        }

        $date = LedgerReport::pickDate($request->query('date'), $today);

        return view('cashbook::cashbook.day', [
            'options' => $options,
            'account' => $account,
            'accountName' => $this->name($account, $options),
            'date' => $date,
            'previous' => Carbon::parse($date)->subDay()->toDateString(),
            'next' => $date < $today ? Carbon::parse($date)->addDay()->toDateString() : null,
            'book' => CashBook::day($business, $account, $date, $isOwner),
        ]);
    }

    private function name(string $account, array $options): string
    {
        if ($account === CashBook::ALL) {
            return __('cashbook.all_money');
        }

        return $options[$account] ?? (string) \App\Models\Account::query()->whereKey($account)->first()?->optionLabel();
    }
}
