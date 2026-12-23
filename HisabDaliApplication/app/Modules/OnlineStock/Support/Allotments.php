<?php

namespace App\Modules\OnlineStock\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\OnlineStock\Models\OnlineAllotment;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\StockService;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M09.05 What the owner gives to online sale, per item and store. The only
 * place that writes online_allotments (besides OnlineStock::settle, which
 * may only make it smaller). Used by the online stock page and, later, by
 * the listing pages (M15.04, M15.09, M15.10). Added by hand (batch 11).
 *
 * Giving more is checked against the open stock under the same row locks
 * StockService takes (Plan/02: "বরাদ্দ বাড়াতে … server খোলা stock যাচাই করবে"),
 * so a sale at the same moment cannot be counted twice.
 */
final class Allotments
{
    /**
     * Save several items; all or none. Rows that change nothing are skipped.
     *
     * @param  array<string|int, array{item_id: string, store_id: string, mode: string, qty: int, safety: int}>  $rows  qty and safety in thousandths
     * @return int how many changed
     *
     * @throws OnlineStockException with ->rowKey = the key of the row
     */
    public static function save(Business $business, array $rows, ?string $userId): int
    {
        if ($rows === []) {
            return 0;
        }

        return DB::transaction(function () use ($business, $rows, $userId) {
            $items = Item::withoutGlobalScope('business')->with(['baseUnit', 'packUnit'])->where('business_id', $business->getKey())
                ->whereIn('id', array_column($rows, 'item_id'))->get()->keyBy(fn ($i) => (string) $i->id);
            $stores = StockLocation::withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->noSites()
                ->whereIn('id', array_column($rows, 'store_id'))->get()->keyBy(fn ($s) => (string) $s->id);

            foreach ($rows as $line => $row) {
                $item = $items->get($row['item_id']);

                if (! self::usable($item) || ! $stores->has($row['store_id'])) {
                    throw (new OnlineStockException(OnlineStockException::NOT_ONLINE, ['item' => (string) $item?->name]))->at($line);
                }
            }

            $onHand = StockService::lockBalances($business, array_map(fn ($r) => [$r['item_id'], $r['store_id']], array_values($rows)));
            $changed = 0;

            foreach ($rows as $line => $row) {
                $item = $items->get($row['item_id']);
                $reserved = OnlineStock::reserved($row['item_id'], $row['store_id']);
                $allotment = self::row($business, $row['item_id'], $row['store_id']);
                $open = max(0, $onHand[OnlineStock::key($row['item_id'], $row['store_id'])] - $reserved);
                $qty = $row['mode'] === OnlineMath::FIXED ? max(0, $row['qty']) : 0;
                $safety = $row['mode'] === OnlineMath::SHARED ? max(0, $row['safety']) : 0;

                if ($allotment->mode === $row['mode'] && $allotment->given() === $qty && $allotment->safety() === $safety) {
                    continue;
                }

                if ($qty > $open) {
                    throw (new OnlineStockException(OnlineStockException::TOO_MUCH, [
                        'item' => $item->name,
                        'store' => $stores->get($row['store_id'])->name,
                        'open' => StockQty::text($item, Num::format($open, 3), $business),
                    ]))->at($line);
                }

                $before = $allotment->only(['mode', 'qty_base', 'safety_qty']);
                $after = ['mode' => $row['mode'], 'qty_base' => Num::format($qty, 3), 'safety_qty' => Num::format($safety, 3)];
                $allotment->forceFill($after + ['note' => null, 'updated_by' => $userId])->save();
                $changed++;

                Audit::record('core.inventory.online.updated', $allotment,
                    summary: __('online_stock.audit.updated', [
                        'item' => $item->name,
                        'mode' => __('online_allotments.options.mode.'.$row['mode'], [], 'bn'),
                    ], 'bn'),
                    changes: Audit::compare($before, $after),
                    meta: ['store' => $stores->get($row['store_id'])->name],
                    business: $business);
            }

            return $changed;
        });
    }

    /** Goods of a cancelled or returned order go back to the set quantity, when the item still has one. Call it under the stock locks. */
    public static function giveBack(string $itemId, string $storeId, int $qty): void
    {
        if ($qty <= 0) {
            return;
        }

        $allotment = OnlineAllotment::withoutGlobalScope('business')->where('item_id', $itemId)->where('stock_location_id', $storeId)->lockForUpdate()->first();

        if ($allotment === null || $allotment->mode !== OnlineMath::FIXED) {
            return;
        }

        $to = OnlineMath::givenAfter(StockService::onHand($itemId, $storeId), OnlineStock::reserved($itemId, $storeId), $allotment->given() + $qty);
        $allotment->forceFill(['qty_base' => Num::format(max($to, 0), 3)])->save();
    }

    /** An order takes from the set quantity. Call it under the stock locks. Returns how much came out of it. */
    public static function take(string $itemId, string $storeId, int $qty): int
    {
        $allotment = OnlineAllotment::withoutGlobalScope('business')->where('item_id', $itemId)->where('stock_location_id', $storeId)->lockForUpdate()->first();

        if ($allotment === null || $allotment->mode !== OnlineMath::FIXED) {
            return 0;
        }

        $taken = min($qty, $allotment->given());
        $allotment->forceFill(['qty_base' => Num::format($allotment->given() - $taken, 3)])->save();

        return $taken;
    }

    /** Goods with a stock of their own, still in use. */
    public static function usable(?Item $item): bool
    {
        return $item !== null && ! $item->isArchived() && $item->track_stock && $item->item_type !== 'service';
    }

    private static function row(Business $business, string $itemId, string $storeId): OnlineAllotment
    {
        $row = OnlineAllotment::withoutGlobalScope('business')->where('item_id', $itemId)->where('stock_location_id', $storeId)->lockForUpdate()->first();

        if ($row === null) {
            $row = new OnlineAllotment;
            $row->forceFill(['business_id' => $business->getKey(), 'item_id' => $itemId, 'stock_location_id' => $storeId]);
        }

        return $row;
    }
}
