<?php

namespace App\Modules\BakeDays\Support;

use App\Models\Business;
use App\Modules\Stock\Support\Num;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M67.02 What became of the made goods, read from the movements of the stock
 * and from nothing else: at the start, made, sold, came back, moved, wasted,
 * the rest, left. A paper that was taken back counts against the column it
 * was in, on the day it was taken back. Added by hand (batch 40).
 */
final class DayFigures
{
    /** Type of movement => column; what is not here is "other": counted again, used for another good, bought. */
    private const COLUMNS = ['process_in' => 'made', 'sale_out' => 'sale', 'sale_return_in' => 'sale_back', 'transfer_out' => 'out', 'transfer_in' => 'in', 'damage_out' => 'waste'];

    /** Columns that hold what went out: shown above zero. */
    private const OUTWARD = ['sale', 'out', 'waste'];

    public const EMPTY = ['start' => 0, 'made' => 0, 'sale' => 0, 'sale_back' => 0, 'out' => 0, 'in' => 0, 'waste' => 0, 'other' => 0, 'sold' => 0, 'end' => 0];

    /**
     * All in thousandths of the unit of the item: sold is sale less
     * sale_back, other has its own sign, and
     *   end = start + made - sold - out + in - waste + other.
     *
     * @param  list<string>  $itemIds
     * @param  string|null  $storeId  null: all stores together
     * @return array<string, array<string, int>> by item id, for each of $itemIds
     */
    public static function of(Business $b, array $itemIds, string $from, string $to, ?string $storeId = null): array
    {
        $out = array_fill_keys($itemIds, self::EMPTY);

        foreach (self::rows($b, $itemIds, $storeId)->where('m.occurred_on', '<', $from)->groupBy('m.item_id')->selectRaw('m.item_id, sum(m.qty_base) as qty')->get() as $r) {
            $out[(string) $r->item_id]['start'] = Num::parse((string) $r->qty, Num::QTY);
        }
        foreach (self::moves($b, $itemIds, $from, $to, $storeId)->groupBy('m.item_id')->selectRaw('m.item_id')->get() as $r) {
            self::add($out[(string) $r->item_id], (string) $r->type, (string) $r->qty);
        }

        return array_map(self::close(...), $out);
    }

    /** Day by day for one good, every day of the period in which something moved. @return array<string, array<string, int>> by day */
    public static function byDay(Business $b, string $itemId, string $from, string $to, ?string $storeId = null): array
    {
        $have = Num::parse((string) (self::rows($b, [$itemId], $storeId)->where('m.occurred_on', '<', $from)->sum('m.qty_base') ?: '0'), Num::QTY);
        $out = [];

        foreach (self::moves($b, [$itemId], $from, $to, $storeId)->groupBy('m.occurred_on')->orderBy('m.occurred_on')->selectRaw('m.occurred_on as day')->get() as $r) {
            $out[$day = substr((string) $r->day, 0, 10)] ??= self::EMPTY;
            self::add($out[$day], (string) $r->type, (string) $r->qty);
        }
        foreach ($out as $day => $f) {
            $out[$day] = self::close(['start' => $have] + $f);
            $have = $out[$day]['end'];
        }

        return $out;
    }

    // ------------------------------------------------------------------ steps

    /** @param list<string> $itemIds */
    private static function rows(Business $b, array $itemIds, ?string $storeId): Builder
    {
        return DB::table('stock_movements as m')->where('m.business_id', $b->getKey())->whereIn('m.item_id', $itemIds)->when($storeId !== null, fn ($q) => $q->where('m.stock_location_id', $storeId));
    }

    /** Sums by type in the days; what takes a paper back has the type of that paper. @param list<string> $itemIds */
    private static function moves(Business $b, array $itemIds, string $from, string $to, ?string $storeId): Builder
    {
        return self::rows($b, $itemIds, $storeId)->leftJoin('stock_movements as o', 'o.id', '=', 'm.reverses_movement_id')->whereBetween('m.occurred_on', [$from, $to])
            ->groupByRaw('coalesce(o.movement_type, m.movement_type)')->selectRaw('coalesce(o.movement_type, m.movement_type) as type, sum(m.qty_base) as qty');
    }

    /** @param array<string, int> $f */
    private static function add(array &$f, string $type, string $qty): void
    {
        $column = self::COLUMNS[$type] ?? 'other';
        $f[$column] += Num::parse($qty, Num::QTY) * (in_array($column, self::OUTWARD, true) ? -1 : 1);
    }

    /** @param array<string, int> $f @return array<string, int> */
    private static function close(array $f): array
    {
        $f['sold'] = $f['sale'] - $f['sale_back'];
        $f['end'] = $f['start'] + $f['made'] - $f['sold'] - $f['out'] + $f['in'] - $f['waste'] + $f['other'];

        return $f;
    }
}
