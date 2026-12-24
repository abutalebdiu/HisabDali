<?php

namespace App\Modules\Zakat\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalLine;
use App\Modules\Instalments\Models\InstalmentPlan;
use App\Modules\Instalments\Support\InstalmentBook;
use App\Modules\Instalments\Support\InstalmentMoney;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\Loans;
use App\Modules\Loans\Support\LoanSchedule;
use App\Modules\Receivables\Support\DuesBook;
use App\Modules\Receivables\Support\ReceivablesSettings;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M13.19 What the books of a business say on a day, as the lines of a sheet
 * of zakat: money, goods for sale, what others owe, and what is owed now.
 * What is not counted stands there too, unticked and with the reason, so
 * that nothing is left out in silence. Read only.
 *
 * Which dues and debts count is a choice of the sheet:
 *  - dues "good": customers' dues younger than the oldest step of the list
 *    of dues (90 days) and loans given; older ones wait for a tick;
 *  - debts "now": suppliers, wages, taxes and other sums owed now, and of a
 *    loan or a thing bought in instalments what is late and the next instalment.
 *
 * Added by hand (batch 26).
 */
final class BusinessBooks
{
    /** Accounts read through a list of their own below. */
    private const APART = ['1100', '1510', '1150', '1490', '2010', '2020', '2050', '2100', '2110', '2120', '2170'];

    /** Owed, but not money to be paid now: deposits held, packages paid ahead, funds of employees. */
    private const LATER = ['2140', '2160', '2175', '2180'];

    /** Owed now, beside those that have a line of their own. */
    private const NOW = ['2130', '2150'];

    /** @param array<string, string> $choices @return list<array<string, mixed>> */
    public static function lines(Business $business, string $day, array $choices): array
    {
        $accounts = self::balances((string) $business->getKey(), $day);
        $dues = collect(DuesBook::rows((string) $business->getKey(), $day));

        return array_values(array_filter([
            ...self::money($accounts),
            ...self::savings($accounts),
            ...self::stock((string) $business->getKey(), $day, $choices['stock']),
            ...self::owedToUs($accounts, $dues, $choices['dues']),
            ...self::notForSale($accounts),
            ...self::owedNow($accounts, $dues, $choices['debts']),
            ...self::loans($accounts, $day, $choices['debts']),
            ...self::owedLater($accounts, $dues, $choices['debts']),
        ]));
    }

    /** @return Collection<string, object{code: string, name: array{bn: string, en: string}, type: string, subtype: string, pays: bool, net: int}> by code; net is debit less credit */
    private static function balances(string $businessId, string $day): Collection
    {
        return JournalLine::withoutGlobalScope('business')->toBase()
            ->join('accounts as a', 'a.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $businessId)->where('ledger_lines.entry_date', '<=', $day)
            ->whereIn('a.account_type', ['asset', 'liability'])
            ->groupBy('a.id', 'a.code', 'a.name_bn', 'a.name_en', 'a.account_type', 'a.subtype', 'a.is_payment_account')
            ->havingRaw('COALESCE(SUM(ledger_lines.debit), 0) <> COALESCE(SUM(ledger_lines.credit), 0)')->orderBy('a.code')
            ->selectRaw('a.code, a.name_bn, a.name_en, a.account_type, a.subtype, a.is_payment_account, COALESCE(SUM(ledger_lines.debit), 0) - COALESCE(SUM(ledger_lines.credit), 0) as net')
            ->get()->mapWithKeys(fn (object $r) => [(string) $r->code => (object) ['code' => (string) $r->code, 'name' => ['bn' => $r->name_bn, 'en' => $r->name_en],
                'type' => $r->account_type, 'subtype' => $r->subtype, 'pays' => (bool) $r->is_payment_account, 'net' => (int) $r->net]]);
    }

    private static function isMoney(object $a): bool
    {
        return $a->pays || in_array($a->subtype, Account::GROUPS['payment'], true);
    }

    /** @return list<array<string, mixed>> */
    private static function money(Collection $accounts): array
    {
        return $accounts->filter(fn (object $a) => $a->type === 'asset' && self::isMoney($a) && $a->net > 0)
            ->map(fn (object $a) => Lines::make('acc:'.$a->code, 'asset', 'money', $a->net, true, ['name' => $a->name]))->values()->all();
    }

    /** What a home has put away (1510: DPS, FDR, certificates; M52.03, batch 32). As on a person's own sheet (OwnThings) it is counted until the person takes the tick off or writes what it is worth today. @return list<?array<string, mixed>> */
    private static function savings(Collection $accounts): array
    {
        $sum = (int) ($accounts->get('1510')?->net ?? 0);

        return [$sum > 0 ? Lines::make('acc:1510', 'asset', 'money', $sum, true, ['key' => 'savings', 'note' => 'savings_book']) : null];
    }

    /** @return list<?array<string, mixed>> */
    private static function stock(string $businessId, string $day, string $by): array
    {
        $today = $day >= ZakatSettings::today();
        $rows = $today
            ? DB::table('item_costs as c')->join('items as i', 'i.id', '=', 'c.item_id')->where('c.business_id', $businessId)->where('c.qty_on_hand', '>', 0)
                ->get(['i.item_type', 'i.sell_price', 'c.qty_on_hand as qty', 'c.value_paisa as cost'])
            : DB::table('stock_movements as m')->join('items as i', 'i.id', '=', 'm.item_id')->where('m.business_id', $businessId)->where('m.occurred_on', '<=', $day)
                ->groupBy('i.id', 'i.item_type', 'i.sell_price')->havingRaw('SUM(m.qty_base) > 0')
                ->selectRaw('i.item_type, i.sell_price, SUM(m.qty_base) as qty, SUM(m.total_cost_paisa) as cost')->get();

        [$sell, $cost, $priced, $unpriced, $own, $owned] = [0, 0, 0, 0, 0, 0];

        foreach ($rows as $row) {
            if ($row->item_type !== 'goods') {
                $own += max(0, (int) $row->cost);
                $owned++;

                continue;
            }

            $has = (float) $row->sell_price > 0;
            $has ? $priced++ : $unpriced++;
            $cost += max(0, (int) $row->cost);
            $sell += $has ? Num::amount(Num::parse((string) $row->qty, Num::QTY), Num::parse((string) $row->sell_price, Num::RATE)) : max(0, (int) $row->cost);
        }

        $goods = $priced + $unpriced;

        return [
            $goods === 0 ? null : Lines::make('stock', 'asset', 'stock', $by === 'sell' ? $sell : $cost, true, ['key' => 'stock',
                'note' => $by === 'sell' ? ($unpriced > 0 ? 'stock_part' : 'stock_sell') : 'stock_cost',
                'note_values' => ['count' => $goods, 'unpriced' => $unpriced, 'cost_paisa' => $cost, 'sell_paisa' => $sell]]),
            $own > 0 ? Lines::make('stock_own', 'asset', 'left', $own, false, ['key' => 'stock_own', 'note' => 'stock_own', 'note_values' => ['count' => $owned]]) : null,
        ];
    }

    /** @return list<?array<string, mixed>> */
    private static function owedToUs(Collection $accounts, Collection $dues, string $which): array
    {
        $rows = $dues->where('group', 'customer')->where('side', DuesBook::RECEIVE);
        $old = (int) $rows->sum(fn (array $r) => $r['buckets']['91_plus']);
        $good = (int) $rows->sum('amount') - $old;
        $days = ReceivablesSettings::ageing()[1];
        $ahead = (int) $dues->where('group', 'supplier')->where('side', DuesBook::RECEIVE)->sum('amount');
        $lines = [
            $good > 0 ? Lines::make('dues', 'asset', 'dues', $good, $which !== 'none', ['key' => 'dues', 'note' => $which === 'none' ? 'dues_none' : null]) : null,
            $old > 0 ? Lines::make('dues_old', 'asset', $which === 'all' ? 'dues' : 'left', $old, $which === 'all', ['key' => 'dues_old', 'note' => 'dues_old', 'note_values' => ['days' => $days]]) : null,
        ];

        foreach ($accounts->filter(fn (object $a) => $a->type === 'asset' && $a->subtype === 'loan_given' && $a->net > 0) as $a) {
            $lines[] = Lines::make('acc:'.$a->code, 'asset', 'dues', $a->net, $which !== 'none', ['name' => $a->name, 'note' => $which === 'none' ? 'dues_none' : 'lent']);
        }

        $lines[] = $ahead > 0 ? Lines::make('supplier_ahead', 'asset', 'left', $ahead, false, ['key' => 'supplier_ahead', 'note' => 'advance']) : null;

        return $lines;
    }

    /** What is there but not counted, each with its reason. @return list<?array<string, mixed>> */
    private static function notForSale(Collection $accounts): array
    {
        $fixed = (int) $accounts->filter(fn (object $a) => $a->subtype === 'fixed_asset' && $a->code !== '1420')->sum('net');
        $lines = [$fixed > 0 ? Lines::make('fixed', 'asset', 'left', $fixed, false, ['key' => 'fixed', 'note' => 'not_for_sale']) : null];

        foreach ($accounts as $a) {
            if ($a->type !== 'asset' || $a->net <= 0 || self::isMoney($a) || in_array($a->subtype, ['inventory', 'loan_given'], true) || in_array($a->code, self::APART, true)
                || ($a->subtype === 'fixed_asset' && $a->code !== '1420')) {
                continue;
            }

            $lines[] = Lines::make('acc:'.$a->code, 'asset', 'left', $a->net, false, ['name' => $a->name, 'note' => $a->subtype === 'advance' ? 'advance' : 'ask']);
        }

        return $lines;
    }

    /** @return list<?array<string, mixed>> */
    private static function owedNow(Collection $accounts, Collection $dues, string $which): array
    {
        $on = $which !== 'none';
        $credit = fn (string $code) => -(int) ($accounts->get($code)?->net ?? 0);
        $tax = max(0, $credit('2050') + $credit('1150')) + max(0, $credit('2170'));
        $line = fn (string $id, int $sum) => $sum > 0 ? Lines::make($id, 'debt', 'now', $sum, $on, ['key' => $id, 'note' => $on ? null : 'debts_none']) : null;
        $lines = [
            $line('suppliers', (int) $dues->where('group', 'supplier')->where('side', DuesBook::PAY)->sum('amount')),
            $line('wages', $credit('2020')),
            $line('tax', $tax),
        ];

        foreach (self::NOW as $code) {
            $lines[] = $credit($code) > 0 ? Lines::make('acc:'.$code, 'debt', 'now', $credit($code), $on, ['name' => $accounts[$code]->name, 'note' => $on ? null : 'debts_none']) : null;
        }

        return $lines;
    }

    /** Loans taken and things bought in instalments: what is late and the next instalment now, the rest later. @return list<?array<string, mixed>> */
    private static function loans(Collection $accounts, string $day, string $which): array
    {
        $total = -(int) $accounts->filter(fn (object $a) => $a->type === 'liability' && $a->subtype === 'loan')->sum('net');

        if ($total <= 0) {
            return [];
        }

        [$running, $open] = [0, 0];
        $plans = InstalmentPlan::query()->running()->with('rows')->get();
        $money = InstalmentMoney::ofMany($plans);

        foreach ($plans as $plan) {
            $running += self::running(array_map(fn (array $r) => [$r['due_on'], $r['left']], InstalmentMoney::rows($plan, $money[(string) $plan->getKey()])), $day);
        }

        // Not through InstalmentBook::open(): that leaves out loans for people who may not see them, and here the sum would be short without a word.
        $loans = Loan::query()->active()->get()->filter->isTaken()->values();
        $paid = InstalmentBook::paidOnLoans($loans);

        foreach ($loans as $loan) {
            $balance = max(0, Loans::balance($loan, $day));

            if ($loan->hasPlan()) {
                $rows = array_map(fn (array $r) => [$r['due_on'], $r['state'] === 'paid' ? 0 : $r['amount'] - $r['paid']], LoanSchedule::instalments($loan, $paid[(string) $loan->operation_id] ?? 0));
                $running += $balance > 0 ? self::running($rows, $day) : 0;
            } elseif ($loan->due_on !== null && $loan->due_on->toDateString() <= $day) {
                $running += $balance;
            } elseif ($loan->due_on === null) {
                $open += $balance;
            }
        }

        $open = min($open, max(0, $total - $running));
        $rest = max(0, $total - $running - $open);

        return [
            $running > 0 ? Lines::make('instalments', 'debt', 'now', $running, $which !== 'none', ['key' => 'instalments', 'note' => $which === 'none' ? 'debts_none' : 'instalments']) : null,
            $open > 0 ? Lines::make('loans_open', 'debt', 'later', $open, $which === 'all', ['key' => 'loans_open', 'note' => 'loans_open']) : null,
            $rest > 0 ? Lines::make('loans_rest', 'debt', 'later', $rest, $which === 'all', ['key' => 'loans_rest', 'note' => 'loans_rest']) : null,
        ];
    }

    /** What is late and the next one after that day. @param list<array{0: string, 1: int}> $rows day and what is left of it */
    private static function running(array $rows, string $day): int
    {
        $sum = 0;

        foreach ($rows as [$due, $left]) {
            if ($left <= 0) {
                continue;
            }

            $sum += $left;

            if ($due > $day) {
                break;
            }
        }

        return $sum;
    }

    /** @return list<?array<string, mixed>> */
    private static function owedLater(Collection $accounts, Collection $dues, string $which): array
    {
        $all = $which === 'all';
        $ahead = (int) $dues->where('group', 'customer')->where('side', DuesBook::PAY)->sum('amount');
        $lines = [$ahead > 0 ? Lines::make('customer_ahead', 'debt', 'later', $ahead, $all, ['key' => 'customer_ahead', 'note' => 'customer_ahead']) : null];

        foreach ($accounts as $a) {
            $owed = $a->type === 'liability' && $a->subtype !== 'loan' && $a->net < 0 && ! in_array($a->code, [...self::APART, ...self::NOW], true);

            if ($owed) {
                $lines[] = Lines::make('acc:'.$a->code, 'debt', 'later', -$a->net, $all, ['name' => $a->name, 'note' => in_array($a->code, self::LATER, true) ? 'held' : 'ask_debt']);
            } elseif ($a->type === 'asset' && self::isMoney($a) && $a->net < 0) {
                $lines[] = Lines::make('acc:'.$a->code, 'debt', 'later', -$a->net, false, ['name' => $a->name, 'note' => 'below_zero']);
            }
        }

        return $lines;
    }
}
