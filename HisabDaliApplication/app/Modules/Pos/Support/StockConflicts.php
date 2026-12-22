<?php

namespace App\Modules\Pos\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Models\PosStockConflict;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\StockService;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * M14.06 The stock conflict rule. Written by hand (batch 10).
 *
 * A bill made without internet is a fact: the goods are gone and the money
 * is in the drawer. So it always posts, whatever the store has on record,
 * and this class writes down what was short: per item and store what the
 * bill asked, what the store had and the difference. The owner and the
 * people who may see stock conflicts get one notice per bill, and somebody
 * settles each row: the stock was corrected, the missing purchase was
 * entered, or it is accepted as it is (with a note).
 *
 * "Had" is worked out after the movements are saved, inside the same
 * transaction and under the balance locks StockService took: on hand now +
 * what this bill took, less what is kept for online orders.
 */
final class StockConflicts
{
    /**
     * The later online allocation (M09.05) hooks in here, and only here:
     * how much of this item in this store is kept for online orders, in
     * thousandths of the base unit. Goods kept that way are not free for
     * the counter, so an offline bill that takes them makes a row of kind
     * "online". The part given to online that no order took yet has already shrunk by then (OnlineStock::settle).
     */
    public static function heldForOnline(Business $business, string $itemId, string $storeId): int
    {
        return \App\Modules\OnlineStock\Support\OnlineStock::reserved($itemId, $storeId);
    }

    /**
     * Write the shortfalls of a bill just posted without a stock check.
     * Call it inside the transaction that made the bill.
     *
     * @return Collection<int, PosStockConflict>
     */
    public static function fromBill(Business $business, Voucher $voucher, ?Outlet $outlet, ?CarbonInterface $deviceTime, ?string $userId): Collection
    {
        $asked = [];

        foreach ($voucher->movements as $move) {
            /** @var StockMovement $move */
            $key = $move->item_id.'|'.$move->stock_location_id;
            $asked[$key] = ($asked[$key] ?? 0) + abs(Num::parse((string) $move->qty_base, Num::QTY));
        }

        $rows = collect();

        foreach ($asked as $key => $need) {
            [$itemId, $storeId] = explode('|', $key);
            $held = max(0, self::heldForOnline($business, $itemId, $storeId));
            $found = self::shortfall($need, StockService::onHand($itemId, $storeId), $held);

            if ($found === null) {
                continue;
            }

            $row = new PosStockConflict;
            $row->forceFill([
                'business_id' => $business->getKey(),
                'voucher_id' => $voucher->getKey(),
                'pos_outlet_id' => $outlet?->getKey(),
                'item_id' => $itemId,
                'stock_location_id' => $storeId,
                'kind' => $found['kind'],
                'asked_qty' => Num::format($need, 3),
                'had_qty' => Num::format($found['had'], 3),
                'short_qty' => Num::format($found['short'], 3),
                'device_time' => $deviceTime,
                'status' => PosStockConflict::OPEN,
                'created_by' => $userId,
            ])->save();
            $rows->push($row);
        }

        return $rows;
    }

    /**
     * The rule in numbers (thousandths of the base unit): $need is what the
     * bill took, $after the store's balance once it was taken, $held what
     * is kept for online orders. Null when the store had enough.
     *
     * @return array{had: int, short: int, kind: string}|null
     */
    public static function shortfall(int $need, int $after, int $held = 0): ?array
    {
        if ($need <= 0) {
            return null;
        }

        $before = $after + $need;
        $had = min($need, max(0, $before - max(0, $held)));

        if ($had >= $need) {
            return null;
        }

        return [
            'had' => $had,
            'short' => $need - $had,
            'kind' => $before >= $need ? PosStockConflict::ONLINE : PosStockConflict::STOCK,
        ];
    }

    /** One notice per bill, after it is saved. Never stops the bill. */
    public static function tell(Business $business, Voucher $voucher, ?Outlet $outlet, Collection $rows): void
    {
        if ($rows->isEmpty()) {
            return;
        }

        try {
            /** @var PosStockConflict $first */
            $first = $rows->first();
            $item = Item::withoutGlobalScope('business')->with('baseUnit')->find($first->item_id);
            $values = [
                'number' => (string) $voucher->number,
                'outlet' => (string) ($outlet?->name ?? ''),
                'item' => (string) $item?->name,
                'short' => $item ? StockQty::text($item, (string) $first->short_qty, $business) : (string) $first->short_qty,
                'more' => Display::digits((string) max(0, $rows->count() - 1)),
            ];

            Notify::send($business, null, 'pos.stock_conflict', $values + [
                'title' => __('pos_stock_conflicts.notify.title', $values, 'bn'),
                'body' => __('pos_stock_conflicts.notify.'.($rows->count() > 1 ? 'body_more' : 'body'), $values, 'bn'),
                '_dedupe' => 'pos-stock-'.$voucher->getKey(),
                '_push_dedupe' => substr('pos-stock-'.$business->getKey().'-'.PosSettings::today(), 0, 80),
                '_subject_type' => 'voucher',
                '_subject_id' => (string) $voucher->getKey(),
            ], route('panel.pos_stock_conflicts.index', ['status' => 'open'], false));
        } catch (\Throwable $e) {
            Log::warning('POS stock conflict notice not sent', ['voucher' => (string) $voucher->getKey(), 'error' => $e->getMessage()]);
        }
    }

    /**
     * Settle one row. "Stock adjusted" and "purchase entered" are only
     * taken when the store's balance is no longer below zero (or below what
     * is kept for online orders), so a row cannot be closed while the books
     * still show less than nothing.
     *
     * @throws PosException
     */
    public static function settle(Business $business, PosStockConflict $conflict, string $resolution, ?string $note, ?string $userId): PosStockConflict
    {
        return DB::transaction(function () use ($business, $conflict, $resolution, $note, $userId) {
            $row = PosStockConflict::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($conflict->getKey())->lockForUpdate()->firstOrFail();

            if (! $row->isOpen()) {
                throw new PosException('already_settled', [], 'resolution', 'pos_stock_conflicts');
            }

            if ($resolution !== PosStockConflict::ACCEPTED) {
                $now = self::onHandNow($business, $row);

                if ($now < 0) {
                    throw new PosException('still_short', ['short' => $row->item ? StockQty::text($row->item, Num::format(abs($now), 3), $business) : Num::format(abs($now), 3)], 'resolution', 'pos_stock_conflicts');
                }
            }

            $row->forceFill([
                'status' => PosStockConflict::SETTLED,
                'resolution' => $resolution,
                'note' => $note,
                'settled_at' => now(),
                'settled_by' => $userId,
            ])->save();

            Audit::record('commerce.pos.stock_conflict.settled', $row,
                summary: __('pos_stock_conflicts.audit.settled', ['item' => (string) $row->item?->name, 'number' => (string) $row->voucher?->number, 'how' => __('pos_stock_conflicts.options.resolution.'.$resolution, [], 'bn')], 'bn'),
                meta: ['resolution' => $resolution, 'note' => $note, 'short_qty' => (string) $row->short_qty], business: $business);

            return $row;
        });
    }

    /** What is free in the row's store now (thousandths; below zero = still short). */
    public static function onHandNow(Business $business, PosStockConflict $row): int
    {
        return StockService::onHand((string) $row->item_id, (string) $row->stock_location_id)
            - self::heldForOnline($business, (string) $row->item_id, (string) $row->stock_location_id);
    }

    /** Rows still open (for the counter page and the menu). */
    public static function openCount(Business $business): int
    {
        return PosStockConflict::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', PosStockConflict::OPEN)->count();
    }
}
