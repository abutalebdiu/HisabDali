<?php

namespace App\Modules\Stock\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Stock\Models\CostAdjustment;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Models\StockMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M09.02 + M13.07 The one way stock changes. Every module that moves stock
 * (opening, adjustment, harvest; sale and purchase later) calls move() or
 * reverse(); nothing else writes stock_movements, stock_balances or
 * item_costs.
 *
 *     $rows = StockService::move($business, [
 *         ['item' => $item, 'store' => $store, 'type' => 'adjust_in', 'qty_base' => 12500, 'total_paisa' => 375000,
 *          'qty' => '12.500', 'unit_id' => $unitId, 'factor' => 1000000],
 *     ], source: $entry, date: '2026-12-10', reason: 'গণনায় বেশি পাওয়া গেছে');
 *
 * qty_base is the size in thousandths of the base unit, always positive;
 * the type says the direction (in-types add, out-types take). An in-line
 * gives its cost as total_paisa or unit_cost (ten-thousandths); with
 * neither, the item's average is used, and with no average it is refused
 * with COST_REQUIRED (MSG-M09.02-04). An out-line is always costed by the
 * service at the moving average (BR-M13.07-01, -02).
 *
 * One transaction (a savepoint inside the caller's): the item_costs and
 * stock_balances rows are locked FOR UPDATE in a fixed order, so two moves
 * at once never lose a count (NFR concurrency). Online, an out-line that
 * would take a store below zero is refused with INSUFFICIENT_STOCK unless
 * the business allows negative stock (FR-M09.02-03); from sync and system
 * it is kept and marked as a shortage (BR-M09.02-06), and the shortage is
 * re-valued when stock comes in (BR-M13.07-09, posted here).
 *
 * Goods that come back (a reversal, a sale return) come at the cost they went
 * with; what happened to that cost since is put right by CameBack (batch 46),
 * so a sale return posts no shortage difference of its own here.
 *
 * The ledger entry of the paper itself (opening, damage, harvest ...) is
 * posted by the caller with the totals this returns.
 *
 * Lots (M09.03, batch 7, added by hand): when the Lots module is there, a
 * line may also carry 'lot_id', 'new_lot', 'no_lot', 'confirm_expired' and
 * 'no_repick' (see App\Modules\Lots\Support\LotTracker). Each movement
 * row then gets its lot_id (one lot) and lot_allocations (every lot part);
 * items that keep no lots move exactly as before. After the rows are
 * written the low-stock state of the moved items is worked out (M09.04).
 *
 * Online stock (M09.05, batch 11, added by hand): when the OnlineStock
 * module is there, an out-line entered now may take only what is not kept
 * for online orders (OnlineStock::check), afterwards the kept quantities are
 * brought in line with the balances (OnlineStock::settle), and the store of
 * goods on the way takes no movement outside Transit::run().
 */
final class StockService
{
    public const IN_TYPES = ['opening', 'harvest_in', 'transfer_in', 'adjust_in', 'purchase_in', 'sale_return_in', 'seed_keep_in', 'process_in'];

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  Model|array{type: string, id: string}  $source
     * @return list<StockMovement>
     */
    public static function move(
        Business $business,
        array $lines,
        Model|array $source,
        string $date,
        ?string $reason = null,
        ?string $operationId = null,
        string $channel = Posting::ONLINE,
        ?string $userId = null,
        ?string $deviceTime = null,
    ): array {
        [$sourceType, $sourceId] = Posting::sourceOf($source);
        $userId ??= Auth::id();

        return DB::transaction(function () use ($business, $lines, $sourceType, $sourceId, $date, $reason, $operationId, $channel, $userId, $deviceTime) {
            $prepared = [];

            foreach ($lines as $line) {
                $prepared[] = self::prepare($business, $line);
            }

            $state = self::lock($business, $prepared);
            $state['kept'] = self::kept($state);
            $rows = [];
            $allowNegative = $channel !== Posting::ONLINE || StockSettings::allowsNegative($business);

            foreach ($prepared as $line) {
                $rows[] = self::apply($business, $line, $state, $allowNegative, $sourceType, $sourceId, $date, $reason, $operationId, $channel, $userId, $deviceTime);
            }

            CameBack::settle($business, $rows, $state['costs'], $date, $state['short'] ?? []); // batch 46
            self::save($state);
            self::afterSave($business, $state);

            return $rows;
        });
    }

    /**
     * Move stock from one store to another: two rows with one transfer group,
     * both at the item's average; the item's value does not change and no
     * ledger entry is made (BR-M09.02-03).
     *
     * @return list<StockMovement>
     */
    public static function transfer(
        Business $business,
        Item $item,
        StockLocation $from,
        StockLocation $to,
        int $qtyBase,
        Model|array $source,
        string $date,
        ?string $qty = null,
        ?string $unitId = null,
        ?int $factor = null,
        ?string $reason = null,
        string $channel = Posting::ONLINE,
        ?string $lotId = null,
    ): array {
        if ($from->getKey() === $to->getKey()) {
            throw new StockException(StockException::SAME_STORE);
        }

        $group = (string) Str::uuid();
        $common = ['item' => $item, 'qty_base' => $qtyBase, 'qty' => $qty, 'unit_id' => $unitId, 'factor' => $factor, 'transfer_group_id' => $group];

        // Lots (batch 7): the transfer_out takes the named lot (or the pick order); the transfer_in takes the same lots.
        return self::move($business, [
            $common + ['store' => $from, 'type' => 'transfer_out'] + ($lotId !== null ? ['lot_id' => $lotId] : []),
            $common + ['store' => $to, 'type' => 'transfer_in'],
        ], $source, $date, $reason, channel: $channel);
    }

    /**
     * Reverse every movement of a source (FR-M09.02-04, BR-M13.07-10): one
     * opposite row each, at the original unit cost, type "reversal". The
     * source's rows themselves are never changed. Returns the new rows.
     *
     * @param  Model|array{type: string, id: string}  $source
     * @param  Model|array{type: string, id: string}|null  $reversalSource  what the reversal rows point to (default: the same source)
     * @return list<StockMovement>
     */
    public static function reverse(
        Business $business,
        Model|array $source,
        string $date,
        string $reason,
        Model|array|null $reversalSource = null,
        string $channel = Posting::ONLINE,
        ?string $userId = null,
    ): array {
        [$sourceType, $sourceId] = Posting::sourceOf($source);
        [$revType, $revId] = Posting::sourceOf($reversalSource ?? $source);
        $userId ??= Auth::id();

        return DB::transaction(function () use ($business, $sourceType, $sourceId, $revType, $revId, $date, $reason, $channel, $userId) {
            $originals = StockMovement::withoutGlobalScope('business')
                ->where('business_id', $business->getKey())
                ->where('source_type', $sourceType)->where('source_id', $sourceId)
                ->where('movement_type', '!=', 'reversal')
                ->orderBy('created_at')->orderBy('id')->get();

            $done = StockMovement::withoutGlobalScope('business')
                ->whereIn('reverses_movement_id', $originals->pluck('id'))->pluck('reverses_movement_id')->all();

            $lines = [];

            foreach ($originals as $m) {
                if (in_array($m->id, $done, true)) {
                    continue;
                }

                $lines[] = self::prepare($business, [
                    'item' => $m->item_id,
                    'store' => $m->stock_location_id,
                    'type' => 'reversal',
                    'qty_base' => abs(Num::parse((string) $m->qty_base, Num::QTY)),
                    'qty' => $m->qty,
                    'unit_id' => $m->unit_id,
                    'factor' => Num::parse((string) $m->factor, Num::FACTOR),
                    'reverses' => $m,
                    'transfer_group_id' => $m->transfer_group_id,
                ]);
            }

            if ($lines === []) {
                return [];
            }

            $state = self::lock($business, $lines);
            $state['kept'] = self::kept($state);
            $allowNegative = $channel !== Posting::ONLINE || StockSettings::allowsNegative($business);
            $rows = [];

            foreach ($lines as $line) {
                $rows[] = self::apply($business, $line, $state, $allowNegative, $revType, $revId, $date, $reason, $line['reverses']->operation_id, $channel, $userId, null);
            }

            CameBack::settle($business, $rows, $state['costs'], $date, $state['short'] ?? []); // batch 46
            self::save($state);
            self::afterSave($business, $state);

            if ($lots = self::lots()) {
                $lots::afterReverse($business, $sourceType, $sourceId);
            }

            return $rows;
        });
    }

    /** Is a movement type one that adds stock? */
    public static function isIn(string $type): bool
    {
        return in_array($type, self::IN_TYPES, true);
    }

    /** On hand of an item in one store, or in all stores (thousandths of the base unit). */
    public static function onHand(string $itemId, ?string $storeId = null): int
    {
        $q = DB::table('stock_balances')->where('item_id', $itemId);

        if ($storeId !== null) {
            $q->where('stock_location_id', $storeId);
        }

        return Num::parse((string) ($q->sum('qty_base') ?? '0'), Num::QTY);
    }

    /**
     * Lock the stock rows of these item and store pairs in the order move()
     * does, and say what each holds. For code that must decide on the
     * quantity before anything moves (online allotments and reservations,
     * M09.05). Call it inside a transaction, before locking rows of its own.
     *
     * @param  list<array{0: string, 1: string}>  $pairs  item id, store id
     * @return array<string, int> "item|store" => on hand, thousandths of the base unit
     */
    public static function lockBalances(Business $business, array $pairs): array
    {
        $state = self::lock($business, array_map(fn ($p) => ['item' => (object) ['id' => $p[0]], 'store' => (object) ['id' => $p[1]]], $pairs));

        return array_map(fn ($b) => $b['qty'], $state['balances']);
    }

    /**
     * Change what goods in the stock are worth without moving any of them:
     * item id => paisa more (or less). The quantity stays, the average follows,
     * and each change is kept as a cost_adjustments row, so the stock report
     * still comes to the ledger. The ledger entry is the caller's, in the same
     * transaction. An item never goes below nothing: that is refused with an
     * exception, for it would be a wrong sum of the caller. Batch 44 (M72.04).
     *
     * @param  array<string, int>  $changes
     * @param  array<string, mixed>  $inputs
     */
    public static function revalue(Business $business, array $changes, string $kind, string $date, ?string $entryId, ?string $operationId = null, array $inputs = []): void
    {
        $changes = array_filter($changes);
        ksort($changes);

        DB::transaction(function () use ($business, $changes, $kind, $date, $entryId, $operationId, $inputs) {
            BooksLock::take((string) $business->getKey());

            foreach ($changes as $itemId => $paisa) {
                $row = DB::table('item_costs')->where('business_id', $business->getKey())->where('item_id', $itemId)->lockForUpdate()->first();
                $qty = $row === null ? 0 : Num::parse((string) $row->qty_on_hand, Num::QTY);
                $value = (int) ($row->value_paisa ?? 0) + $paisa;

                if ($row === null || ($qty > 0 && $paisa < 0 && $value < 0)) {
                    throw new \InvalidArgumentException('A change of worth needs goods in the stock that are worth as much.');
                }

                DB::table('item_costs')->where('item_id', $itemId)->update(['value_paisa' => $value, 'updated_at' => now()] + ($qty > 0 ? ['avg_unit_cost' => Num::format(Num::unitCost($value, $qty), 4)] : []));
                (new CostAdjustment)->forceFill(['business_id' => $business->getKey(), 'kind' => $kind, 'operation_id' => $operationId, 'item_id' => $itemId, 'adjusted_on' => $date, 'amount_paisa' => $paisa, 'inputs' => $inputs, 'status' => 'posted', 'journal_entry_id' => $entryId])->save();
            }
        });
    }

    // ------------------------------------------------------------------ steps

    /** Resolve models and check what the caller gave. */
    private static function prepare(Business $business, array $line): array
    {
        $item = $line['item'] instanceof Item ? $line['item'] : Item::withoutGlobalScope('business')->find($line['item']);
        $store = $line['store'] instanceof StockLocation ? $line['store'] : StockLocation::withoutGlobalScope('business')->find($line['store']);

        if (! $item || ! $store || $item->business_id !== $business->getKey() || $store->business_id !== $business->getKey()) {
            throw new StockException(StockException::FOREIGN);
        }

        if ($item->item_type === 'service' || ! $item->track_stock) {
            throw new StockException(StockException::NOT_STOCKED, ['item' => $item->name]);
        }

        $type = (string) $line['type'];
        $qtyBase = (int) $line['qty_base'];

        if ($qtyBase <= 0 || ($type !== 'reversal' && ! in_array($type, StockMovement::TYPES, true))) {
            throw new \InvalidArgumentException('A stock line needs a known type and a quantity above zero.');
        }

        /** @var StockMovement|null $reverses */
        $reverses = $line['reverses'] ?? null;
        $in = $reverses ? Num::parse((string) $reverses->qty_base, Num::QTY) < 0 : self::isIn($type);

        // Goods on the way (M09.05): only OnTheWay and the sale it asks for move them.
        if ($store->isTransit() && ! \App\Modules\OnlineStock\Support\Transit::isOpen()) {
            throw new StockException(StockException::TRANSIT_STORE, ['item' => $item->name]);
        }

        if ($store->isArchived() && $in && ! $reverses) {
            throw new StockException(StockException::STORE_ARCHIVED, ['store' => $store->name]);
        }

        return [
            'item' => $item,
            'store' => $store,
            'type' => $type,
            'in' => $in,
            'qty_base' => $qtyBase,
            'qty' => $line['qty'] ?? Num::format($qtyBase, 3),
            'unit_id' => $line['unit_id'] ?? $item->base_unit_id,
            'factor' => $line['factor'] ?? 1000000,
            'total_paisa' => $line['total_paisa'] ?? null,
            'unit_cost' => $line['unit_cost'] ?? null,
            'reverses' => $reverses,
            'transfer_group_id' => $line['transfer_group_id'] ?? null,
            // Lots (batch 7, LotTracker): all optional.
            'lot_id' => $line['lot_id'] ?? null,
            'new_lot' => $line['new_lot'] ?? null,
            'no_lot' => (bool) ($line['no_lot'] ?? false),
            'confirm_expired' => (bool) ($line['confirm_expired'] ?? false),
            'expired_note' => $line['expired_note'] ?? null, // batch 37 (M60.04)
            'no_repick' => (bool) ($line['no_repick'] ?? false),
        ];
    }

    /**
     * Lock (and make when missing) the item_costs and stock_balances rows the
     * lines touch, in a fixed order, and read them.
     */
    private static function lock(Business $business, array $lines): array
    {
        BooksLock::take((string) $business->getKey()); // batch 47: whoever moves goods has the business first
        $now = now();
        $itemIds = [];
        $pairs = [];

        foreach ($lines as $l) {
            $itemIds[$l['item']->id] = true;
            $pairs[$l['item']->id.'|'.$l['store']->id] = [$l['item']->id, $l['store']->id];
        }

        ksort($itemIds);
        ksort($pairs);

        foreach (array_keys($itemIds) as $itemId) {
            DB::table('item_costs')->insertOrIgnore([
                'id' => (string) Str::uuid(), 'business_id' => $business->getKey(), 'item_id' => $itemId,
                'qty_on_hand' => 0, 'value_paisa' => 0, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        foreach ($pairs as [$itemId, $storeId]) {
            DB::table('stock_balances')->insertOrIgnore([
                'id' => (string) Str::uuid(), 'business_id' => $business->getKey(), 'item_id' => $itemId,
                'stock_location_id' => $storeId, 'qty_base' => 0, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $costs = [];
        foreach (DB::table('item_costs')->whereIn('item_id', array_keys($itemIds))->orderBy('item_id')->lockForUpdate()->get() as $row) {
            $costs[$row->item_id] = [
                'qty' => Num::parse((string) $row->qty_on_hand, Num::QTY),
                'value' => (int) $row->value_paisa,
                'rate' => $row->avg_unit_cost === null ? null : Num::parse((string) $row->avg_unit_cost, Num::RATE),
                'dirty' => false,
            ];
        }

        $balances = [];
        $q = DB::table('stock_balances')->where(function ($w) use ($pairs) {
            foreach ($pairs as [$itemId, $storeId]) {
                $w->orWhere(fn ($x) => $x->where('item_id', $itemId)->where('stock_location_id', $storeId));
            }
        })->orderBy('item_id')->orderBy('stock_location_id')->lockForUpdate()->get();

        foreach ($q as $row) {
            $balances[$row->item_id.'|'.$row->stock_location_id] = ['qty' => Num::parse((string) $row->qty_base, Num::QTY), 'in' => false, 'dirty' => false];
        }

        return ['costs' => $costs, 'balances' => $balances];
    }

    private static function apply(
        Business $business, array $l, array &$state, bool $allowNegative,
        string $sourceType, string $sourceId, string $date, ?string $reason, ?string $operationId,
        string $channel, ?string $userId, ?string $deviceTime,
    ): StockMovement {
        $item = $l['item'];
        $store = $l['store'];
        $q = $l['qty_base'];
        $cost = &$state['costs'][$item->id];
        $bal = &$state['balances'][$item->id.'|'.$store->id];
        $shortage = false;
        $revalue = 0;

        /** @var StockMovement|null $orig */
        $orig = $l['reverses'];
        $isTransfer = in_array($l['type'], ['transfer_in', 'transfer_out'], true) || ($orig && $orig->transfer_group_id);

        if ($orig) {
            // BR-M13.07-10: the exact opposite of the original, at its own cost.
            $total = -(int) $orig->total_cost_paisa;
            $unitCost = Num::parse((string) $orig->unit_cost, Num::RATE);
            $total = $l['in'] ? abs($total) : -abs($total);
        } elseif ($l['in']) {
            if ($isTransfer) {
                $total = $state['transfer'][$l['transfer_group_id']] ?? CostMath::outCost($cost['qty'], $cost['value'], $cost['rate'], $q);
            } elseif ($l['total_paisa'] !== null) {
                $total = (int) $l['total_paisa'];
            } elseif ($l['unit_cost'] !== null) {
                $total = Num::amount($q, (int) $l['unit_cost']);
            } elseif ($cost['qty'] > 0 || $cost['rate'] !== null) {
                $total = Num::amount($q, CostMath::average($cost['qty'], $cost['value']) ?? (int) $cost['rate']);
            } else {
                throw new StockException(StockException::COST_REQUIRED, ['item' => $item->name]);
            }

            if ($total < 0) {
                throw new \InvalidArgumentException('Stock cost cannot be negative.');
            }

            $unitCost = Num::unitCost($total, $q);
        } else {
            $total = -CostMath::outCost($cost['qty'], $cost['value'], $cost['rate'], $q);
            $unitCost = Num::unitCost(-$total, $q);

            if ($isTransfer && $l['transfer_group_id']) {
                $state['transfer'][$l['transfer_group_id']] = -$total;
            }
        }

        $signed = $l['in'] ? $q : -$q;

        // Never below zero online, unless the business allows it (FR-M09.02-03).
        if (! $l['in'] && $bal['qty'] - $q < 0) {
            if (! $allowNegative) {
                throw new StockException(StockException::INSUFFICIENT_STOCK, [
                    'item' => $item->name,
                    'store' => $store->name,
                    'available' => StockQty::text($item, Num::format(max(0, $bal['qty']), 3), $business),
                ]);
            }
            $shortage = true;
        }

        // Online stock (batch 11): goods kept for orders are not the shop's to take (OnlineStockException).
        if (! $l['in'] && ($online = self::online())) {
            $online::check($business, $l, $bal['qty'], $state['kept'][$item->id.'|'.$store->id] ?? null, $channel);
        }

        // Lots (batch 7): which lots this row takes from or puts into; may refuse a lot (LotException).
        $lots = self::lots();
        $lotPlan = $lots ? $lots::plan($business, $l, $state, $bal['qty'], $channel, $sourceType, $sourceId, $date, $operationId, $userId) : null;

        // Shortage re-valued when stock comes in (BR-M13.07-09). Transfers and reversals leave the item's value alone.
        // Nor do goods a buyer returns: CameBack looks at all of the item then (batch 46).
        if ($l['type'] === 'sale_return_in') {
            if ($cost['qty'] < 0 || ($cost['qty'] === 0 && $cost['value'] !== 0)) {
                $state['short'][$item->id] = true;
            }
        } elseif ($l['in'] && ! $isTransfer && ! $orig) {
            $revalue = CostMath::shortageDifference($cost['qty'], $cost['value'], $q, $total);
        }

        if (! $isTransfer) {
            $cost['qty'] += $signed;
            $cost['value'] += $total - $revalue;

            if ($cost['qty'] > 0) {
                $cost['rate'] = CostMath::average($cost['qty'], $cost['value']);
            } elseif ($l['in'] && $cost['rate'] === null) {
                $cost['rate'] = $unitCost;
            }

            $cost['dirty'] = true;
        }

        $bal['qty'] += $signed;
        $bal['dirty'] = true;
        if ($l['in'] && ! $orig) {
            $bal['in'] = true;
        }

        $row = new StockMovement;
        $row->forceFill([
            'business_id' => $business->getKey(),
            'item_id' => $item->id,
            'stock_location_id' => $store->id,
            'movement_type' => $l['type'],
            'qty_base' => Num::format($signed, 3),
            'qty' => $l['qty'] === null ? null : Num::format(($l['in'] ? 1 : -1) * abs(Num::parse((string) $l['qty'], Num::QTY)), 3),
            'unit_id' => $l['unit_id'],
            'factor' => Num::format((int) $l['factor'], 6),
            'unit_cost' => Num::format(abs($unitCost), 4),
            'total_cost_paisa' => $total,
            'balance_after' => Num::format($cost['qty'], 3),
            'store_balance_after' => Num::format($bal['qty'], 3),
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'operation_id' => $operationId,
            'transfer_group_id' => $l['transfer_group_id'],
            'reverses_movement_id' => $orig?->id,
            'shortage' => $shortage,
            'reason' => $reason === null ? null : Str::limit($reason, 247),
            'occurred_on' => $date,
            'device_time' => $deviceTime,
            'created_by' => $userId,
        ]);
        if ($lotPlan !== null) {
            $row->forceFill(['lot_id' => $lotPlan['lot_id']]);
        }
        $row->save();

        if ($lotPlan !== null) {
            $lots::record($business, $row, $lotPlan, $userId);
        }

        if ($revalue !== 0) {
            self::postRevaluation($business, $item, $row, $revalue, $date, ['qty_before' => $cost['qty'] - $signed, 'qty_in' => $q, 'total_in' => $total]);
        }

        return $row;
    }

    /** Write the changed item_costs and stock_balances rows. */
    private static function save(array $state): void
    {
        $now = now();

        foreach ($state['costs'] as $itemId => $c) {
            if ($c['dirty']) {
                DB::table('item_costs')->where('item_id', $itemId)->update([
                    'qty_on_hand' => Num::format($c['qty'], 3),
                    'value_paisa' => $c['value'],
                    'avg_unit_cost' => $c['rate'] === null ? null : Num::format($c['rate'], 4),
                    'updated_at' => $now,
                ]);
            }
        }

        foreach ($state['balances'] as $key => $b) {
            if ($b['dirty']) {
                [$itemId, $storeId] = explode('|', $key);
                $update = ['qty_base' => Num::format($b['qty'], 3), 'updated_at' => $now];
                if ($b['in']) {
                    $update['last_in_at'] = $now;
                }
                DB::table('stock_balances')->where('item_id', $itemId)->where('stock_location_id', $storeId)->update($update);
            }
        }
    }

    /**
     * The Lots module's tracker when it is installed and migrated (batch 7),
     * else null, so the Stock module works on its own.
     *
     * @return class-string<\App\Modules\Lots\Support\LotTracker>|null
     */
    private static function lots(): ?string
    {
        $class = \App\Modules\Lots\Support\LotTracker::class;

        return class_exists($class) && $class::ready() ? $class : null;
    }

    /**
     * The OnlineStock module when it is installed and migrated (batch 11),
     * else null, so the Stock module works on its own.
     *
     * @return class-string<\App\Modules\OnlineStock\Support\OnlineStock>|null
     */
    private static function online(): ?string
    {
        $class = \App\Modules\OnlineStock\Support\OnlineStock::class;

        return class_exists($class) && $class::ready() ? $class : null;
    }

    /** What is kept for online orders of the locked item and store pairs (M09.05). @return array<string, array{reserved: int, given: int}> */
    private static function kept(array $state): array
    {
        $online = self::online();

        return $online ? $online::protect(array_keys($state['balances'])) : [];
    }

    /**
     * After the rows are written: the kept online quantities follow the
     * balances (M09.05, batch 11), and the low-stock state of the moved
     * items (M09.04, batch 7).
     */
    private static function afterSave(Business $business, array $state): void
    {
        if ($online = self::online()) {
            $online::settle($business, array_map(fn ($b) => $b['qty'], array_filter($state['balances'], fn ($b) => $b['dirty'])));
        }

        // Online products follow the stock (M15.12, batch 12): off at zero, on again when goods come in.
        $listings = \App\Modules\Listings\Support\ListingRefresh::class;

        if (class_exists($listings)) {
            $listings::touched($business, array_values(array_unique(array_map(fn ($k) => explode('|', $k)[0], array_keys(array_filter($state['balances'], fn ($b) => $b['dirty']))))));
        }

        $low = \App\Modules\Lots\Support\LowStock::class;

        if (self::lots() !== null && class_exists($low)) {
            $low::recompute($business, array_keys(array_filter($state['costs'], fn ($c) => $c['dirty'])));
        }
    }

    /** BR-M13.07-09: post the shortage difference to 5910 (system channel, never refused for a lock). For this class and CameBack; the caller changes the value of the stock. */
    public static function postRevaluation(Business $business, Item $item, StockMovement $row, int $d, string $date, array $inputs): void
    {
        $adjustment = new CostAdjustment;
        $adjustment->forceFill([
            'business_id' => $business->getKey(),
            'kind' => CostAdjustment::SHORTAGE,
            'operation_id' => null,
            'item_id' => $item->id,
            'stock_movement_id' => $row->id,
            'adjusted_on' => $date,
            'amount_paisa' => $d,
            'inputs' => $inputs,
            'status' => 'posted',
        ]);
        $adjustment->save();

        StockAccounts::ensureBooks($business);
        $stock = StockAccounts::stockAccount($business, $item);
        $diff = StockAccounts::named('count_difference');

        $entry = Posting::post(
            business: $business,
            date: min($date, Carbon::now('Asia/Dhaka')->toDateString()),
            lines: $d > 0
                ? [$diff => ['debit' => $d], $stock => ['credit' => $d]]
                : [$stock => ['debit' => -$d], $diff => ['credit' => -$d]],
            source: $adjustment,
            memo: Str::limit(__('stock.memo.shortage', ['item' => $item->name]), 240),
            channel: Posting::SYSTEM,
            rule: 'stock.shortage.v1',
        );

        if ($entry) {
            $adjustment->forceFill(['journal_entry_id' => $entry->id])->save();
        }
    }
}
