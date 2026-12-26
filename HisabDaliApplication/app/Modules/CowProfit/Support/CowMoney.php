<?php

namespace App\Modules\CowProfit\Support;

use App\Models\Business;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use Illuminate\Support\Facades\DB;

/**
 * M58.06 Money and litres of the animals of a dairy farm by month, the money
 * always out of the ledger, in paisa:
 *
 *  - milk: what sales of milk put in her name (a bill of a month is shared
 *    over the cows by their litres when it is written); more: dung and other
 *    income in her name.
 *  - feed, treatment, breeding, other: what keeping her cost.
 *  - left: milk + more - these four.
 *  - bought (price, toll, broker, carriage) and sold (price less what the
 *    sale cost) stand apart: they are no matter of a month.
 *
 * left + sold - bought is what UnitMoney calls left. Reads only. Added by hand (batch 36).
 */
final class CowMoney
{
    public const COSTS = ['feed', 'treatment', 'breeding', 'other'];

    public const NONE = ['litres' => 0.0, 'milk' => 0, 'more' => 0, 'feed' => 0, 'treatment' => 0, 'breeding' => 0, 'other' => 0, 'income' => 0, 'cost' => 0, 'left' => 0, 'bought' => 0, 'sold' => 0];

    /**
     * @param  string|null  $unitId  one animal, or all
     * @return array<string, array<string, array<string, int|float>>> unit id => 'YYYY-MM' => as NONE; only months with something
     */
    public static function months(Business $b, string $from, string $to, ?string $unitId = null): array
    {
        $out = [];
        $rows = DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->join('livestock_units as u', fn ($j) => $j->on('u.asset_id', '=', 'll.asset_id')->whereNull('ll.operation_id')->where('u.form', 'animal'))->leftJoin('livestock_trades as t', 't.voucher_id', '=', 'e.voucher_id')
            ->where('ll.business_id', $b->getKey())->where('ll.is_closing', false)->whereIn('a.account_type', ['income', 'expense'])->whereBetween('ll.entry_date', [$from, $to])->when($unitId !== null, fn ($q) => $q->where('u.id', $unitId))
            ->groupByRaw('1, 2, 3, 4, 5, 6, 7')
            ->selectRaw("u.id as id, to_char(ll.entry_date, 'YYYY-MM') as month, a.code, a.account_type as side, v.voucher_type as type, (select x.what from livestock_trade_lines x where x.livestock_trade_id = t.id order by x.line_no limit 1) as what,
                (a.code = ? and exists (select 1 from livestock_records r where r.voucher_id = e.voucher_id and r.kind = 'breeding')) as breeding, (sum(ll.debit) - sum(ll.credit))::bigint as net", [LivestockBooksSettings::CARE])->get();

        foreach ($rows as $r) {
            $out[$r->id][$r->month] ??= self::NONE;
            [$part, $sign] = self::part($r);
            $out[$r->id][$r->month][$part] += $sign * (int) $r->net;
        }

        foreach (DB::table('livestock_records')->where('business_id', $b->getKey())->whereNull('cancelled_at')->whereNull('livestock_batch_id')->where('kind', 'milk')->whereBetween('done_on', [$from, $to])->when($unitId !== null, fn ($q) => $q->where('livestock_unit_id', $unitId))
            ->groupByRaw('1, 2')->selectRaw("livestock_unit_id as id, to_char(done_on, 'YYYY-MM') as month, sum(qty) as litres")->get() as $r) {
            $out[$r->id][$r->month] ??= self::NONE;
            $out[$r->id][$r->month]['litres'] += (float) $r->litres;
        }

        return array_map(fn (array $months) => array_map(self::sums(...), $months), $out);
    }

    /** @param iterable<array<string, int|float>> $rows @return array<string, int|float> */
    public static function sum(iterable $rows): array
    {
        $sum = self::NONE;

        foreach ($rows as $row) {
            foreach ($sum as $key => $_) {
                $sum[$key] += $row[$key];
            }
        }

        $sum['litres'] = round($sum['litres'], 3);

        return $sum;
    }

    /** @return array{0: string, 1: int} which part, and the sign of debit - credit */
    private static function part(object $r): array
    {
        $code = (string) $r->code;

        if ($r->side === 'income') {
            return [$code === LivestockBooksSettings::SOLD ? 'sold' : ($r->what === 'milk' ? 'milk' : 'more'), -1];
        }

        return match (true) {
            $code === LivestockBooksSettings::BOUGHT, $r->type === 'livestock_purchase' => ['bought', 1],
            // What selling the animal cost comes off its price.
            $r->type === 'livestock_sale' && $r->what === 'heads' => ['sold', -1],
            $code === LivestockBooksSettings::FEED => ['feed', 1],
            $code === LivestockBooksSettings::CARE => [$r->breeding ? 'breeding' : 'treatment', 1],
            default => ['other', 1],
        };
    }

    /** @param array<string, int|float> $m @return array<string, int|float> */
    private static function sums(array $m): array
    {
        $m['income'] = $m['milk'] + $m['more'];
        $m['cost'] = $m['feed'] + $m['treatment'] + $m['breeding'] + $m['other'];
        $m['left'] = $m['income'] - $m['cost'];

        return $m;
    }
}
