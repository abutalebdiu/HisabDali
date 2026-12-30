<?php

namespace App\Modules\OnlineStock\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\OnlineStock\Models\StockReservation;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\StockService;
use App\Support\Audit\Audit;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * M09.05 Goods kept for online orders: the only place that writes
 * stock_reservations. Called by the cart and the orders (M17, later
 * batches); how to call it is in app/Modules/OnlineStock/API.md. Added by
 * hand (batch 11).
 *
 *     held ──confirm──▶ confirmed ──handOver / OnTheWay::send──▶ fulfilled
 *       │                   │
 *       ├──time is up──▶ expired
 *       └──release──────────┴──▶ released
 *
 * Every step that looks at free stock first locks the item's rows in the
 * order StockService does (StockService::lockBalances), so two orders at
 * the same moment cannot both take the last piece, and never changes the
 * quantity on hand: goods leave the store only when they are handed over.
 */
final class Reservations
{
    /**
     * Keep goods for an order; all lines or none. The same $key again gives
     * the same rows back, whatever became of them.
     *
     * @param  list<array{item: Item|string, store: StockLocation|string, qty_base: int}>  $lines  qty_base in thousandths of the base unit
     * @param  array{type: string, id: string, label?: ?string}  $source  the order or cart
     * @param  string  $key  the caller's own key of this request, unique in the business (8 to 80 characters)
     * @param  int|null  $minutes  how long an unpaid order keeps it (settings: hold_minutes)
     * @return Collection<int, StockReservation>
     *
     * @throws OnlineStockException not_enough, not_online or key_used, with ->rowKey = the index of the line
     */
    public static function hold(Business $business, array $lines, array $source, string $key, ?int $minutes = null, ?string $userId = null): Collection
    {
        if ($lines === [] || strlen($key) < 8 || strlen($key) > 80 || trim((string) ($source['type'] ?? '')) === '' || trim((string) ($source['id'] ?? '')) === '') {
            throw new \InvalidArgumentException('A reservation needs lines, a source and a key of 8 to 80 characters.');
        }

        $wanted = self::resolve($business, array_values($lines));

        if ($found = self::replay($business, $key, $wanted)) {
            return $found;
        }

        $minutes = min(max(1, $minutes ?? (int) OnlineStockSettings::get('hold_minutes')), (int) OnlineStockSettings::get('hold_minutes_max'));

        try {
            return DB::transaction(function () use ($business, $wanted, $source, $key, $minutes, $userId) {
                $pairs = array_map(fn ($l) => [(string) $l['item']->id, (string) $l['store']->id], $wanted);
                StockService::lockBalances($business, $pairs);

                // The other request with this key may have saved while we waited for the locks.
                if ($found = self::replay($business, $key, $wanted)) {
                    return $found;
                }

                self::letGoTimedOut($business, $pairs);
                $made = collect();

                foreach ($wanted as $i => $line) {
                    $itemId = (string) $line['item']->id;
                    $storeId = (string) $line['store']->id;
                    $figures = OnlineStock::of($business, $itemId, $storeId);

                    if ($line['qty'] > $figures['online']) {
                        throw (new OnlineStockException(OnlineStockException::NOT_ENOUGH, [
                            'item' => $line['item']->name,
                            'available' => StockQty::text($line['item'], Num::format($figures['online'], 3), $business),
                        ]))->at($i);
                    }

                    $row = new StockReservation;
                    $row->forceFill([
                        'business_id' => $business->getKey(),
                        'item_id' => $itemId,
                        'stock_location_id' => $storeId,
                        'qty_base' => Num::format($line['qty'], 3),
                        'source_type' => (string) $source['type'],
                        'source_id' => (string) $source['id'],
                        'source_label' => isset($source['label']) ? Str::limit((string) $source['label'], 57) : null,
                        'client_key' => $key,
                        'line_no' => $i + 1,
                        'status' => StockReservation::HELD,
                        'from_given' => Allotments::take($itemId, $storeId, $line['qty']) > 0,
                        'expires_at' => now()->addMinutes($minutes),
                        'created_by' => $userId,
                    ])->save();
                    $made->push($row);
                }

                return $made;
            });
        } catch (UniqueConstraintViolationException $e) {
            return self::replay($business, $key, $wanted) ?? throw $e;
        }
    }

    /**
     * The order stands (paid, or cash on delivery accepted): its goods stay
     * kept, with no time limit unless $until is given (for example the
     * seller's time to answer, M17.07).
     *
     * @return Collection<int, StockReservation>
     *
     * @throws OnlineStockException closed: a line was already let go, so the order must reserve again
     */
    public static function confirm(Business $business, string $key, ?CarbonInterface $until = null): Collection
    {
        return DB::transaction(function () use ($business, $key, $until) {
            $rows = self::ofKey($business, $key)->lockForUpdate()->get();

            if ($rows->isEmpty() || $rows->contains(fn (StockReservation $r) => ! $r->isOpen())) {
                throw new OnlineStockException(OnlineStockException::CLOSED);
            }

            foreach ($rows as $row) {
                $row->forceFill([
                    'status' => StockReservation::CONFIRMED,
                    'confirmed_at' => $row->confirmed_at ?? now(),
                    'expires_at' => $until,
                ])->save();
            }

            return $rows;
        });
    }

    /** Let go everything still kept for an order (cancelled, refused). Returns how many lines. @param array{type: string, id: string} $source */
    public static function release(Business $business, array $source, string $reason, ?string $userId = null): int
    {
        $ids = StockReservation::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('source_type', (string) $source['type'])->where('source_id', (string) $source['id'])->open()->pluck('id')->all();

        return self::close($business, $ids, StockReservation::RELEASED, $reason, $userId)->count();
    }

    /** Let go one line by hand, with a reason (the panel page). */
    public static function releaseOne(Business $business, StockReservation $reservation, string $reason, ?string $userId): StockReservation
    {
        return DB::transaction(function () use ($business, $reservation, $reason, $userId) {
            $row = self::close($business, [(string) $reservation->getKey()], StockReservation::RELEASED, $reason, $userId)->first()
                ?? throw new OnlineStockException(OnlineStockException::CLOSED);

            Audit::record('core.inventory.online.released', $row,
                summary: __('online_stock.audit.released', [
                    'item' => $row->item?->name,
                    'qty' => $row->item ? StockQty::text($row->item, (string) $row->qty_base, $business) : (string) $row->qty_base,
                    'order' => (string) ($row->source_label ?? $row->source_id),
                ], 'bn'),
                meta: ['reason' => $reason], business: $business);

            return $row;
        });
    }

    /**
     * The real weight at packing (M17.08), or a changed order line. More
     * comes out of the online quantity first, then out of the open stock.
     *
     * @throws OnlineStockException not_enough or closed
     */
    public static function resize(Business $business, StockReservation $reservation, int $qty): StockReservation
    {
        if ($qty <= 0) {
            throw new \InvalidArgumentException('A reservation needs a quantity above zero; release it instead.');
        }

        return DB::transaction(function () use ($business, $reservation, $qty) {
            $itemId = (string) $reservation->item_id;
            $storeId = (string) $reservation->stock_location_id;
            $onHand = StockService::lockBalances($business, [[$itemId, $storeId]]);
            $row = self::lockOpen($business, [(string) $reservation->getKey()])->first() ?? throw new OnlineStockException(OnlineStockException::CLOSED);
            $more = $qty - $row->qty();
            $left = max(0, $onHand[OnlineStock::key($itemId, $storeId)] - OnlineStock::reserved($itemId, $storeId) - OnlineStock::of($business, $itemId, $storeId)['expired']); // batch 51: not what is out of date

            if ($more > $left) {
                throw new OnlineStockException(OnlineStockException::NOT_ENOUGH, [
                    'item' => (string) $row->item?->name,
                    'available' => $row->item ? StockQty::text($row->item, Num::format($row->qty() + $left, 3), $business) : Num::format($row->qty() + $left, 3),
                ]);
            }

            if ($more > 0 && $row->from_given) {
                Allotments::take($itemId, $storeId, $more);
            }

            $row->forceFill(['qty_base' => Num::format($qty, 3)])->save();

            if ($more < 0 && $row->from_given) {
                Allotments::giveBack($itemId, $storeId, -$more);
            }

            OnlineStock::settle($business, $onHand);

            return $row->refresh();
        });
    }

    /**
     * The buyer takes the goods at the shop (M19.03): the reservation is
     * done and $sell, called inside the same transaction, must take exactly
     * these goods out of their stores (the sale voucher).
     *
     * @template T
     *
     * @param  array{type: string, id: string}  $source
     * @param  callable(Collection<int, StockReservation>): T  $sell
     * @return T
     *
     * @throws OnlineStockException closed: nothing is kept for the order, or it is not confirmed
     */
    public static function handOver(Business $business, array $source, callable $sell, ?string $userId = null): mixed
    {
        return DB::transaction(function () use ($business, $source, $sell, $userId) {
            $rows = self::takeOut($business, $source, $userId);
            $before = self::onHandOf($rows);
            $result = OnlineStock::forOrder(fn () => $sell($rows));
            self::mustHaveLeft($rows->map(fn (StockReservation $r) => [(string) $r->item_id, (string) $r->stock_location_id, $r->qty()])->all(), $before);

            return $result;
        });
    }

    /**
     * Mark an order's confirmed lines as gone out, under the stock locks.
     * The caller moves the goods in the same transaction.
     *
     * @internal used by handOver() and OnTheWay::send()
     *
     * @param  array{type: string, id: string}  $source
     * @return Collection<int, StockReservation>
     */
    public static function takeOut(Business $business, array $source, ?string $userId, array $alsoLock = []): Collection
    {
        $all = StockReservation::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('source_type', (string) $source['type'])->where('source_id', (string) $source['id'])->open()->get();

        if ($all->isEmpty()) {
            throw new OnlineStockException(OnlineStockException::CLOSED);
        }

        $pairs = $all->map(fn ($r) => [(string) $r->item_id, (string) $r->stock_location_id])->all();

        foreach ($alsoLock as $storeId) {
            foreach ($all as $r) {
                $pairs[] = [(string) $r->item_id, (string) $storeId];
            }
        }

        StockService::lockBalances($business, $pairs);
        $rows = self::lockOpen($business, $all->pluck('id')->all());

        if ($rows->count() !== $all->count() || $rows->contains(fn ($r) => $r->status !== StockReservation::CONFIRMED)) {
            throw new OnlineStockException(OnlineStockException::CLOSED);
        }

        foreach ($rows as $row) {
            $row->forceFill([
                'status' => StockReservation::FULFILLED,
                'short_qty' => 0,
                'expires_at' => null,
                'closed_at' => now(),
                'closed_by' => $userId,
            ])->save();
        }

        return $rows;
    }

    /** The job (every five minutes): unpaid orders whose time is up give their goods back. Returns how many lines. */
    public static function expireDue(?CarbonInterface $now = null): int
    {
        if (! OnlineStock::ready()) {
            return 0;
        }

        $done = 0;
        $due = StockReservation::withoutGlobalScope('business')->open()->whereNotNull('expires_at')->where('expires_at', '<=', $now ?? now())
            ->orderBy('expires_at')->limit((int) OnlineStockSettings::get('expire_batch'))->get(['id', 'business_id']);

        foreach ($due->groupBy('business_id') as $businessId => $rows) {
            if ($business = Business::query()->find($businessId)) {
                $done += self::close($business, $rows->pluck('id')->all(), StockReservation::EXPIRED, null, null, $now)->count();
            }
        }

        return $done;
    }

    // ------------------------------------------------------------------ steps

    /** Timed-out lines of these items go first, so a new order need not wait for the job. */
    private static function letGoTimedOut(Business $business, array $pairs): void
    {
        $ids = OnlineStock::pairs(StockReservation::withoutGlobalScope('business'), array_map(fn ($p) => OnlineStock::key(...$p), $pairs))
            ->open()->whereNotNull('expires_at')->where('expires_at', '<=', now())->pluck('id')->all();

        self::close($business, $ids, StockReservation::EXPIRED, null, null);
    }

    /**
     * Close open lines and give the goods back.
     *
     * @param  list<string>  $ids
     * @return Collection<int, StockReservation> the lines this call closed
     */
    private static function close(Business $business, array $ids, string $status, ?string $reason, ?string $userId, ?CarbonInterface $now = null): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return DB::transaction(function () use ($business, $ids, $status, $reason, $userId, $now) {
            $pairs = StockReservation::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $ids)
                ->get(['item_id', 'stock_location_id'])->map(fn ($r) => [(string) $r->item_id, (string) $r->stock_location_id])->all();

            if ($pairs === []) {
                return collect();
            }

            $onHand = StockService::lockBalances($business, $pairs);
            $rows = self::lockOpen($business, $ids);

            // Confirmed in the meantime: its time limit is gone.
            if ($status === StockReservation::EXPIRED) {
                $rows = $rows->filter(fn (StockReservation $r) => $r->expires_at !== null && $r->expires_at <= ($now ?? now()))->values();
            }

            foreach ($rows as $row) {
                $row->forceFill([
                    'status' => $status,
                    'short_qty' => 0,
                    'closed_at' => now(),
                    'close_reason' => $reason === null ? null : Str::limit($reason, 247),
                    'closed_by' => $userId,
                ])->save();

                if ($row->from_given) {
                    Allotments::giveBack((string) $row->item_id, (string) $row->stock_location_id, $row->qty());
                }
            }

            // Another order that was short may be covered now.
            OnlineStock::settle($business, $onHand);

            return $rows;
        });
    }

    /** @return Collection<int, StockReservation> */
    private static function lockOpen(Business $business, array $ids): Collection
    {
        return StockReservation::withoutGlobalScope('business')->with(['item.baseUnit', 'item.packUnit', 'store'])->where('business_id', $business->getKey())
            ->whereIn('id', $ids)->open()->orderBy('id')->lockForUpdate()->get();
    }

    private static function ofKey(Business $business, string $key): \Illuminate\Database\Eloquent\Builder
    {
        return StockReservation::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_key', $key)->orderBy('line_no');
    }

    /** The rows an earlier request with this key made, or null. */
    private static function replay(Business $business, string $key, array $wanted): ?Collection
    {
        $rows = self::ofKey($business, $key)->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $same = $rows->count() === count($wanted) && $rows->every(function (StockReservation $row) use ($wanted) {
            $line = $wanted[$row->line_no - 1] ?? null;

            return $line !== null && (string) $line['item']->id === (string) $row->item_id && (string) $line['store']->id === (string) $row->stock_location_id;
        });

        if (! $same) {
            throw new OnlineStockException(OnlineStockException::KEY_USED);
        }

        return $rows;
    }

    /** @return list<array{item: Item, store: StockLocation, qty: int}> */
    private static function resolve(Business $business, array $lines): array
    {
        $out = [];

        foreach ($lines as $i => $line) {
            $item = $line['item'] instanceof Item ? $line['item'] : Item::withoutGlobalScope('business')->with(['baseUnit', 'packUnit'])->find($line['item']);
            $store = $line['store'] instanceof StockLocation ? $line['store'] : StockLocation::withoutGlobalScope('business')->find($line['store']);

            if (! Allotments::usable($item) || $store === null || $item->business_id !== $business->getKey() || $store->business_id !== $business->getKey()
                || $store->isArchived() || $store->isTransit()) {
                throw (new OnlineStockException(OnlineStockException::NOT_ONLINE, ['item' => (string) $item?->name]))->at($i);
            }

            if ((int) $line['qty_base'] <= 0) {
                throw new \InvalidArgumentException('A reserved quantity is above zero.');
            }

            $out[] = ['item' => $item, 'store' => $store, 'qty' => (int) $line['qty_base']];
        }

        return $out;
    }

    /** @return array<string, int> */
    private static function onHandOf(Collection $rows): array
    {
        return $rows->mapWithKeys(fn ($r) => [OnlineStock::key((string) $r->item_id, (string) $r->stock_location_id) => StockService::onHand((string) $r->item_id, (string) $r->stock_location_id)])->all();
    }

    /**
     * The sale took exactly the goods it was given; anything else is a bug
     * of the caller and rolls the whole step back.
     *
     * @internal also used by OnTheWay::deliver()
     *
     * @param  list<array{0: string, 1: string, 2: int}>  $goods  item, store, quantity
     * @param  array<string, int>  $before
     */
    public static function mustHaveLeft(array $goods, array $before): void
    {
        $need = [];

        foreach ($goods as [$itemId, $storeId, $qty]) {
            $key = OnlineStock::key($itemId, $storeId);
            $need[$key] = ($need[$key] ?? 0) + $qty;
        }

        foreach ($need as $key => $qty) {
            $left = StockService::onHand(...explode('|', $key));

            if ($before[$key] - $left !== $qty) {
                throw new LogicException("The sale must take exactly the reserved goods out of the store ({$key}: ".Num::format($before[$key] - $left, 3).' of '.Num::format($qty, 3).').');
            }
        }
    }
}
