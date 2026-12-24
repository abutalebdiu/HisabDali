<?php

namespace App\Modules\HomeMoney\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\ProfitLoss\Support\ProfitService;
use Carbon\CarbonImmutable;

/**
 * M52.01, M52.05 The book of a home in a few figures, always read from the
 * ledger: how much is where, and what a month brought in and took. Money
 * moved between own accounts is neither. Reads only; other parts (reports,
 * tax lists, family) use it too. Added by hand (batch 32).
 */
final class HomeBook
{
    /** Cash first, then banks, then wallets. @return list<array{account: Account, balance: int}> */
    public static function accounts(Business $business, ?string $asOf = null): array
    {
        $sums = LedgerReport::sums($business, $asOf ?? LedgerReport::today());

        return MoneyAccounts::query($business)->get()
            ->map(fn (Account $a) => ['account' => $a, 'balance' => LedgerReport::balanceFrom($a, $sums)])->values()->all();
    }

    /** @return array{in: int, out: int} paisa of one month, "2026-12" */
    public static function month(Business $business, string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01');

        return self::between($business, $first->toDateString(), $first->endOfMonth()->toDateString());
    }

    /** @return array{in: int, out: int} */
    public static function between(Business $business, string $from, string $to): array
    {
        $sums = ProfitService::totals((string) $business->getKey(), $from, $to);

        return ['in' => $sums['income'], 'out' => $sums['expense']];
    }
}
