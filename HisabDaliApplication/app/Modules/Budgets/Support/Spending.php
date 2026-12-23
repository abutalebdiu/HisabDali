<?php

namespace App\Modules\Budgets\Support;

use App\Modules\CoreReports\Support\ExpenseReport;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M23.07 What was spent, from the ledger only, never kept anywhere. Added by
 * hand (batch 23).
 *
 *  - By the day of the voucher: an entry that came in when its period was
 *    closed is posted later but has the day a person wrote (written_on), and
 *    that is its month here. The expense report goes by the day of posting,
 *    so the two can differ in a month that was closed.
 *  - An entry that was reversed counts nowhere, nor does its reversal; so a
 *    correction made later changes the month of the voucher, not today's.
 *  - Lines that close a fiscal year never count (M13.20).
 *
 * Read by the index (business, account, day), whatever the size of the books.
 */
final class Spending
{
    /**
     * @param  list<string>  $accounts
     * @return array<string, array<string, array{paisa: int, days: int}>> month => account => net cost, and on how many days there was any
     */
    public static function monthly(string $businessId, string $from, string $to, array $accounts, ?string $assetId = null): array
    {
        $out = [];

        foreach (self::rows($businessId, $from, $to, $accounts, $assetId === null ? null : [$assetId]) as $r) {
            $out[(string) $r->month][(string) $r->account_id] = ['paisa' => (int) $r->paisa, 'days' => (int) $r->days];
        }

        return $out;
    }

    /**
     * One month for several assets at once.
     *
     * @param  list<string>  $accounts
     * @param  list<string>  $assets
     * @return array<string, array<string, int>> asset => account => paisa
     */
    public static function byAsset(string $businessId, string $month, array $accounts, array $assets): array
    {
        $out = [];

        foreach (self::rows($businessId, Months::first($month), Months::last($month), $accounts, $assets) as $r) {
            $out[(string) $r->asset][(string) $r->account_id] = (int) $r->paisa;
        }

        return $out;
    }

    /** @param array<string, array{paisa: int, days: int}> $month one month of monthly() @return array<string, int> */
    public static function paisa(array $month): array
    {
        return array_map(fn (array $a) => $a['paisa'], $month);
    }

    /** @param list<string> $accounts @param ?list<string> $assets @return list<object> */
    private static function rows(string $businessId, string $from, string $to, array $accounts, ?array $assets): array
    {
        if ($accounts === [] || $assets === []) {
            return [];
        }

        // Two halves, so that each finds its own index: entries on their own day, and those posted later than written.
        $all = self::half($businessId, $accounts, $assets)->whereNull('e.written_on')->whereBetween('ll.entry_date', [$from, $to])->selectRaw('ll.entry_date AS day')
            ->unionAll(self::half($businessId, $accounts, $assets)->whereNotNull('e.written_on')->whereBetween('e.written_on', [$from, $to])->selectRaw('e.written_on AS day'));

        return DB::query()->fromSub($all, 's')
            ->selectRaw("to_char(day, 'YYYY-MM') AS month, account_id, asset, SUM(debit) - SUM(credit) AS paisa, COUNT(DISTINCT day) AS days")
            ->groupByRaw("to_char(day, 'YYYY-MM'), account_id, asset")
            ->get()->all();
    }

    private static function half(string $businessId, array $accounts, ?array $assets): Builder
    {
        $q = DB::table('ledger_lines as ll')->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')
            ->where('ll.business_id', $businessId)->where('e.business_id', $businessId)->whereIn('ll.account_id', $accounts)->where('ll.is_closing', false)
            ->where('e.entry_kind', '<>', 'reversal')
            ->whereNotExists(fn ($r) => $r->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'e.id'))
            ->select(['ll.account_id', 'll.debit', 'll.credit']);

        if ($assets === null) {
            return $q->selectRaw('NULL::uuid AS asset');
        }

        // The asset of a line as the expense report has it: a crop cycle counts for its plot.
        $key = ExpenseReport::keyExpr('asset');

        return $q->leftJoin('operations as o', 'o.id', '=', 'll.operation_id')->leftJoin('assets as la', 'la.id', '=', 'll.asset_id')
            ->whereRaw($key.' IN ('.implode(', ', array_fill(0, count($assets), '?::uuid')).')', $assets)->selectRaw($key.' AS asset');
    }
}
