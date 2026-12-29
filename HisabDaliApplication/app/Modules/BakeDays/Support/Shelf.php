<?php

namespace App\Modules\BakeDays\Support;

use App\Models\Business;
use App\Modules\BakeGoods\Models\BakeGood;
use App\Modules\BakeGoods\Support\BakeBook;
use App\Modules\BakeGoods\Support\BakeSettings;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M67.02 How old is what stands on the shelf: what is made first is taken as
 * sold first, so what is there now is of the newest batches. An estimate, and
 * the page says so. Days a good keeps are the shop's own word (shelf_days);
 * without them no last day is told. Added by hand (batch 40).
 */
final class Shelf
{
    public const PAST = 'past';

    public const LAST = 'last';

    public const GOOD = 'good';

    /** Its days are not written, or no batch says when it was made. */
    public const UNKNOWN = 'unknown';

    /**
     * Goods with something on hand in a store, the worst first.
     *
     * @return list<array{good: BakeGood, have: int, past: int, state: string, parts: list<array{day: ?string, qty: int, last: ?string, state: string}>}>
     */
    public static function of(Business $b, string $storeId): array
    {
        $goods = BakeBook::made($b)->keyBy(fn (BakeGood $g) => (string) $g->item_id);
        $have = self::have($b, $goods->keys()->map(strval(...))->all(), $storeId);
        $parts = self::parts($b, array_keys($have), $storeId);
        $today = BakeSettings::today();
        $out = [];

        foreach ($have as $id => $qty) {
            $good = $goods[$id];
            $left = $qty;
            $rows = [];

            foreach ($parts[$id] ?? [] as $p) {
                $take = min($left, $p['qty']);

                if ($take <= 0) {
                    break;
                }

                $last = $good->shelf_days === null ? null : CarbonImmutable::parse($p['day'])->addDays($good->shelf_days)->toDateString();
                $rows[] = ['day' => $p['day'], 'qty' => $take, 'last' => $last, 'state' => $last === null ? self::UNKNOWN : ($last < $today ? self::PAST : ($last === $today ? self::LAST : self::GOOD))];
                $left -= $take;
            }

            $left > 0 && $rows[] = ['day' => null, 'qty' => $left, 'last' => null, 'state' => self::UNKNOWN];
            $states = array_column($rows, 'state');
            $out[] = ['good' => $good, 'have' => $qty, 'past' => array_sum(array_column(array_filter($rows, fn (array $r) => $r['state'] === self::PAST), 'qty')),
                'state' => collect([self::PAST, self::LAST, self::GOOD, self::UNKNOWN])->first(fn (string $s) => in_array($s, $states, true)), 'parts' => $rows];
        }

        $order = array_flip([self::PAST, self::LAST, self::GOOD, self::UNKNOWN]);
        usort($out, fn (array $x, array $y) => $order[$x['state']] <=> $order[$y['state']]);

        return $out;
    }

    /** Goods past their days and goods on their last day. @return array{past: int, last: int} */
    public static function counts(Business $b, string $storeId): array
    {
        $states = array_count_values(array_column(self::of($b, $storeId), 'state'));

        return ['past' => $states[self::PAST] ?? 0, 'last' => $states[self::LAST] ?? 0];
    }

    /** @param list<string> $ids @return array<string, int> above zero */
    private static function have(Business $b, array $ids, string $storeId): array
    {
        $rows = DB::table('stock_balances')->where('business_id', $b->getKey())->where('stock_location_id', $storeId)->whereIn('item_id', $ids)->where('qty_base', '>', 0)->pluck('qty_base', 'item_id')->all();

        // In the order of the shop.
        return array_map(fn ($q) => Num::parse((string) $q, Num::QTY), array_replace(array_intersect_key(array_flip($ids), $rows), $rows));
    }

    /** Only as many of the newest batches as are needed for what is there. @param list<string> $ids @return array<string, list<array{day: string, qty: int}>> */
    private static function parts(Business $b, array $ids, string $storeId): array
    {
        $run = DB::table('bake_batches')->where('business_id', $b->getKey())->where('state', 'done')->whereIn('item_id', $ids)->groupBy('item_id', 'day')
            ->selectRaw('item_id, day, sum(qty) as qty, sum(sum(qty)) over (partition by item_id order by day desc) as run');
        $out = [];

        foreach (DB::query()->fromSub($run, 'x')->join('stock_balances as s', fn ($j) => $j->on('s.item_id', '=', 'x.item_id')->where('s.stock_location_id', $storeId))->whereRaw('x.run - x.qty < s.qty_base')->orderByDesc('x.day')->get(['x.item_id', 'x.day', 'x.qty']) as $r) {
            $out[(string) $r->item_id][] = ['day' => substr((string) $r->day, 0, 10), 'qty' => Num::parse((string) $r->qty, Num::QTY)];
        }

        return $out;
    }
}
