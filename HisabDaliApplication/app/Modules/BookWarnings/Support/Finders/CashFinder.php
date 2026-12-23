<?php

namespace App\Modules\BookWarnings\Support\Finders;

use App\Models\Business;
use App\Modules\BookWarnings\Support\Found;
use App\Modules\BookWarnings\Support\WarningSettings;
use App\Modules\Cashbook\Support\MoneyAccounts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** M36.06 Cash: a count that differed from the books, and cash or a wallet below zero in the books, which cannot be. A bank may be overdrawn, so it is left out. Added by hand (batch 24). */
final class CashFinder implements Finder
{
    public function find(Business $business, array $n, CarbonImmutable $since): array
    {
        $id = (string) $business->getKey();
        $counts = DB::table('cash_counts')->where('business_id', $id)->whereIn('status', ['posted', 'recorded'])->where('created_at', '>=', $since)
            ->whereRaw('ABS(difference_paisa) >= ?', [max(1, $n['cash_least'])])->orderByRaw('ABS(difference_paisa) DESC')->limit((int) WarningSettings::get('per_look'))
            ->get(['id', 'account_id', 'counted_on', 'book_balance_paisa', 'counted_paisa', 'difference_paisa'])
            ->map(fn ($c) => new Found('cash_count', 'cash:'.$c->id, substr((string) $c->counted_on, 0, 10), abs((int) $c->difference_paisa), ['account_id' => (string) $c->account_id, 'cash_count_id' => (string) $c->id],
                ['book' => (int) $c->book_balance_paisa, 'counted' => (int) $c->counted_paisa]))->all();

        $accounts = MoneyAccounts::query($business)->whereIn('subtype', (array) WarningSettings::get('cash_kinds'))->pluck('id')->map(strval(...))->all();
        $today = WarningSettings::today()->toDateString();
        $below = $accounts === [] ? [] : DB::table('ledger_lines')->where('business_id', $id)->whereIn('account_id', $accounts)->where('entry_date', '<=', $today)
            ->groupBy('account_id')->havingRaw('SUM(debit) - SUM(credit) <= ?', [-max(1, $n['cash_least'])])->selectRaw('account_id, (SUM(debit) - SUM(credit))::bigint AS balance')->get()
            ->map(fn ($r) => new Found('cash_below', 'cash0:'.$r->account_id, $today, -(int) $r->balance, ['account_id' => (string) $r->account_id], ['balance' => (int) $r->balance]))->all();

        return [...$counts, ...$below];
    }
}
