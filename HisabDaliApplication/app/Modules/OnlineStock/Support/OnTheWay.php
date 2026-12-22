<?php

namespace App\Modules\OnlineStock\Support;

use App\Models\Business;
use App\Modules\OnlineStock\Models\StockOnWay;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M09.05 Goods out for delivery (Plan/02: "Handover (stock পথে) → Delivery
 * প্রমাণ → stock out"). Called by the orders and deliveries (M17, M19, later
 * batches); see app/Modules/OnlineStock/API.md. Added by hand (batch 11).
 *
 *  - send(): the order's reserved goods move from their store to the
 *    transit store with an ordinary transfer, at their cost and with their
 *    lots; no sale yet, so no income and no cost of goods sold;
 *  - deliver(): the buyer has them. $sell posts the sale out of the transit
 *    store in the same transaction; what the buyer did not take goes back;
 *  - bringBack(): the delivery failed. The transfer is undone exactly
 *    (same lots, same cost); spoiled goods then leave through a damage
 *    paper with its expense entry (M09.02).
 */
final class OnTheWay
{
    /**
     * @param  array{type: string, id: string}  $source  the order
     * @return Collection<int, StockOnWay>
     *
     * @throws OnlineStockException closed: not confirmed, or nothing is kept for it
     */
    public static function send(Business $business, array $source, ?string $userId = null, ?string $date = null): Collection
    {
        $transit = Transit::store($business);

        return DB::transaction(fn () => Transit::run(function () use ($business, $source, $userId, $date, $transit) {
            $date ??= self::today();
            $sent = collect();

            foreach (Reservations::takeOut($business, $source, $userId, [(string) $transit->id]) as $r) {
                $way = new StockOnWay;
                $way->forceFill([
                    'business_id' => $business->getKey(),
                    'stock_reservation_id' => $r->id,
                    'item_id' => $r->item_id,
                    'stock_location_id' => $r->stock_location_id,
                    'qty_base' => $r->qty_base,
                    'source_type' => $r->source_type,
                    'source_id' => $r->source_id,
                    'source_label' => $r->source_label,
                    'sent_on' => $date,
                    'sent_at' => now(),
                    'sent_by' => $userId,
                ])->save();

                StockService::transfer($business, $r->item, $r->store, $transit, $r->qty(), $way, $date,
                    reason: __('online_stock.movement.sent', ['order' => self::label($way)], 'bn'));
                $sent->push($way);
            }

            return $sent;
        }));
    }

    /**
     * The buyer received the goods.
     *
     * @template T
     *
     * @param  array{type: string, id: string}  $source  the order
     * @param  callable(Collection<int, StockOnWay>, StockLocation): T  $sell  posts the sale; its lines take delivered_qty of each row out of the given (transit) store
     * @param  array<string, int>  $took  row id => what the buyer took, thousandths, 0 = none of it; left out = everything
     * @param  array<string, int>  $damaged  row id => what of the rest is spoiled, thousandths (batch 14)
     * @return T
     *
     * @throws OnlineStockException not_on_way
     */
    public static function deliver(Business $business, array $source, callable $sell, array $took = [], ?string $userId = null, array $damaged = []): mixed
    {
        $transit = Transit::store($business);

        return DB::transaction(fn () => Transit::run(function () use ($business, $source, $sell, $took, $userId, $transit, $damaged) {
            $ways = self::lock($business, $source, $transit);

            foreach ($ways as $way) {
                $way->forceFill(['delivered_qty' => Num::format(min($way->qty(), max(0, $took[(string) $way->id] ?? $way->qty())), 3)]);
            }

            if ($ways->every(fn (StockOnWay $w) => Num::parse((string) $w->delivered_qty, Num::QTY) === 0)) {
                throw new \InvalidArgumentException('Nothing taken: call bringBack() for this order.');
            }

            $before = $ways->mapWithKeys(fn ($w) => [OnlineStock::key((string) $w->item_id, (string) $transit->id) => StockService::onHand((string) $w->item_id, (string) $transit->id)])->all();
            $result = $sell($ways, $transit);
            Reservations::mustHaveLeft($ways->filter(fn ($w) => Num::parse((string) $w->delivered_qty, Num::QTY) > 0)->values()->map(fn ($w) => [(string) $w->item_id, (string) $transit->id, Num::parse((string) $w->delivered_qty, Num::QTY)])->all(), $before);

            foreach ($ways as $way) {
                $rest = $way->qty() - Num::parse((string) $way->delivered_qty, Num::QTY);
                $bad = min($rest, max(0, $damaged[(string) $way->id] ?? 0));
                $entry = null;

                if ($rest > 0) {
                    $why = __('online_stock.movement.back', ['order' => self::label($way)], 'bn');
                    StockService::transfer($business, $way->item, $transit, $way->store, $rest, $way, self::today(), reason: $why);
                    $entry = $bad > 0 ? self::damage($business, $way, $bad, $why, $userId) : null;
                    self::giveBack($way, $rest - $bad);
                }

                $way->forceFill([
                    'status' => $rest === $way->qty() ? StockOnWay::RETURNED : StockOnWay::DELIVERED,
                    'returned_qty' => Num::format($rest - $bad, 3),
                    'damaged_qty' => Num::format($bad, 3),
                    'damage_entry_id' => $entry?->id,
                    'closed_at' => now(),
                    'closed_by' => $userId,
                ])->save();
            }

            return $result;
        }));
    }

    /**
     * The delivery failed: everything comes back to the store it left.
     *
     * @param  array{type: string, id: string}  $source  the order
     * @param  array<string, int>  $damaged  row id => spoiled quantity, thousandths
     * @return Collection<int, StockOnWay>
     *
     * @throws OnlineStockException not_on_way
     */
    public static function bringBack(Business $business, array $source, string $reason, array $damaged = [], ?string $userId = null): Collection
    {
        $transit = Transit::store($business);

        return DB::transaction(fn () => Transit::run(function () use ($business, $source, $reason, $damaged, $userId, $transit) {
            $ways = self::lock($business, $source, $transit);

            foreach ($ways as $way) {
                $bad = min($way->qty(), max(0, $damaged[(string) $way->id] ?? 0));
                $why = mb_substr(__('online_stock.movement.failed', ['order' => self::label($way), 'reason' => $reason], 'bn'), 0, 200);

                StockService::reverse($business, $way, self::today(), $why, userId: $userId);

                $entry = $bad > 0 ? self::damage($business, $way, $bad, $why, $userId) : null;

                self::giveBack($way, $way->qty() - $bad);
                $way->forceFill([
                    'status' => StockOnWay::RETURNED,
                    'returned_qty' => Num::format($way->qty() - $bad, 3),
                    'damaged_qty' => Num::format($bad, 3),
                    'damage_entry_id' => $entry?->id,
                    'closed_at' => now(),
                    'closed_by' => $userId,
                    'close_reason' => mb_substr($reason, 0, 250),
                ])->save();
            }

            return $ways;
        }));
    }

    /** @return Collection<int, StockOnWay> the order's rows still on the way, with their stock locked */
    private static function lock(Business $business, array $source, StockLocation $transit): Collection
    {
        $query = fn () => StockOnWay::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('source_type', (string) $source['type'])->where('source_id', (string) $source['id'])->where('status', StockOnWay::ON_WAY);
        $pairs = [];

        foreach ($query()->get() as $way) {
            $pairs[] = [(string) $way->item_id, (string) $way->stock_location_id];
            $pairs[] = [(string) $way->item_id, (string) $transit->id];
        }

        if ($pairs !== []) {
            StockService::lockBalances($business, $pairs);
        }

        $ways = $query()->with(['item.baseUnit', 'item.packUnit', 'store', 'reservation'])->orderBy('id')->lockForUpdate()->get();

        if ($ways->isEmpty()) {
            throw new OnlineStockException(OnlineStockException::NOT_ON_WAY);
        }

        return $ways;
    }

    /** Goods back in their store that nobody can buy any more. */
    private static function damage(Business $business, StockOnWay $way, int $qty, string $why, ?string $userId): StockEntry
    {
        return Adjustments::create($business, 'damage', [
            'item_id' => (string) $way->item_id,
            'store_id' => (string) $way->stock_location_id,
            'qty' => Num::format($qty, 3),
            'unit_id' => (string) $way->item->base_unit_id,
            'reason' => mb_substr($why, 0, 200),
            'date' => self::today(),
        ], userId: $userId);
    }

    /** Back to where it came from: the set online quantity, when the order took it from there. */
    private static function giveBack(StockOnWay $way, int $qty): void
    {
        if ($way->reservation?->from_given) {
            Allotments::giveBack((string) $way->item_id, (string) $way->stock_location_id, $qty);
        }
    }

    private static function label(StockOnWay $way): string
    {
        return (string) ($way->source_label ?? $way->source_id);
    }

    private static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
