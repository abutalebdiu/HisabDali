<?php

namespace App\Modules\StaffFunds\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Support\PayrollSettings;
use Illuminate\Support\Collection;

/**
 * M79.10 The lines a salary sheet's entry gets beside wages, advance and
 * what is payable (Payroll\Support\PayPosting): Cr 2170 the tax kept, Cr
 * 2175 the provident fund of each (own part and the business's), Dr 5986 the
 * business's part. Null for a sheet that keeps nothing: it is posted as it
 * always was. Added by hand (batch 26).
 */
final class KeptPosting
{
    /** @param Collection<int, PayLine> $lines */
    public static function of(Business $business, Collection $lines): ?self
    {
        $tax = $lines->contains(fn (PayLine $l) => SalaryKept::item($l, 'tax') > 0);
        $fund = $lines->contains(fn (PayLine $l) => SalaryKept::item($l, 'pf') + self::theirs($l) > 0);

        if (! $tax && ! $fund) {
            return null;
        }

        // Older books do not have these accounts yet.
        foreach (array_filter(['tax' => $tax, 'pf' => $fund, 'pf_cost' => $fund]) as $key => $yes) {
            SystemAccounts::ensure($business, PfBook::code($key));
        }

        return new self;
    }

    /** People in one entry: more lines for each than without. */
    public function people(): int
    {
        return min((int) PayrollSettings::get('entry_people'), (int) FundSettings::get('entry_people'));
    }

    /** @param Collection<int, PayLine> $lines @return list<array<string, mixed>> */
    public function rows(Collection $lines): array
    {
        $rows = [['account' => PfBook::code('tax'), 'credit' => (int) $lines->sum(fn (PayLine $l) => SalaryKept::item($l, 'tax'))], ['account' => PfBook::code('pf_cost'), 'debit' => (int) $lines->sum(self::theirs(...))]];

        foreach ($lines as $line) {
            $rows[] = ['account' => PfBook::code('pf'), 'credit' => SalaryKept::item($line, 'pf') + self::theirs($line), 'party_id' => (string) $line->party_id];
        }

        // Accounts of a part that is off may not be there.
        return array_values(array_filter($rows, fn (array $r) => ($r['debit'] ?? 0) + ($r['credit'] ?? 0) > 0));
    }

    private static function theirs(PayLine $line): int
    {
        return (int) ($line->facts['funds']['pf_business'] ?? 0);
    }
}
