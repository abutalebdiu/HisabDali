<?php

namespace App\Modules\Stock\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Stock\Models\StockEntry;
use Illuminate\Support\Facades\DB;

/**
 * BN-11 hand-over: until M09.02 the opening stock of a product was kept on
 * its row (items.opening_qty, opening_rate, opening_date). This turns each
 * such row that has no stock movement yet into an opening paper in the main
 * store "বাড়ি" (OS-…), with its movement and ledger entry
 * (Dr stock / Cr 3030), so stock on hand and value come from
 * stock_movements / item_costs from then on. The item columns are kept
 * (read-only history) until the lead drops them.
 *
 * Safe to run again: an item that already has an item_costs row is skipped.
 * Called by the Items form after a new product is saved (forItem) and by
 * StockDemoSeeder (forBusiness); the lead may add a one-off command.
 */
final class StockBackfill
{
    /** @return list<StockEntry> */
    public static function forBusiness(Business $business, ?string $userId = null): array
    {
        $items = Item::withoutGlobalScope('business')->where('business_id', $business->id)
            ->where('track_stock', true)->where('item_type', '!=', 'service')->where('opening_qty', '>', 0)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('item_costs')->whereColumn('item_costs.item_id', 'items.id'))
            ->orderBy('opening_date')->orderBy('name')->get();

        $entries = [];

        foreach ($items->groupBy(fn (Item $i) => self::date($i))->all() as $date => $group) {
            foreach ($group->chunk((int) StockSettings::get('max_opening_lines')) as $chunk) {
                $entries[] = self::post($business, $chunk->values()->all(), (string) $date, $userId);
            }
        }

        return $entries;
    }

    /** The opening stock of one new product, as its own paper. */
    public static function forItem(Item $item, ?string $userId = null): ?StockEntry
    {
        if (! $item->track_stock || $item->item_type === 'service' || (float) $item->opening_qty <= 0
            || DB::table('item_costs')->where('item_id', $item->id)->exists()) {
            return null;
        }

        return self::post(Business::findOrFail($item->business_id), [$item], self::date($item), $userId);
    }

    /** @param list<Item> $items */
    private static function post(Business $business, array $items, string $date, ?string $userId): StockEntry
    {
        $store = Stores::ensureDefault($business);
        $lines = [];

        foreach ($items as $item) {
            $lines[] = [
                'item_id' => $item->id,
                'store_id' => $store->id,
                'qty' => (string) $item->opening_qty,
                'unit_id' => (string) $item->base_unit_id,
                'rate' => (string) ($item->opening_rate ?? $item->buy_price ?? '0'),
            ];
        }

        return OpeningStock::create($business, $lines, $date, __('stock.opening.from_item'), Posting::SYSTEM, $userId);
    }

    private static function date(Item $item): string
    {
        $today = now('Asia/Dhaka')->toDateString();
        $date = $item->opening_date?->toDateString() ?? $item->created_at?->copy()->setTimezone('Asia/Dhaka')->toDateString() ?? $today;

        return min($date, $today);
    }
}
