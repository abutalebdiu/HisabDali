<?php

namespace App\Modules\HomeReports\Support;

use App\Models\Business;
use App\Modules\ProfitLoss\Support\ProfitService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M52.06 What a month or a year brought into a home and what it took, read
 * from the ledger and kept nowhere. Money moved between own accounts, put
 * into savings, lent or borrowed is neither income nor expense; why() says
 * where it went, so that the figures meet the money that is there. The entry
 * that closes a year counts nowhere (M13.20). Paisa. Added by hand (batch 32).
 */
final class HomeFigures
{
    public const SAVINGS = '1510';

    public const LENT = '1120';

    public const BORROWED = '2100';

    /** Opening balances: what was there before the book began. */
    private const START = ['3010', '3030'];

    /** @return array{income: list<array{id: string, code: string, name: string, paisa: int}>, expense: list<array{id: string, code: string, name: string, paisa: int}>, in: int, out: int, left: int} the largest first */
    public static function flows(string $businessId, string $from, string $to): array
    {
        $out = ['income' => [], 'expense' => []];

        foreach (ProfitService::sections($businessId, $from, $to) as $section => $part) {
            foreach ($part['lines'] as $l) {
                $out[$section === 'income' ? 'income' : 'expense'][] = ['id' => $l['account_id'], 'code' => $l['code'], 'name' => $l['name'], 'paisa' => $l['amount']];
            }
        }

        foreach ($out as $side => $rows) {
            usort($rows, fn (array $a, array $b) => [$b['paisa'], $a['code']] <=> [$a['paisa'], $b['code']]);
            $out[$side] = $rows;
        }

        $in = array_sum(array_column($out['income'], 'paisa'));
        $gone = array_sum(array_column($out['expense'], 'paisa'));

        return $out + ['in' => $in, 'out' => $gone, 'left' => $in - $gone];
    }

    /** Income and expense of every month in the days, months without an entry too. @return array<string, array{in: int, out: int, left: int, entries: int}> "2026-12" => */
    public static function months(string $businessId, string $from, string $to): array
    {
        $rows = DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->where('ll.business_id', $businessId)->whereIn('a.account_type', ['income', 'expense'])->where('ll.is_closing', false)->whereBetween('ll.entry_date', [$from, $to])
            ->groupByRaw("to_char(ll.entry_date, 'YYYY-MM')")
            ->selectRaw("to_char(ll.entry_date, 'YYYY-MM') AS month, COUNT(*) AS n, COALESCE(SUM(CASE WHEN a.account_type = 'income' THEN ll.credit - ll.debit END), 0) AS income, COALESCE(SUM(CASE WHEN a.account_type = 'expense' THEN ll.debit - ll.credit END), 0) AS expense")
            ->get()->keyBy('month');
        $out = [];

        for ($day = CarbonImmutable::parse($from)->startOfMonth(); $day->toDateString() <= $to; $day = $day->addMonth()) {
            $r = $rows->get($month = $day->format('Y-m'));
            $out[$month] = ['in' => (int) ($r->income ?? 0), 'out' => (int) ($r->expense ?? 0), 'left' => (int) ($r->income ?? 0) - (int) ($r->expense ?? 0), 'entries' => (int) ($r->n ?? 0)];
        }

        return $out;
    }

    /** Every place where money is, before the first day and at the end of the last. @return list<array{id: string, name: string, opening: int, closing: int}> */
    public static function accounts(string $businessId, string $from, string $to): array
    {
        $en = app()->getLocale() === 'en';

        return DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->where('ll.business_id', $businessId)->where('a.is_payment_account', true)->where('ll.entry_date', '<=', $to)
            ->groupBy('a.id', 'a.code', 'a.name_bn', 'a.name_en')->orderBy('a.code')
            ->selectRaw('a.id, a.name_bn, a.name_en, SUM(CASE WHEN ll.entry_date < ? THEN ll.debit - ll.credit ELSE 0 END) AS opening, SUM(ll.debit - ll.credit) AS closing, SUM(CASE WHEN ll.entry_date >= ? THEN 1 ELSE 0 END) AS n', [$from, $from])
            ->get()
            ->filter(fn ($a) => (int) $a->opening !== 0 || (int) $a->closing !== 0 || (int) $a->n > 0)
            ->map(fn ($a) => ['id' => (string) $a->id, 'name' => (string) ($en ? ($a->name_en ?: $a->name_bn) : $a->name_bn), 'opening' => (int) $a->opening, 'closing' => (int) $a->closing])
            ->values()->all();
    }

    /**
     * Money that came or went and is neither income nor expense: put into
     * savings (minus) or taken out, lent or got back, borrowed or given back,
     * what was there at the start, and the rest. With what is left of income
     * and expense they make the change of the money that is there.
     *
     * @return array{saving: int, lent: int, borrowed: int, start: int, rest: int}
     */
    public static function why(string $businessId, string $from, string $to): array
    {
        $rows = DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->where('ll.business_id', $businessId)->whereNotIn('a.account_type', ['income', 'expense'])->where('a.is_payment_account', false)
            ->where('ll.is_closing', false)->whereBetween('ll.entry_date', [$from, $to])
            ->groupBy('a.code')->selectRaw('a.code, SUM(ll.credit) - SUM(ll.debit) AS net')->pluck('net', 'code');
        $out = ['saving' => 0, 'lent' => 0, 'borrowed' => 0, 'start' => 0, 'rest' => 0];

        foreach ($rows as $code => $net) {
            $out[match (true) {
                (string) $code === self::SAVINGS => 'saving',
                (string) $code === self::LENT => 'lent',
                (string) $code === self::BORROWED => 'borrowed',
                in_array((string) $code, self::START, true) => 'start',
                default => 'rest',
            }] += (int) $net;
        }

        return $out;
    }

    /** What there was before the first day, and by how much every month changed it. @return array{0: int, 1: array<string, int>} */
    public static function moneyMoves(string $businessId, string $from, string $to): array
    {
        $lines = fn () => DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')->where('ll.business_id', $businessId)->where('a.is_payment_account', true);

        return [
            (int) $lines()->where('ll.entry_date', '<', $from)->selectRaw('COALESCE(SUM(ll.debit) - SUM(ll.credit), 0) AS s')->value('s'),
            $lines()->whereBetween('ll.entry_date', [$from, $to])->groupByRaw("to_char(ll.entry_date, 'YYYY-MM')")->selectRaw("to_char(ll.entry_date, 'YYYY-MM') AS month, SUM(ll.debit) - SUM(ll.credit) AS s")->pluck('s', 'month')->map(fn ($v) => (int) $v)->all(),
        ];
    }

    /** First month with anything in the books, "2026-11"; the present month when there is nothing. */
    public static function firstMonth(Business $business): string
    {
        $day = DB::table('ledger_entries')->where('business_id', $business->getKey())->min('entry_date');

        return $day ? substr((string) $day, 0, 7) : now('Asia/Dhaka')->format('Y-m');
    }
}
