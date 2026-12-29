<?php

namespace App\Modules\FurnitureGoods\Support;

use App\Models\Business;
use App\Modules\FurnitureGoods\Models\FurnitureGood;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** M71.04 Finished furniture on hand, since when it stands and what was sold lately; read from the movements of the stock, nothing is stored. Added by hand (batch 42). */
final class Showroom
{
    /**
     * @return array{rows: list<array{good: FurnitureGood, qty: int, days: ?int, sold: int}>, sold: int} qty and sold in thousandths; days: of the oldest piece that is still there
     */
    public static function of(Business $b): array
    {
        $goods = FurnitureBook::query($b)->where('furniture_goods.kind', FurnitureGood::MADE)->get();
        $today = CarbonImmutable::parse(FurnitureSettings::today());
        $since = $today->subDays((int) FurnitureSettings::get('sold_days') - 1)->toDateString();
        $ids = $goods->pluck('item_id')->map(strval(...))->all();
        $came = $sold = $rows = [];

        if ($ids !== []) {
            // What was taken back stands beside the movement it takes back: both are left out.
            $moves = DB::table('stock_movements as m')->where('m.business_id', $b->getKey())->whereIn('m.item_id', $ids)->where('m.movement_type', '!=', 'reversal')
                ->whereNotExists(fn ($q) => $q->from('stock_movements as r')->whereColumn('r.reverses_movement_id', 'm.id'));
            $came = (clone $moves)->where('m.qty_base', '>', 0)->whereNotIn('m.movement_type', ['transfer_in', 'sale_return_in'])->groupBy('m.item_id', 'm.occurred_on')->orderByDesc('m.occurred_on')->selectRaw('m.item_id, m.occurred_on as day, sum(m.qty_base) as qty')->get()->groupBy('item_id');
            $sold = (clone $moves)->whereIn('m.movement_type', ['sale_out', 'sale_return_in'])->where('m.occurred_on', '>=', $since)->groupBy('m.item_id')->selectRaw('m.item_id, sum(m.qty_base) as qty')->pluck('qty', 'item_id');
        }

        foreach ($goods as $g) {
            $id = (string) $g->item_id;
            $qty = Num::parse((string) $g->item->stockQty(), Num::QTY);
            $rows[] = ['good' => $g, 'qty' => $qty, 'days' => self::days($qty, $came[$id] ?? [], $today), 'sold' => max(0, -Num::parse((string) ($sold[$id] ?? '0'), Num::QTY))];
        }

        // What stands longest first; what is gone at the end.
        usort($rows, fn (array $x, array $y) => [$y['qty'] > 0, $y['days'] ?? -1, $x['good']->item->name] <=> [$x['qty'] > 0, $x['days'] ?? -1, $y['good']->item->name]);

        return ['rows' => $rows, 'sold' => array_sum(array_column($rows, 'sold'))];
    }

    /** The first to come is the first to go: the day of the oldest piece that is left. @param iterable<object> $came latest day first */
    private static function days(int $qty, iterable $came, CarbonImmutable $today): ?int
    {
        $day = null;

        foreach ($came as $c) {
            if ($qty <= 0) {
                break;
            }

            $qty -= Num::parse((string) $c->qty, Num::QTY);
            $day = (string) $c->day;
        }

        return $day === null ? null : max(0, (int) CarbonImmutable::parse($day)->diffInDays($today));
    }
}
