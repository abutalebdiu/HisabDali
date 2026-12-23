<?php

namespace App\Modules\Payroll\Support;

use App\Models\Business;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use Illuminate\Support\Collection;

/**
 * M79.05 An approved run in the books, always through Posting. For each
 * employee (party):
 *
 *     payroll.v1 / bonus.v1   Dr 5140 Salaries and wages    what the business really pays: gross less all that was taken off
 *                             Cr 1110 Advance to staff      the instalment kept back
 *                             Cr 2020 Wages payable         the net, owed until it is paid (StaffMoney)
 *                             Cr 2170, 2175                 tax and the employee's part of the provident fund, kept back (M79.10, batch 26)
 *                             Dr 5986 / Cr 2175             the business's own part of the fund, on top
 *
 * So a day away, a fine or money taken off makes the cost smaller; it is
 * not income. The source is the run; many people take more than one entry
 * (event approved_1, approved_2, …). Added by hand (batch 19).
 */
final class PayPosting
{
    /** @param Collection<int, PayLine> $lines @return int how many entries */
    public static function post(Business $business, PayRun $run, Collection $lines, string $day, string $userId): int
    {
        $accounts = (array) PayrollSettings::get('accounts');
        $n = 0;
        $funds = \App\Modules\StaffFunds\Support\KeptPosting::of($business, $lines);

        foreach ($lines->filter(fn (PayLine $l) => $l->net_paisa + $l->advance_paisa + $l->kept_paisa > 0)->sortBy('party_id')->chunk($funds?->people() ?? (int) PayrollSettings::get('entry_people')) as $some) {
            $rows = $funds?->rows($some) ?? [];

            foreach ($some as $line) {
                $rows[] = ['account' => $accounts['wages'], 'debit' => $line->net_paisa + $line->advance_paisa + $line->kept_paisa, 'party_id' => (string) $line->party_id];
                $rows[] = ['account' => $accounts['payable'], 'credit' => $line->net_paisa, 'party_id' => (string) $line->party_id];
                $rows[] = ['account' => $accounts['advance'], 'credit' => $line->advance_paisa, 'party_id' => (string) $line->party_id];
            }

            Posting::post(business: $business, date: $day, lines: $rows, source: $run, memo: mb_substr($run->title('bn'), 0, 250), event: 'approved_'.(++$n), rule: $run->kind === 'bonus' ? 'bonus.v1' : 'payroll.v1', userId: $userId);
        }

        return $n;
    }

    public static function reverse(Business $business, PayRun $run, string $reason, string $userId): void
    {
        for ($n = 1; $n <= $run->entries; $n++) {
            $entry = Posting::find($business, $run, 'approved_'.$n);
            $entry === null || Posting::reverse($entry, $reason, userId: $userId);
        }
    }

    /** What is owed on 2020, for farm wages and salary together. @param list<string> $partyIds @return array<string, int> */
    public static function owed(Business $business, array $partyIds): array
    {
        return WageBook::owed((string) $business->getKey(), $partyIds);
    }
}
