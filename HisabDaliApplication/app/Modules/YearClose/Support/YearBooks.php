<?php

namespace App\Modules\YearClose\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\LedgerReport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M13.20 Reads the books for the end of a year; writes nothing. Amounts are
 * paisa. Added by hand (batch 21).
 *
 *  - balances(): every account with its balance (debit less credit) up to a day;
 *  - result(): income, expense and profit that are still on the accounts on
 *    the last day, which is what closing brings to zero. Earlier years are
 *    closed first (YearChecks), so this is the profit of the one year;
 *  - carry(): the balance sheet accounts that go on into the next year.
 */
final class YearBooks
{
    /** @return Collection<int, object{id: string, code: string, name: string, account_type: string, subtype: string, requires_party: bool, is_payment_account: bool, net: int, debit: int, credit: int}> by code */
    public static function balances(string $businessId, string $asOf): Collection
    {
        $en = app()->getLocale() === 'en';

        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.business_id', $businessId)->where('l.entry_date', '<=', $asOf)
            ->groupBy('a.id', 'a.code', 'a.name_bn', 'a.name_en', 'a.account_type', 'a.subtype', 'a.requires_party', 'a.is_payment_account')
            ->orderBy('a.code')
            ->selectRaw('a.id, a.code, a.name_bn, a.name_en, a.account_type, a.subtype, a.requires_party, a.is_payment_account, SUM(l.debit) AS debit, SUM(l.credit) AS credit')
            ->get()
            ->map(function ($a) use ($en) {
                $a->id = (string) $a->id;
                $a->code = (string) $a->code;
                $a->name = (string) ($en ? ($a->name_en ?: $a->name_bn) : $a->name_bn);
                $a->debit = (int) $a->debit;
                $a->credit = (int) $a->credit;
                $a->net = $a->debit - $a->credit;

                return $a;
            });
    }

    /** @return array{lines: list<object>, income: int, expense: int, profit: int} the accounts still to be brought to zero */
    public static function result(Collection $balances): array
    {
        $lines = $balances->filter(fn ($a) => in_array($a->account_type, ['income', 'expense'], true) && $a->net !== 0)->values();
        $income = -(int) $lines->where('account_type', 'income')->sum('net');
        $expense = (int) $lines->where('account_type', 'expense')->sum('net');

        return ['lines' => $lines->all(), 'income' => $income, 'expense' => $expense, 'profit' => $income - $expense];
    }

    /**
     * What goes on into the next year: assets, liabilities and equity with a
     * balance, each as amount in its own direction. $profit is added to the
     * capital account when the year is not closed yet, so that the list shows
     * what the closing will leave.
     *
     * @return array{groups: array<string, list<array{code: string, name: string, amount: int, party: bool}>>, totals: array<string, int>, debit: int, credit: int}
     */
    public static function carry(Collection $balances, int $profit = 0): array
    {
        $capital = (string) YearCloseSettings::get('capital_account');
        $groups = ['money' => [], 'asset' => [], 'liability' => [], 'equity' => []];
        $totals = ['asset' => 0, 'liability' => 0, 'equity' => 0];
        $seen = false;

        foreach ($balances->whereIn('account_type', ['asset', 'liability', 'equity']) as $a) {
            $net = $a->net;

            if ($a->code === $capital) {
                $net -= $profit;
                $seen = true;
            }

            self::put($groups, $totals, $a->account_type, (bool) $a->is_payment_account, $a->code, $a->name, $net, (bool) $a->requires_party);
        }

        if (! $seen && $profit !== 0) {
            self::put($groups, $totals, 'equity', false, $capital, (string) __('year_close.capital'), -$profit, false);
        }

        usort($groups['equity'], fn (array $x, array $y) => strcmp($x['code'], $y['code']));

        return ['groups' => $groups, 'totals' => $totals, 'debit' => $totals['asset'], 'credit' => $totals['liability'] + $totals['equity']];
    }

    private static function put(array &$groups, array &$totals, string $type, bool $money, string $code, string $name, int $net, bool $party): void
    {
        if ($net === 0) {
            return;
        }

        // Assets are kept as debit less credit, what is owed and the owner's part the other way round.
        $amount = $type === 'asset' ? $net : -$net;
        $groups[$type === 'asset' && $money ? 'money' : $type][] = ['code' => $code, 'name' => $name, 'amount' => $amount, 'party' => $party];
        $totals[$type] += $amount;
    }

    /**
     * Accounts kept by person on a day: how many people and the sums of both
     * directions (they owe us, we owe them). No names here: one of these
     * accounts holds salaries.
     *
     * @return list<array{code: string, name: string, people: int, owed: int, owe: int}>
     */
    public static function parties(string $businessId, string $asOf): array
    {
        $en = app()->getLocale() === 'en';
        $by = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.business_id', $businessId)->where('l.entry_date', '<=', $asOf)->whereNotNull('l.party_id')
            ->whereIn('a.account_type', ['asset', 'liability'])
            ->groupBy('a.code', 'a.name_bn', 'a.name_en', 'l.party_id')
            ->havingRaw('SUM(l.debit) <> SUM(l.credit)')
            ->selectRaw('a.code, a.name_bn, a.name_en, SUM(l.debit) - SUM(l.credit) AS net');

        return DB::query()->fromSub($by, 'x')->groupBy('code', 'name_bn', 'name_en')->orderBy('code')
            ->selectRaw('code, name_bn, name_en, COUNT(*) AS people, SUM(CASE WHEN net > 0 THEN net ELSE 0 END) AS owed, SUM(CASE WHEN net < 0 THEN -net ELSE 0 END) AS owe')
            ->get()
            ->map(fn ($r) => ['code' => (string) $r->code, 'name' => (string) ($en ? ($r->name_en ?: $r->name_bn) : $r->name_bn), 'people' => (int) $r->people, 'owed' => (int) $r->owed, 'owe' => (int) $r->owe])
            ->all();
    }

    /** First day anything was written in the books, or null. */
    public static function firstDay(string $businessId): ?string
    {
        $day = DB::table('ledger_entries')->where('business_id', $businessId)->min('entry_date');

        return $day ? substr((string) $day, 0, 10) : null;
    }

    /** Was anything written in the books on a day of the year: money, a loan or an opening balance count too (batch 26). */
    public static function used(string $businessId, string $from, string $to): bool
    {
        return DB::table('ledger_entries')->where('business_id', $businessId)->whereBetween('entry_date', [$from, $to])->exists();
    }

    /** Is there income or expense before the day that no closing has brought to zero? */
    public static function openBefore(string $businessId, string $day): bool
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.business_id', $businessId)->where('l.entry_date', '<', $day)->whereIn('a.account_type', ['income', 'expense'])
            ->groupBy('l.account_id')->havingRaw('SUM(l.debit) <> SUM(l.credit)')->selectRaw('1')->limit(1)->get()->isNotEmpty();
    }

    /** Today in Dhaka, Y-m-d. */
    public static function today(): string
    {
        return LedgerReport::today();
    }
}
