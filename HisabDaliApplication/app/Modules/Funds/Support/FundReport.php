<?php

namespace App\Modules\Funds\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalEntry;
use App\Modules\Funds\Models\Fund;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;

/**
 * M48.05 What every fund had, got, spent and gave to another between two
 * days, from the ledger, in paisa. Money only: a bill not paid yet is in no
 * fund. What came in and went out is told by heading: the other side of each
 * entry that moved money; where an entry has more than one, by their share.
 * Something taken back takes its sum away from its heading, on the day the
 * ledger takes it back. Pay, arrears of pay and advances to staff are one
 * heading (key "pay", without a person).
 *
 * The closing sums of all funds together are the money of the business.
 * Added by hand (batch 30).
 */
final class FundReport
{
    /** Pay of the month, pay owed, advances to staff: one line, "pay". */
    private const PAY = ['5140', '2020', '1110'];

    /**
     * The general fund first (fund_id null), then the others in their order; one that is put away only while something moved or stands in it.
     *
     * @return list<array{fund_id: ?string, name: string, kind: ?string, opening: int, in: list<array{key: string, code: ?string, name: string, paisa: int}>, in_total: int, out: list<array{key: string, code: ?string, name: string, paisa: int}>, out_total: int, moved_in: int, moved_out: int, closing: int}>
     */
    public static function month(Business $business, string $from, string $until): array
    {
        $id = (string) $business->getKey();
        $before = Funds::moneys($id, date('Y-m-d', strtotime($from.' -1 day')));
        $closing = Funds::moneys($id, $until);
        [$sums, $moved] = [self::sums($id, $from, $until), self::moved($id, $from, $until)];
        $names = self::names($id, $sums);
        $out = [];

        $funds = Fund::query()->withoutGlobalScope('business')->where('business_id', $id)->orderByDesc('active')->orderBy('sort')->orderBy('name')->get();

        foreach ([null, ...$funds->all()] as $fund) {
            $key = $fund === null ? '' : (string) $fund->getKey();
            $row = ['fund_id' => $fund?->getKey(), 'name' => $fund === null ? (string) Funds::say('general') : (string) $fund->name, 'kind' => $fund?->kind, 'opening' => $before[$key] ?? 0];

            foreach (['in', 'out'] as $side) {
                $row[$side] = collect($sums[$key][$side] ?? [])->filter()->map(fn (int $paisa, int|string $head) => ['key' => (string) $head, 'code' => $names[$head]['code'] ?? null, 'name' => $names[$head][$side] ?? (string) $head, 'paisa' => $paisa])
                    ->sortByDesc('paisa')->values()->all();
                $row[$side.'_total'] = (int) array_sum(array_column($row[$side], 'paisa'));
            }

            $row += ['moved_in' => $moved[$key]['in'] ?? 0, 'moved_out' => $moved[$key]['out'] ?? 0, 'closing' => $closing[$key] ?? 0];

            if ($fund === null || $fund->active || $row['opening'] !== 0 || $row['closing'] !== 0 || $row['in'] !== [] || $row['out'] !== [] || $row['moved_in'] !== 0 || $row['moved_out'] !== 0) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * M51.04 One fund: what came by heading and giver, what went by heading
     * and project. The givers stand here as ids; whether a name is shown is
     * asked by the page. Batch 32.
     *
     * @return array{in: array<string, array<string, int>>, out: array<string, array<string, int>>} heading => id of the party or of the work ('' = none) => paisa
     */
    public static function split(Business $business, string $fundId, string $from, string $until): array
    {
        $id = (string) $business->getKey();
        $out = [];

        foreach (['in' => 'party_id', 'out' => 'operation_id'] as $side => $column) {
            $out[$side] = [];

            foreach (self::sums($id, $from, $until, $fundId, $column)[$fundId][$side] ?? [] as $key => $paisa) {
                [$head, $of] = explode('|', $key);
                $paisa === 0 || $out[$side][$head][$of] = ($out[$side][$head][$of] ?? 0) + $paisa;
            }
        }

        return $out;
    }

    /** What came together for a fund since it began, spent or not: money in, and moved to it less moved away. @return array<string, int> fund id => paisa */
    public static function collected(string $businessId): array
    {
        $rows = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->whereNotNull('l.fund_id')->whereIn('a.account_type', ['expense', 'asset', 'liability'])->where('a.is_payment_account', false)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('ledger_lines as p')->join('accounts as pa', 'pa.id', '=', 'p.account_id')->whereColumn('p.entry_id', 'l.entry_id')->where('pa.is_payment_account', true))
            ->groupBy('l.fund_id')->selectRaw('l.fund_id, sum(l.debit - l.credit) as spent')->pluck('spent', 'fund_id');

        return collect(Funds::moneys($businessId))->map(fn (int $has, string $id) => $has + (int) ($rows[$id] ?? 0))->except('')->all();
    }

    /** All funds as one, for the bottom line: the same keys without the headings; what moved between them is nothing for the whole. @param list<array<string, mixed>> $rows @return array{opening: int, in_total: int, out_total: int, moved_in: int, moved_out: int, closing: int} */
    public static function whole(array $rows): array
    {
        return array_map(fn (string $k) => (int) array_sum(array_column($rows, $k)), array_combine($k = ['opening', 'in_total', 'out_total', 'moved_in', 'moved_out', 'closing'], $k));
    }

    /** One heading over all funds, or within one: key => paisa, for comparing months. @return array<string, array{name: string, paisa: int}> */
    public static function heads(array $rows, string $side): array
    {
        $out = [];

        foreach ($rows as $row) {
            foreach ($row[$side] as $head) {
                $out[$head['key']] = ['name' => $head['name'], 'paisa' => ($out[$head['key']]['paisa'] ?? 0) + $head['paisa']];
            }
        }

        uasort($out, fn (array $a, array $b) => $b['paisa'] <=> $a['paisa']);

        return $out;
    }

    /** fund ('' = general) => in|out => heading (an account id, or "pay") => paisa; with $split the key is "heading|id" of that column. @return array<string, array<string, array<string, int>>> */
    private static function sums(string $id, string $from, string $until, ?string $fund = null, ?string $split = null): array
    {
        $lines = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')
            ->where('l.business_id', $id)->whereBetween('l.entry_date', [$from, $until])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('ledger_lines as p')->join('accounts as pa', 'pa.id', '=', 'p.account_id')->whereColumn('p.entry_id', 'l.entry_id')->where('pa.is_payment_account', true))
            ->when($fund !== null, fn ($q) => $q->where('l.fund_id', $fund))
            // Only a heading of income says who gave it; what is owed to or by somebody is nobody's gift.
            ->when($split !== null, fn ($q) => $q->selectRaw(($of = $split === 'party_id' ? "case when a.account_type = 'income' then l.party_id end" : 'l.operation_id').' as split_id')->groupByRaw($of))
            ->groupBy('l.entry_id', 'l.fund_id', 'l.account_id', 'a.code', 'a.is_payment_account', 'e.entry_kind')
            ->selectRaw('l.entry_id, l.fund_id, l.account_id, a.code, a.is_payment_account as money, e.entry_kind, sum(l.credit - l.debit) as paisa')
            ->orderBy('l.entry_id')->orderBy('l.account_id')->cursor();
        [$sums, $group, $at] = [[], [], null];

        foreach ($lines as $line) {
            $key = $line->entry_id.'|'.$line->fund_id;

            if ($at !== $line->entry_id) {
                self::share($sums, $group);
                [$group, $at] = [[], $line->entry_id];
            }

            $part = &$group[$key];
            $part ??= ['fund' => (string) $line->fund_id, 'back' => $line->entry_kind === JournalEntry::REVERSAL, 'money' => 0, 'heads' => []];
            $head = in_array((string) $line->code, self::PAY, true) ? 'pay' : (string) $line->account_id;
            $split === null || $head .= '|'.($head === 'pay' ? '' : $line->split_id);

            if ($line->money) {
                // Credit minus debit: what left a money account is plus here.
                $part['money'] -= (int) $line->paisa;
            } elseif ((string) $line->code !== FundMoves::ACCOUNT) {
                $part['heads'][$head] = ($part['heads'][$head] ?? 0) + (int) $line->paisa;
            }

            unset($part);
        }

        self::share($sums, $group);

        return $sums;
    }

    /** Lay the money of one entry on its headings: those of the side it came from or went to, by share, the rest to the biggest. */
    private static function share(array &$sums, array $group): void
    {
        foreach ($group as $part) {
            if ($part['money'] === 0) {
                continue;
            }

            // A thing taken back is less of what it was, not something new on the other side.
            $sign = $part['money'] > 0 ? 1 : -1;
            [$side, $count] = $part['back'] ? [$sign > 0 ? 'out' : 'in', -1] : [$sign > 0 ? 'in' : 'out', 1];
            $heads = array_filter(array_map(fn (int $p) => max(0, $p * $sign), $part['heads']));
            $all = array_sum($heads);
            $left = $total = abs($part['money']);

            if ($all === 0) {
                continue;
            }

            arsort($heads);
            $first = array_key_first($heads);

            foreach ($heads as $head => $paisa) {
                if ($head !== $first) {
                    // Whole paisa all the way: a fraction made 6,999 of 7,000. Paid in full = the sum of the heading itself.
                    $got = $total === $all ? $paisa : min($left, Num::mulDiv($total, $paisa, $all));
                    $left -= $got;
                    $sums[$part['fund']][$side][$head] = ($sums[$part['fund']][$side][$head] ?? 0) + $got * $count;
                }
            }

            $sums[$part['fund']][$side][$first] = ($sums[$part['fund']][$side][$first] ?? 0) + $left * $count;
        }
    }

    /** What went from fund to fund; a move taken back takes its sum away. @return array<string, array{in: int, out: int}> */
    private static function moved(string $id, string $from, string $until): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')
            ->where('l.business_id', $id)->where('a.code', FundMoves::ACCOUNT)->whereBetween('l.entry_date', [$from, $until])->groupBy('l.fund_id')
            ->selectRaw("l.fund_id, sum(case when e.entry_kind = 'reversal' then -l.debit else l.credit end) as came, sum(case when e.entry_kind = 'reversal' then -l.credit else l.debit end) as went")
            ->get()->mapWithKeys(fn ($r) => [(string) $r->fund_id => ['in' => (int) $r->came, 'out' => (int) $r->went]])->all();
    }

    /** heading => code and the words for in and out. @return array<string, array{code: ?string, in: string, out: string}> */
    public static function names(string $id, array $sums): array
    {
        $keys = array_values(array_unique(array_merge(...array_map(fn (array $s) => array_merge(...array_values(array_map(fn (array $h) => array_map('strval', array_keys($h)), $s))), array_values($sums)) ?: [[]])));
        $names = ['pay' => ['code' => null, 'in' => (string) Funds::say('report.pay'), 'out' => (string) Funds::say('report.pay')]];

        foreach (Account::withoutGlobalScope('business')->where('business_id', $id)->whereIn('id', array_diff($keys, ['pay']))->get() as $account) {
            $names[(string) $account->getKey()] = ['code' => (string) $account->code] + array_map(fn (string $side) => Lang::has($k = 'funds.report.heads.'.$account->code.'.'.$side) ? (string) __($k) : $account->label(), ['in' => 'in', 'out' => 'out']);
        }

        return $names;
    }
}
