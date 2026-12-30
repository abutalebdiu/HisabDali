<?php

namespace App\Modules\Stock\Support;

use App\Models\Business;
use App\Modules\Stock\Models\StockBalance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Figures for the stock pages: the value of what a store holds (the item's
 * value shared by quantity, BR-M13.07-01), shortages, and days in the field
 * (MSG-M08.03-04).
 */
final class StockView
{
    /**
     * @param  Collection<int, StockBalance>  $balances  with item (and store) loaded
     * @return list<array{balance: StockBalance, item: mixed, store: mixed, qty: int, text: string, value: int, shortage: bool, field_days: ?int, online: ?array}>
     *                                                                                                                                                             online: a row of OnlineStock::numbers (M09.05, batch 11), null when the module is not there
     */
    public static function rows(Business $business, Collection $balances): array
    {
        $costs = DB::table('item_costs')->whereIn('item_id', $balances->pluck('item_id')->unique()->all())->get()->keyBy('item_id');
        $online = class_exists(\App\Modules\OnlineStock\Support\OnlineStock::class) && \App\Modules\OnlineStock\Support\OnlineStock::ready()
            ? \App\Modules\OnlineStock\Support\OnlineStock::numbers($business, $balances->pluck('item_id')->unique()->values()->all())
            : [];
        $rows = [];

        foreach ($balances as $b) {
            if (! $b->item) {
                continue;
            }

            $qty = Num::parse((string) $b->qty_base, Num::QTY);
            $rows[] = [
                'balance' => $b,
                'item' => $b->item,
                'store' => $b->relationLoaded('store') ? $b->store : null,
                'qty' => $qty,
                'text' => StockQty::text($b->item, (string) $b->qty_base, $business),
                'value' => self::shareOf($costs[$b->item_id] ?? null, $qty),
                'shortage' => $qty < 0,
                'field_days' => ($b->relationLoaded('store') && $b->store?->kind === 'field' && $qty > 0 && $b->last_in_at)
                    ? (int) Carbon::parse($b->last_in_at)->setTimezone('Asia/Dhaka')->startOfDay()->diffInDays(now('Asia/Dhaka')->startOfDay())
                    : null,
                'online' => $online[$b->item_id.'|'.$b->stock_location_id] ?? null,
            ];
        }

        return $rows;
    }

    /** @return array<string, int> store id => value in paisa */
    public static function storeValues(Business $business, array $storeIds): array
    {
        if ($storeIds === []) {
            return [];
        }

        $balances = DB::table('stock_balances')->whereIn('stock_location_id', $storeIds)->where('qty_base', '!=', 0)->get();
        $costs = DB::table('item_costs')->whereIn('item_id', $balances->pluck('item_id')->unique()->all())->get()->keyBy('item_id');
        $out = array_fill_keys($storeIds, 0);

        foreach ($balances as $b) {
            $out[$b->stock_location_id] += self::shareOf($costs[$b->item_id] ?? null, Num::parse((string) $b->qty_base, Num::QTY));
        }

        return $out;
    }

    /** Value of $qty of an item: its value × qty ÷ on hand; at the last average when nothing is on hand. */
    public static function shareOf(?object $cost, int $qty): int
    {
        if (! $cost || $qty === 0) {
            return 0;
        }

        $onHand = Num::parse((string) $cost->qty_on_hand, Num::QTY);

        if ($onHand > 0) {
            return Num::mulDiv((int) $cost->value_paisa, $qty, $onHand);
        }

        return $cost->avg_unit_cost === null ? 0 : Num::amount($qty, Num::parse((string) $cost->avg_unit_cost, Num::RATE));
    }
}
