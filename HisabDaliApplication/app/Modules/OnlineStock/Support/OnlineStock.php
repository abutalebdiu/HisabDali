<?php

namespace App\Modules\OnlineStock\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Lots\Models\Lot;
use App\Modules\Notifications\Support\Notify;
use App\Modules\OnlineStock\Models\OnlineAllotment;
use App\Modules\OnlineStock\Models\StockOnWay;
use App\Modules\OnlineStock\Models\StockReservation;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockQty;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * M09.05 The figures of online stock, and the hooks StockService calls so
 * the shop never sells what is kept for an order. Added by hand (batch 11).
 *
 * Every figure on a page, in a listing (M15.04) or at checkout (M17) comes
 * from numbers(): on hand, reserved, still free online, open for the shop,
 * short, and on the way. Quantities are thousandths of the item's base unit.
 *
 * Hooks (App\Modules\Stock\Support\StockService, under its row locks):
 *  - protect(): reads what is reserved and given for the lines' items;
 *  - check(): an entry made now (web panel, POS) may take only what the
 *    business's rule allows (OnlineStockSettings::shopRule). What already
 *    happened is never refused: offline bills, counted less, spoiled;
 *  - settle(): after the rows are written. When the store holds less than
 *    was given and reserved, the given quantity shrinks and the owner is
 *    told; when even the reserved goods are not all there, the newest
 *    orders are marked short (Plan/02 "Stock rule"). When goods come back
 *    in, the marks go away.
 */
final class OnlineStock
{
    private static ?bool $ready = null;

    private static int $forOrder = 0;

    /** The tables exist (the module's migrations ran). */
    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('stock_on_way');
    }

    public static function key(string $itemId, string $storeId): string
    {
        return $itemId.'|'.$storeId;
    }

    // ------------------------------------------------------------------ figures

    /**
     * The figures of many items at once.
     *
     * @param  list<string>|null  $itemIds  null = every item
     * @return array<string, array{on_hand: int, reserved: int, online: int, open: int, short: int, mode: string, given: int, safety: int, on_way: int, expired: int}> "item|store" =>
     */
    public static function numbers(Business|string $business, ?array $itemIds = null, ?string $storeId = null): array
    {
        $businessId = $business instanceof Business ? (string) $business->getKey() : $business;
        $of = fn ($q) => $q->where('business_id', $businessId)
            ->when($itemIds !== null, fn ($w) => $w->whereIn('item_id', $itemIds))
            ->when($storeId !== null, fn ($w) => $w->where('stock_location_id', $storeId));
        $rows = [];

        foreach ($of(DB::table('stock_balances'))->get(['item_id', 'stock_location_id', 'qty_base']) as $b) {
            $rows[self::key($b->item_id, $b->stock_location_id)]['on_hand'] = Num::parse((string) $b->qty_base, Num::QTY);
        }

        foreach (self::expired($of) as $e) {
            $rows[self::key($e->item_id, $e->stock_location_id)]['expired'] = Num::parse((string) $e->qty, Num::QTY);
        }

        if (self::ready()) {
            foreach ($of(DB::table('online_allotments'))->get() as $a) {
                $rows[self::key($a->item_id, $a->stock_location_id)] = ($rows[self::key($a->item_id, $a->stock_location_id)] ?? []) + [
                    'mode' => (string) $a->mode,
                    'given' => $a->mode === OnlineMath::FIXED ? Num::parse((string) $a->qty_base, Num::QTY) : 0,
                    'safety' => Num::parse((string) $a->safety_qty, Num::QTY),
                ];
            }

            foreach ($of(DB::table('stock_reservations'))->whereIn('status', StockReservation::OPEN)
                ->groupBy('item_id', 'stock_location_id')->selectRaw('item_id, stock_location_id, SUM(qty_base) AS qty')->get() as $r) {
                $rows[self::key($r->item_id, $r->stock_location_id)]['reserved'] = Num::parse((string) $r->qty, Num::QTY);
            }

            foreach ($of(DB::table('stock_on_way'))->where('status', StockOnWay::ON_WAY)
                ->groupBy('item_id', 'stock_location_id')->selectRaw('item_id, stock_location_id, SUM(qty_base) AS qty')->get() as $w) {
                $rows[self::key($w->item_id, $w->stock_location_id)]['on_way'] = Num::parse((string) $w->qty, Num::QTY);
            }
        }

        return array_map(self::figures(...), $rows);
    }

    /**
     * What lies in lots that are out of date today (Dhaka), by item and store: it is in the shop, but not for an order,
     * which is packed today or later. A sale written for an earlier day does not ask here. Batch 51.
     *
     * @param  \Closure  $of  the filter of numbers()
     * @return \Illuminate\Support\Collection<int, object{item_id: string, stock_location_id: string, qty: string}>
     */
    private static function expired(\Closure $of): \Illuminate\Support\Collection
    {
        $lots = $of(DB::table('lot_allocations'))->whereIn('lot_id', DB::table('lots')->select('id')->whereColumn('lots.business_id', 'lot_allocations.business_id')
            ->where('expires_on', '<', now('Asia/Dhaka')->toDateString())->where('status', '!=', Lot::VOID))
            ->groupBy('lot_id', 'item_id', 'stock_location_id')->havingRaw('SUM(qty_base) > 0')->selectRaw('item_id, stock_location_id, SUM(qty_base) AS one');

        return DB::query()->fromSub($lots, 'x')->groupBy('item_id', 'stock_location_id')->selectRaw('item_id, stock_location_id, SUM(one) AS qty')->get();
    }

    /** The figures of one item in one store. */
    public static function of(Business|string $business, string $itemId, string $storeId): array
    {
        return self::numbers($business, [$itemId], $storeId)[self::key($itemId, $storeId)] ?? self::figures([]);
    }

    /** What an order may still take (thousandths). The listing and the cart ask this. */
    public static function free(Business|string $business, string $itemId, string $storeId): int
    {
        return self::of($business, $itemId, $storeId)['online'];
    }

    /** Kept for orders now (thousandths). */
    public static function reserved(string $itemId, string $storeId): int
    {
        if (! self::ready()) {
            return 0;
        }

        return Num::parse((string) (DB::table('stock_reservations')->where('item_id', $itemId)->where('stock_location_id', $storeId)
            ->whereIn('status', StockReservation::OPEN)->sum('qty_base') ?: '0'), Num::QTY);
    }

    /**
     * What the shop may sell of each item in a store, for the counter's
     * "in stock" figure: item id => "12.000". Items with nothing kept for
     * online are left out (their balance is the answer).
     *
     * @return array<string, string>
     */
    public static function openForShop(Business $business, string $storeId): array
    {
        if (! self::ready()) {
            return [];
        }

        $rule = OnlineStockSettings::shopRule($business);
        $out = [];

        foreach (self::numbers($business, null, $storeId) as $key => $n) {
            if ($n['reserved'] + $n['given'] === 0 || $rule === 'allow') {
                continue;
            }

            $out[explode('|', $key)[0]] = Num::format($rule === 'free' ? max(0, $n['on_hand'] - $n['reserved']) : $n['open'], 3);
        }

        return $out;
    }

    /** @return array{on_hand: int, reserved: int, online: int, open: int, short: int, mode: string, given: int, safety: int, on_way: int} */
    private static function figures(array $row): array
    {
        $mode = $row['mode'] ?? OnlineMath::OFF;
        $given = $row['given'] ?? 0;
        $safety = $row['safety'] ?? 0;

        return OnlineMath::split($row['on_hand'] ?? 0, $row['reserved'] ?? 0, $mode, $given, $safety, $row['expired'] ?? 0)
            + ['expired' => $row['expired'] ?? 0, 'mode' => $mode, 'given' => $given, 'safety' => $safety, 'on_way' => $row['on_way'] ?? 0];
    }

    // ------------------------------------------------------------------ hooks of StockService

    /**
     * Run a step that hands an order its own goods: check() lets it take
     * them, whatever else is kept (another order may then be marked short).
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function forOrder(callable $work): mixed
    {
        self::$forOrder++;

        try {
            return $work();
        } finally {
            self::$forOrder--;
        }
    }

    /**
     * What stands beside the shop's stock, read under the caller's locks.
     *
     * @param  list<string>  $keys  "item|store"
     * @return array<string, array{reserved: int, given: int}>
     */
    public static function protect(array $keys): array
    {
        $out = [];

        foreach (self::pairs(OnlineAllotment::withoutGlobalScope('business'), $keys)->where('mode', OnlineMath::FIXED)
            ->orderBy('item_id')->orderBy('stock_location_id')->lockForUpdate()->get() as $a) {
            $out[self::key($a->item_id, $a->stock_location_id)] = ['reserved' => 0, 'given' => $a->given()];
        }

        foreach (self::pairs(StockReservation::withoutGlobalScope('business'), $keys)->open()->toBase()
            ->groupBy('item_id', 'stock_location_id')->selectRaw('item_id, stock_location_id, SUM(qty_base) AS qty')->get() as $r) {
            $key = self::key($r->item_id, $r->stock_location_id);
            $out[$key] = ['reserved' => Num::parse((string) $r->qty, Num::QTY), 'given' => $out[$key]['given'] ?? 0];
        }

        return $out;
    }

    /**
     * May this line go out? $before is what the store holds before it.
     *
     * @param  array<string, mixed>  $line  a prepared StockService line
     * @param  array{reserved: int, given: int}|null  $kept
     *
     * @throws OnlineStockException
     */
    public static function check(Business $business, array $line, int $before, ?array $kept, string $channel): void
    {
        if ($kept === null || self::$forOrder > 0 || Transit::isOpen() || $channel !== Posting::ONLINE || in_array($line['type'], (array) OnlineStockSettings::get('always_through'), true)) {
            return;
        }

        $why = OnlineMath::blocks((int) $line['qty_base'], $before, $kept['reserved'], $kept['given'], OnlineStockSettings::shopRule($business));

        if ($why === null) {
            return;
        }

        /** @var Item $item */
        $item = $line['item'];
        $kind = fn (int $qty) => StockQty::text($item, Num::format(max(0, $qty), 3), $business);

        throw new OnlineStockException($why === 'given' ? OnlineStockException::GIVEN : OnlineStockException::RESERVED, [
            'item' => $item->name,
            'store' => $line['store']->name,
            'kept' => $kind($why === 'given' ? $kept['given'] : $kept['reserved']),
            'open' => $kind($before - $kept['reserved'] - ($why === 'given' ? $kept['given'] : 0)),
        ]);
    }

    /**
     * Bring the given and reserved quantities in line with what the stores
     * hold now.
     *
     * @param  array<string, int>  $balances  "item|store" => on hand after the move
     */
    public static function settle(Business $business, array $balances): void
    {
        $keys = array_keys($balances);

        if ($keys === []) {
            return;
        }

        $given = self::pairs(OnlineAllotment::withoutGlobalScope('business'), $keys)->where('mode', OnlineMath::FIXED)->where('qty_base', '>', 0)
            ->get()->keyBy(fn ($a) => self::key($a->item_id, $a->stock_location_id));
        $open = self::pairs(StockReservation::withoutGlobalScope('business'), $keys)->open()
            ->orderBy('created_at')->orderBy('id')->get()->groupBy(fn ($r) => self::key($r->item_id, $r->stock_location_id));

        foreach ($balances as $key => $onHand) {
            $rows = $open->get($key, collect());
            $reserved = (int) $rows->sum(fn (StockReservation $r) => $r->qty());

            if ($allotment = $given->get($key)) {
                self::shrink($business, $allotment, OnlineMath::givenAfter($onHand, $reserved, $allotment->given()));
            }

            if ($rows->isEmpty()) {
                continue;
            }

            $newlyShort = 0;

            foreach (OnlineMath::spreadShort($rows->mapWithKeys(fn ($r) => [(string) $r->id => $r->qty()])->all(), $onHand) as $id => $short) {
                $row = $rows->firstWhere('id', $id);
                $was = Num::parse((string) $row->short_qty, Num::QTY);

                if ($was !== $short) {
                    $row->forceFill(['short_qty' => Num::format($short, 3)])->save();
                    $newlyShort += max(0, $short - $was);
                }
            }

            if ($newlyShort > 0) {
                self::tell($business, 'online_stock.reserved_short', $key, $newlyShort, route('panel.stock_reservations.index', ['short' => 1], false));
            }
        }
    }

    private static function shrink(Business $business, OnlineAllotment $allotment, int $to): void
    {
        $from = $allotment->given();

        if ($to >= $from) {
            return;
        }

        $cut = StockQty::text($allotment->item, Num::format($from - $to, 3), $business);
        $allotment->forceFill([
            'qty_base' => Num::format($to, 3),
            'note' => Str::limit(__('online_stock.note.cut', ['qty' => $cut, 'date' => now('Asia/Dhaka')->format('d-m-Y')], 'bn'), 117),
        ])->save();

        Audit::record('core.inventory.online.cut', $allotment,
            summary: __('online_stock.audit.cut', ['item' => $allotment->item?->name, 'qty' => $cut], 'bn'),
            changes: ['qty_base' => [Num::format($from, 3), Num::format($to, 3)]],
            business: $business);

        self::tell($business, 'online_stock.cut', self::key((string) $allotment->item_id, (string) $allotment->stock_location_id), $from - $to,
            route('panel.online_allotments.index', ['store' => $allotment->stock_location_id], false));
    }

    /** One notice per item, store and day, after the entry is saved. Never stops the entry. */
    private static function tell(Business $business, string $type, string $key, int $qty, string $url): void
    {
        DB::afterCommit(function () use ($business, $type, $key, $qty, $url) {
            try {
                [$itemId, $storeId] = explode('|', $key);
                $item = Item::withoutGlobalScope('business')->with(['baseUnit', 'packUnit'])->find($itemId);
                $values = [
                    'item' => (string) $item?->name,
                    'store' => (string) StockLocation::withoutGlobalScope('business')->whereKey($storeId)->value('name'),
                    'qty' => $item ? StockQty::text($item, Num::format($qty, 3), $business) : Num::format($qty, 3),
                ];
                $name = Str::after($type, '.');
                $day = now('Asia/Dhaka')->format('Ymd');

                Notify::send($business, null, $type, $values + [
                    'title_key' => 'online_stock.notify.'.$name.'_title',
                    'body_key' => 'online_stock.notify.'.$name.'_body',
                    '_dedupe' => $name.'-'.substr(md5($key), 0, 16).'-'.$day.'-'.$qty,
                    '_push_dedupe' => $name.'-'.substr(md5((string) $business->getKey()), 0, 16).'-'.$day,
                ], $url);
            } catch (Throwable $e) {
                Log::warning('Online stock notice not sent', ['type' => $type, 'error' => $e->getMessage()]);
            }
        });
    }

    /** Limit a query to these item and store pairs. @param list<string> $keys */
    public static function pairs(Builder $query, array $keys): Builder
    {
        return $query->where(function (Builder $w) use ($keys) {
            foreach ($keys as $key) {
                [$itemId, $storeId] = explode('|', $key);
                $w->orWhere(fn (Builder $x) => $x->where('item_id', $itemId)->where('stock_location_id', $storeId));
            }

            if ($keys === []) {
                $w->whereRaw('1 = 0');
            }
        });
    }
}
