<?php

namespace App\Modules\FatProfit\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M59.05 What one animal cost and brought in, always out of the ledger, in
 * paisa. The same lines as LivestockBooks\UnitMoney, told apart further:
 *
 *  - bought: its price; bought_other: toll, broker and carriage of the purchase.
 *  - feed, care (medicine and vaccines), labour (wages), other.
 *  - cost: all of these together.
 *  - sold: its price less sale_cost (what the sale itself cost: commission,
 *    carriage); sold_gross is the price alone.
 *  - produce: dung and the like that was sold in its name.
 *  - left: sold + produce - cost. The same as UnitMoney's left.
 *
 * Reads only. Added by hand (batch 36).
 */
final class AnimalResult
{
    /** Parts of the cost in the order they are read. */
    public const COSTS = ['bought', 'bought_other', 'feed', 'care', 'labour', 'other'];

    /** Parts that keep an animal, without buying it. */
    public const KEEP = ['feed', 'care', 'labour', 'other'];

    public const NONE = ['bought' => 0, 'bought_other' => 0, 'feed' => 0, 'care' => 0, 'labour' => 0, 'other' => 0, 'cost' => 0, 'sold' => 0, 'left' => 0, 'sold_gross' => 0, 'sale_cost' => 0, 'produce' => 0];

    /** @return array{bought: int, bought_other: int, feed: int, care: int, labour: int, other: int, cost: int, sold: int, left: int, sold_gross: int, sale_cost: int, produce: int} */
    public static function of(Business $b, LivestockUnit $unit, ?string $from = null, ?string $to = null): array
    {
        return self::many($b, collect([$unit]), $from, $to)[(string) $unit->getKey()];
    }

    /**
     * @param  Collection<int, LivestockUnit>  $units
     * @return array<string, array<string, int>> unit id => as of(); every unit is there, with NONE when nothing is written
     */
    public static function many(Business $b, Collection $units, ?string $from = null, ?string $to = null): array
    {
        $out = $units->mapWithKeys(fn (LivestockUnit $u) => [(string) $u->getKey() => self::NONE])->all();

        if ($out === []) {
            return [];
        }

        $labour = (array) FatProfitSettings::get('labour');
        $labour = (array) ($labour[ChartTemplates::templateFor($b->type)] ?? $labour['general'] ?? []);

        foreach (self::lines($b, array_keys($out))->when($from !== null, fn ($q) => $q->where('ll.entry_date', '>=', $from))->when($to !== null, fn ($q) => $q->where('ll.entry_date', '<=', $to))
            ->groupBy('u.id', 'a.code', 'a.account_type', 'v.voucher_type')->selectRaw('u.id as id, a.code, a.account_type as side, v.voucher_type as type, (sum(ll.debit) - sum(ll.credit))::bigint as net')->get() as $r) {
            $out[$r->id][self::part((string) $r->code, (string) $r->side, (string) $r->type, $labour)] += $r->side === 'income' ? -(int) $r->net : (int) $r->net;
        }

        return array_map(self::sums(...), $out);
    }

    /** All rows together. @param iterable<array<string, int>> $rows @return array<string, int> */
    public static function sum(iterable $rows): array
    {
        $sum = self::NONE;

        foreach ($rows as $row) {
            foreach ($sum as $key => $_) {
                $sum[$key] += $row[$key];
            }
        }

        return $sum;
    }

    /**
     * What keeping it cost between two days of its own (both counted): for the
     * cost of a kilo grown between two weighings.
     *
     * @param  array<string, array{0: string, 1: string}>  $spans  unit id => first and last day
     * @return array<string, int>
     */
    public static function kept(Business $b, array $spans): array
    {
        if ($spans === []) {
            return [];
        }

        $rows = implode(', ', array_fill(0, count($spans), '(?::uuid, ?::date, ?::date)'));
        $values = [];

        foreach ($spans as $id => [$from, $to]) {
            array_push($values, (string) $id, $from, $to);
        }

        $sums = self::lines($b, array_keys($spans))->join(DB::raw("(values {$rows}) as w(id, f, t)"), 'w.id', '=', 'u.id')->addBinding($values, 'join')
            ->whereColumn('ll.entry_date', '>=', 'w.f')->whereColumn('ll.entry_date', '<=', 'w.t')->where('a.account_type', 'expense')->where('a.code', '!=', LivestockBooksSettings::BOUGHT)
            ->whereRaw("coalesce(v.voucher_type, '') not in ('livestock_purchase', 'livestock_sale')")->groupBy('u.id')->selectRaw('u.id as id, (sum(ll.debit) - sum(ll.credit))::bigint as net')->pluck('net', 'id');

        return collect($spans)->map(fn (array $_, string $id) => (int) ($sums[$id] ?? 0))->all();
    }

    /** Income and expense lines of these animals, as UnitMoney reads them. @param list<string> $ids */
    private static function lines(Business $b, array $ids): Builder
    {
        return DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->join('livestock_units as u', fn ($j) => $j->on('u.asset_id', '=', 'll.asset_id')->whereNull('ll.operation_id'))
            ->where('ll.business_id', $b->getKey())->where('ll.is_closing', false)->whereIn('a.account_type', ['income', 'expense'])->whereIn('u.id', $ids);
    }

    /** @param list<string> $labour */
    private static function part(string $code, string $side, string $type, array $labour): string
    {
        return match (true) {
            $side === 'income' => $code === LivestockBooksSettings::SOLD ? 'sold_gross' : 'produce',
            $type === 'livestock_sale' => 'sale_cost',
            $code === LivestockBooksSettings::BOUGHT => 'bought',
            $code === LivestockBooksSettings::FEED => 'feed',
            $code === LivestockBooksSettings::CARE => 'care',
            $type === 'livestock_purchase' => 'bought_other',
            in_array($code, $labour, true) => 'labour',
            default => 'other',
        };
    }

    /** @param array<string, int> $m @return array<string, int> */
    private static function sums(array $m): array
    {
        $m['cost'] = $m['bought'] + $m['bought_other'] + $m['feed'] + $m['care'] + $m['labour'] + $m['other'];
        $m['sold'] = $m['sold_gross'] - $m['sale_cost'];
        $m['left'] = $m['sold'] + $m['produce'] - $m['cost'];

        return $m;
    }
}
