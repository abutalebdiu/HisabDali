<?php

namespace App\Modules\Lots\Support;

use App\Models\Business;
use App\Modules\ExpiryWatch\Support\SaleStops;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Models\LotAllocation;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\StockQty;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M09.03 / M08.02 The lot side of StockService. Added by hand (batch 7).
 *
 * StockService calls this, inside its own transaction and under its row
 * locks, for every movement line; nothing else writes lots' quantities or
 * lot_allocations. Items that keep no lots (FR-M09.03-01) get no
 * allocation, so their movements are exactly what they were before.
 *
 * Extra keys a caller may put on a StockService::move line:
 *
 *     'lot_id'          => '…'    an existing lot (in: put into it; out: take from it)
 *     'new_lot'         => ['id' => uuid?, 'lot_no' => 'CB-2611'?, 'expires_on' => 'Y-m-d'?, 'made_on' => ?,
 *                           'attributes' => ['grade' => 'a', 'moisture_pct' => '14.0']?, 'operation_id' => ?, 'party_id' => ?,
 *                           'source_type' => 'harvest'?]   in-lines only: make a lot (FR-M09.03-03)
 *     'expired_note'    => '…'    why feed that is out of date is sold knowingly (M60.04, batch 37)
 *     'no_lot'          => true   out-line: take the "লট ছাড়া" stock (FR-M09.03-19)
 *     'confirm_expired' => true   the user confirmed an expired lot (MSG-M09.03-01)
 *     'no_repick'       => true   never re-pick (the transfer_out of a lot split, FR-M08.02-11)
 *
 * Rules:
 *  - in-line with a lot-tracked item and no lot named: a new lot when the
 *    type makes lots (opening, harvest_in, purchase_in, adjust_in,
 *    sale_return_in, seed_keep_in); its expiry is left empty and marked
 *    expiry_missing when the item tracks expiry (a lot block sent by a form
 *    must carry it: EXPIRY_REQUIRED).
 *  - out-line naming a lot: online the lot must hold it in that store
 *    (LOT_SHORT, FR-M09.03-07) and an expired lot needs confirm_expired;
 *    through sync the rest is re-picked from the store's other lots in the
 *    pick order (FR-M09.03-08), and what nothing covers stays on the named
 *    lot as a shortage.
 *  - out-line naming nothing: taken in the pick order (BR-M09.03-01):
 *    "লট ছাড়া" stock first, then lots by expiry (items with expiry) or by
 *    lot date, expired lots last; never refused for its lot. Stand-in for
 *    MSG-M09.03-14 (lot_split_required): the web forms of batch 4 have no
 *    lot picker yet, so the server splits the movement over lots itself.
 *  - a feed shop (M60.04, batch 37): what goes to a buyer never comes from a
 *    lot that is out of date (ExpiryWatch\Support\SaleStops); one that was
 *    sold already is kept and the owner is told.
 *  - transfer: the transfer_in takes the same lots as its transfer_out,
 *    unless it names its own (a lot split).
 *  - reversal: the exact opposite of the original movement's allocations.
 *  - one movement stays one stock_movements row; its lot_id is set when
 *    exactly one lot was used, and lot_allocations hold every part.
 */
final class LotTracker
{
    private static ?bool $ready = null;

    /** The lots tables exist (the Lots migrations ran). */
    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('lot_allocations') && Schema::hasColumn('stock_movements', 'lot_id');
    }

    public static function forget(): void
    {
        self::$ready = null;
    }

    /** Does the item keep lots? items.track_lots, or by kind when empty: produce yes, other items no (FR-M09.03-01). */
    public static function tracks(Item $item): bool
    {
        if (! $item->track_stock || $item->item_type === 'service') {
            return false;
        }

        $own = $item->getAttribute('track_lots');

        return $own !== null ? (bool) $own : StockAccounts::kindOf($item) === 'produce';
    }

    public static function tracksExpiry(Item $item): bool
    {
        return self::tracks($item) && (bool) $item->getAttribute('track_expiry');
    }

    // ------------------------------------------------------------ StockService hooks

    /**
     * Work out the lots of one prepared movement line. $storeBefore is the
     * store's quantity of the item before this line (thousandths).
     *
     * @return array{lot_id: ?string, allocs: list<array{lot: Lot, qty: int, repicked: bool, expired: bool, shortage: bool}>, flags: list<string>}
     */
    public static function plan(
        Business $business, array $l, array &$state, int $storeBefore, string $channel,
        string $sourceType, string $sourceId, string $date, ?string $operationId, ?string $userId,
    ): array {
        /** @var Item $item */
        $item = $l['item'];
        /** @var StockLocation $store */
        $store = $l['store'];
        $q = (int) $l['qty_base'];
        $strict = $channel === Posting::ONLINE;
        $in = (bool) $l['in'];
        $allocs = [];
        $flags = [];

        /** @var StockMovement|null $orig */
        $orig = $l['reverses'] ?? null;
        $group = $l['transfer_group_id'] ?? null;
        $named = $l['lot_id'] ?? null;
        $sale = $in ? ['stop' => null, 'tell' => false] : SaleStops::forLine($business, $l, $channel); // batch 37 (M60.04)

        if ($orig) {
            // The exact opposite of the original (FR-M09.03-03 "reversal").
            foreach (LotAllocation::withoutGlobalScope('business')->where('stock_movement_id', $orig->id)->orderBy('created_at')->orderBy('id')->get() as $a) {
                $lot = self::lockLot($business, (string) $a->lot_id);
                $qty = -Num::parse((string) $a->qty_base, Num::QTY);
                $short = false;

                if ($qty < 0) {
                    $balance = self::balance((string) $lot->id, (string) $a->stock_location_id);
                    if ($balance + $qty < 0) {
                        if ($strict) {
                            throw new LotException(LotException::LOT_SHORT, self::shortValues($business, $item, $lot, $store, $balance, -$qty));
                        }
                        $short = true;
                    }
                }

                $allocs[] = ['lot' => $lot, 'qty' => $qty, 'repicked' => false, 'expired' => false, 'shortage' => $short];
            }
        } elseif ($in && $group !== null && $named === null && isset($state['lot_transfer'][$group])) {
            // The transfer_in takes the lots its transfer_out took.
            foreach ($state['lot_transfer'][$group] as $a) {
                $allocs[] = ['lot' => $a['lot'], 'qty' => -$a['qty'], 'repicked' => false, 'expired' => false, 'shortage' => false];
            }
        } elseif ($named !== null && $named !== '') {
            $lot = self::lockLot($business, (string) $named);
            self::checkLot($lot, $item);

            if ($in) {
                $allocs[] = ['lot' => $lot, 'qty' => $q, 'repicked' => false, 'expired' => false, 'shortage' => false];
            } else {
                $sale['stop'] === null || SaleStops::named($sale['stop'], $lot, $date, $l);
                // Moving an expired lot to another store uses nothing up, so it needs no tick.
                $confirmed = (bool) ($l['confirm_expired'] ?? false) || (string) $l['type'] === 'transfer_out';
                $allocs = self::takeNamed($business, $item, $store, $lot, $q, $date, $strict, $confirmed, (bool) ($l['no_repick'] ?? false), $flags);
            }
        } elseif ($in && is_array($l['new_lot'] ?? null)) {
            $lot = self::makeLot($business, $item, (array) $l['new_lot'], (string) $l['type'], $sourceType, $sourceId, $date, $operationId, $userId, true, $flags);
            $allocs[] = ['lot' => $lot, 'qty' => $q, 'repicked' => false, 'expired' => false, 'shortage' => false];
        } elseif (! $in && ! empty($l['no_lot'])) {
            if ($strict && self::tracks($item)) {
                $free = self::noLotBalance($item, $store, $storeBefore);
                if ($free < $q) {
                    throw new LotException(LotException::NO_LOT_SHORT, [
                        'store' => $store->name, 'balance' => StockQty::text($item, Num::format(max(0, $free), 3), $business),
                        'qty' => StockQty::text($item, Num::format($q, 3), $business),
                    ]);
                }
            }
        } elseif (self::tracks($item)) {
            if ($in && in_array((string) $l['type'], (array) LotSettings::get('new_lot_types'), true)) {
                $lot = self::makeLot($business, $item, [], (string) $l['type'], $sourceType, $sourceId, $date, $operationId, $userId, false, $flags);
                $allocs[] = ['lot' => $lot, 'qty' => $q, 'repicked' => false, 'expired' => false, 'shortage' => false];
            } elseif (! $in) {
                $picked = self::pick($item, $store, $q, $date, $storeBefore, includeExpired: $sale['stop'] === null);

                if ($sale['stop'] !== null && ($covered = array_sum(array_column($picked, 'qty'))) < $q) {
                    if (SaleStops::knowingly($sale['stop'], $l)) {
                        $picked = self::pick($item, $store, $q, $date, $storeBefore, includeExpired: true);
                    } else {
                        SaleStops::short($sale['stop'], $business, $item, $store, $date, $covered);
                    }
                }

                foreach ($picked as $p) {
                    if ($p['lot'] === null) {
                        continue; // "লট ছাড়া" stock: no allocation.
                    }
                    $lot = self::lockLot($business, (string) $p['lot']->id);
                    if ($p['expired']) {
                        $flags[] = 'expired_lot';
                    }
                    $allocs[] = ['lot' => $lot, 'qty' => -$p['qty'], 'repicked' => false, 'expired' => $p['expired'], 'shortage' => false];
                }
            }
        }

        if (! $in && $group !== null && ! $orig) {
            $state['lot_transfer'][$group] = $allocs;
        }

        if ($sale['tell'] && ($old = array_filter($allocs, fn ($a) => $a['expired'])) !== []) {
            SaleStops::tell($business, (string) $item->id, (string) reset($old)['lot']->lot_no, $sourceId);
        }

        $lots = array_values(array_unique(array_map(fn ($a) => (string) $a['lot']->id, $allocs)));

        return ['lot_id' => count($lots) === 1 ? $lots[0] : null, 'allocs' => $allocs, 'flags' => array_values(array_unique($flags))];
    }

    /** Write the allocations of a saved movement and keep the lots' quantities and status. */
    public static function record(Business $business, StockMovement $row, array $plan, ?string $userId): void
    {
        $saved = collect();
        $type = (string) $row->movement_type;

        foreach ($plan['allocs'] as $a) {
            $qty = (int) $a['qty'];

            if ($qty === 0) {
                continue;
            }

            $alloc = new LotAllocation;
            $alloc->forceFill([
                'business_id' => $business->getKey(),
                'lot_id' => $a['lot']->id,
                'stock_movement_id' => $row->id,
                'item_id' => $row->item_id,
                'stock_location_id' => $row->stock_location_id,
                'qty_base' => Num::format($qty, 3),
                'repicked' => (bool) $a['repicked'],
                'expired' => (bool) $a['expired'],
                'shortage' => (bool) $a['shortage'],
                'occurred_on' => $row->occurred_on,
            ]);
            $alloc->save();
            $saved->push($alloc);

            $abs = Num::format(abs($qty), 3);
            $update = [
                'qty_balance' => DB::raw('qty_balance '.($qty > 0 ? '+' : '-').' '.$abs),
                'updated_at' => now(),
            ];
            $update[$qty > 0 ? 'qty_in' : 'qty_out'] = DB::raw(($qty > 0 ? 'qty_in' : 'qty_out').' + '.$abs);
            if ($qty < 0 && $type !== 'reversal') {
                $update['ever_out'] = true;
            }

            DB::table('lots')->where('id', $a['lot']->id)->update($update);
            DB::table('lots')->where('id', $a['lot']->id)->where('status', '!=', Lot::VOID)
                ->update(['status' => DB::raw("CASE WHEN qty_balance = 0 THEN 'depleted' ELSE 'open' END")]);
        }

        $row->setRelation('lotAllocations', $saved);

        if (in_array('repicked', $plan['flags'], true)) {
            Audit::record('core.inventory.lot.repicked', $row,
                summary: __('lots.audit.repicked', ['lots' => $saved->map(fn ($x) => self::lotNo((string) $x->lot_id))->implode(', ')], 'bn'),
                meta: ['lots' => $saved->map(fn ($x) => ['lot_id' => $x->lot_id, 'qty_base' => (string) $x->qty_base])->all(), 'source_id' => $row->source_id],
                business: $business);
        }

        if (in_array('expired_lot', $plan['flags'], true)) {
            Audit::record('core.inventory.lot.expired_used', $row,
                summary: __('lots.audit.expired_used', ['lots' => $saved->where('expired', true)->map(fn ($x) => self::lotNo((string) $x->lot_id))->implode(', ')], 'bn'),
                meta: ['source_id' => $row->source_id],
                business: $business);
        }
    }

    /**
     * After a source is reversed: its lots that never gave stock out and
     * now hold nothing become void (FR-M09.03-11, FR-M08.02-06).
     */
    public static function afterReverse(Business $business, string $sourceType, string $sourceId): void
    {
        $lots = Lot::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('source_ref_type', $sourceType)->where('source_ref_id', $sourceId)
            ->where('status', '!=', Lot::VOID)->where('ever_out', false)->where('qty_balance', 0)
            ->lockForUpdate()->get();

        foreach ($lots as $lot) {
            $lot->forceFill(['status' => Lot::VOID, 'voided_at' => now()])->save();
            Audit::record('core.inventory.lot.voided', $lot,
                summary: __('lots.audit.voided', ['lot' => $lot->lot_no], 'bn'),
                meta: ['source_type' => $sourceType, 'source_id' => $sourceId],
                business: $business);
        }
    }

    // ------------------------------------------------------------ balances and pick order

    /** A lot's balance in one store (thousandths). */
    public static function balance(string $lotId, string $storeId): int
    {
        return Num::parse((string) (DB::table('lot_allocations')->where('lot_id', $lotId)->where('stock_location_id', $storeId)->sum('qty_base') ?? '0'), Num::QTY);
    }

    /** @return array<string, int> store id => balance of one lot, stores with a non-zero balance */
    public static function storeBalances(string $lotId): array
    {
        $out = [];

        foreach (DB::table('lot_allocations')->where('lot_id', $lotId)->groupBy('stock_location_id')
            ->selectRaw('stock_location_id, SUM(qty_base) AS qty')->get() as $r) {
            $q = Num::parse((string) $r->qty, Num::QTY);
            if ($q !== 0) {
                $out[(string) $r->stock_location_id] = $q;
            }
        }

        return $out;
    }

    /** "লট ছাড়া" stock of an item in a store: the store balance minus every lot's balance there. */
    public static function noLotBalance(Item $item, StockLocation $store, ?int $storeBalance = null): int
    {
        $storeBalance ??= Num::parse((string) (DB::table('stock_balances')->where('item_id', $item->id)->where('stock_location_id', $store->id)->value('qty_base') ?? '0'), Num::QTY);
        $inLots = Num::parse((string) (DB::table('lot_allocations')->where('item_id', $item->id)->where('stock_location_id', $store->id)->sum('qty_base') ?? '0'), Num::QTY);

        return $storeBalance - $inLots;
    }

    /**
     * Lots of an item holding stock in a store, in the pick order
     * (BR-M09.03-01): by expiry, lot date and number for items with expiry,
     * else by lot date and number. Void lots are never listed.
     *
     * @return list<array{lot: Lot, balance: int, expired: bool}>
     */
    public static function lotsInStore(Item $item, StockLocation $store, string $date, ?string $exceptLotId = null): array
    {
        $balances = DB::table('lot_allocations')->where('item_id', $item->id)->where('stock_location_id', $store->id)
            ->groupBy('lot_id')->havingRaw('SUM(qty_base) > 0')->selectRaw('lot_id, SUM(qty_base) AS qty')->pluck('qty', 'lot_id');

        if ($balances->isEmpty()) {
            return [];
        }

        $query = Lot::withoutGlobalScope('business')->whereIn('id', $balances->keys()->all())->where('status', '!=', Lot::VOID)
            ->when($exceptLotId, fn ($q) => $q->whereKeyNot($exceptLotId));

        if (self::tracksExpiry($item)) {
            $query->orderByRaw('expires_on IS NULL')->orderBy('expires_on');
        }

        $rows = [];
        foreach ($query->orderBy('lot_date')->orderBy('lot_no')->get() as $lot) {
            $rows[] = ['lot' => $lot, 'balance' => Num::parse((string) $balances[$lot->id], Num::QTY), 'expired' => $lot->isExpired($date)];
        }

        return $rows;
    }

    /**
     * Cover $qty from a store in the pick order: "লট ছাড়া" stock first
     * (lot null), then the lots; expired lots only when $includeExpired, and
     * then last. What nothing covers is left out (the caller decides).
     *
     * @return list<array{lot: ?Lot, qty: int, expired: bool}>
     */
    public static function pick(Item $item, StockLocation $store, int $qty, string $date, ?int $storeBalance = null, bool $includeExpired = false, ?string $exceptLotId = null, bool $noLotFirst = true): array
    {
        $out = [];
        $left = $qty;

        if ($noLotFirst && $exceptLotId === null) {
            $free = max(0, self::noLotBalance($item, $store, $storeBalance));
            if ($free > 0 && $left > 0) {
                $take = min($free, $left);
                $out[] = ['lot' => null, 'qty' => $take, 'expired' => false];
                $left -= $take;
            }
        }

        $lots = self::lotsInStore($item, $store, $date, $exceptLotId);
        $fresh = array_values(array_filter($lots, fn ($r) => ! $r['expired']));
        $old = $includeExpired ? array_values(array_filter($lots, fn ($r) => $r['expired'])) : [];

        foreach ([...$fresh, ...$old] as $r) {
            if ($left <= 0) {
                break;
            }
            $take = min($r['balance'], $left);
            $out[] = ['lot' => $r['lot'], 'qty' => $take, 'expired' => $r['expired']];
            $left -= $take;
        }

        return $out;
    }

    // ------------------------------------------------------------ steps

    /** Out-line naming one lot (FR-M09.03-07 online, FR-M09.03-08 through sync). */
    private static function takeNamed(Business $business, Item $item, StockLocation $store, Lot $lot, int $q, string $date,
        bool $strict, bool $confirmed, bool $noRepick, array &$flags): array
    {
        $expired = $lot->isExpired($date);

        if ($expired) {
            if ($strict && ! $confirmed) {
                throw new LotException(LotException::EXPIRED_NOT_CONFIRMED, ['lot' => $lot->lot_no, 'date' => \App\Support\Display::date($lot->expires_on)]);
            }
            $flags[] = 'expired_lot';
        }

        $balance = self::balance((string) $lot->id, (string) $store->id);

        if ($balance >= $q) {
            return [['lot' => $lot, 'qty' => -$q, 'repicked' => false, 'expired' => $expired, 'shortage' => false]];
        }

        if ($strict) {
            throw new LotException(LotException::LOT_SHORT, self::shortValues($business, $item, $lot, $store, $balance, $q));
        }

        $allocs = [];
        $left = $q;

        if ($balance > 0) {
            $allocs[] = ['lot' => $lot, 'qty' => -$balance, 'repicked' => false, 'expired' => $expired, 'shortage' => false];
            $left -= $balance;
        }

        if (! $noRepick) {
            foreach (self::pick($item, $store, $left, $date, null, includeExpired: false, exceptLotId: (string) $lot->id) as $p) {
                $other = self::lockLot($business, (string) $p['lot']->id);
                $allocs[] = ['lot' => $other, 'qty' => -$p['qty'], 'repicked' => true, 'expired' => false, 'shortage' => false];
                $left -= $p['qty'];
                $flags[] = 'repicked';
            }
        }

        if ($left > 0) {
            // Nothing else covers it: it stays on the named lot as a shortage.
            $allocs[] = ['lot' => $lot, 'qty' => -$left, 'repicked' => false, 'expired' => $expired, 'shortage' => true];
        }

        return $allocs;
    }

    /** Make a new lot (FR-M09.03-03, -04, -05; FR-M08.02-02). $explicit: the caller sent a lot block. */
    private static function makeLot(Business $business, Item $item, array $data, string $type, string $sourceType, string $sourceId,
        string $date, ?string $operationId, ?string $userId, bool $explicit, array &$flags): Lot
    {
        $id = isset($data['id']) && Str::isUuid((string) $data['id']) ? strtolower((string) $data['id']) : null;

        if ($id !== null && Lot::withoutGlobalScope('business')->whereKey($id)->exists()) {
            throw new LotException(LotException::ID_CONFLICT);
        }

        $typed = self::cleanLotNo($data['lot_no'] ?? null);
        $expires = self::date($data['expires_on'] ?? $data['expiry_date'] ?? null);
        $made = self::date($data['made_on'] ?? $data['mfg_date'] ?? null);
        $meta = [];

        if ($expires === null && self::tracksExpiry($item)) {
            if ($explicit && ! empty($data['require_expiry'])) {
                throw new LotException(LotException::EXPIRY_REQUIRED);
            }
            $meta['expiry_missing'] = true;
        }

        self::checkDates($date, $expires, $made);

        // FR-M11.04-05: a purchase of the same item with the same batch and expiry joins that lot.
        if ($typed !== null && $type === 'purchase_in') {
            $join = Lot::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('item_id', $item->id)
                ->where('lot_no', $typed)->where('status', '!=', Lot::VOID)
                ->when($expires, fn ($q) => $q->whereDate('expires_on', $expires), fn ($q) => $q->whereNull('expires_on'))
                ->lockForUpdate()->first();
            if ($join) {
                return $join;
            }
        }

        $lotNo = $typed !== null ? self::freeNumber($business, $typed) : LotNumbers::next($business->getKey(), 'lots', (string) LotSettings::get('prefix'), $date, 'lot_no');

        if ($typed !== null && $lotNo !== $typed) {
            $flags[] = 'number_suffixed';
            $meta['typed_no'] = $typed;
        }

        $lot = new Lot;
        if ($id !== null) {
            $lot->id = $id;
        }
        $lot->forceFill([
            'business_id' => $business->getKey(),
            'item_id' => $item->id,
            'lot_no' => $lotNo,
            'lot_date' => $date,
            'expires_on' => $expires,
            'made_on' => $made,
            'source_type' => in_array($data['source_type'] ?? null, Lot::SOURCES, true)
                ? $data['source_type'] : ((array) LotSettings::get('sources'))[$type] ?? 'other',
            'source_ref_type' => $sourceType,
            'source_ref_id' => $sourceId,
            'source_number' => $data['source_number'] ?? self::sourceNumber($sourceType, $sourceId),
            'operation_id' => $data['operation_id'] ?? $operationId,
            'party_id' => $data['party_id'] ?? null,
            'attributes' => array_filter((array) ($data['attributes'] ?? []), fn ($v) => $v !== null && $v !== ''),
            'status' => Lot::OPEN,
            'meta' => $meta,
            'created_by' => $userId,
        ]);
        $lot->save();

        Audit::record('core.inventory.lot.created', $lot,
            summary: __('lots.audit.created', ['lot' => $lot->lot_no, 'item' => $item->name], 'bn'),
            meta: ['source_type' => $lot->source_type, 'source_id' => $sourceId, 'typed_no' => $meta['typed_no'] ?? null],
            business: $business);

        return $lot;
    }

    private static function checkLot(Lot $lot, Item $item): void
    {
        if ($lot->isVoid()) {
            throw new LotException(LotException::LOT_VOID, ['lot' => $lot->lot_no]);
        }

        if ((string) $lot->item_id !== (string) $item->id) {
            throw new LotException(LotException::LOT_OTHER_ITEM, ['lot' => $lot->lot_no, 'item' => $item->name]);
        }
    }

    /** Expiry ≥ lot date and within the maximum years; made-on ≤ lot date (FR-M09.03 lot block). */
    public static function checkDates(string $lotDate, ?string $expires, ?string $made): void
    {
        if ($expires !== null) {
            if ($expires < $lotDate) {
                throw new LotException(LotException::EXPIRY_BEFORE_LOT);
            }
            if ($expires > CarbonImmutable::parse($lotDate)->addYears((int) LotSettings::get('expiry_max_years'))->toDateString()) {
                throw new LotException(LotException::EXPIRY_TOO_FAR, ['years' => \App\Support\Display::number((int) LotSettings::get('expiry_max_years'))]);
            }
        }

        if ($made !== null && $made > $lotDate) {
            throw new LotException(LotException::MADE_AFTER_LOT);
        }
    }

    /** A typed batch number with Bangla digits made ASCII, or null when empty; refused when not letters, digits, "-" and "/". */
    public static function cleanLotNo(mixed $value): ?string
    {
        $text = trim(strtr((string) ($value ?? ''), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));

        if ($text === '') {
            return null;
        }

        if (! preg_match((string) LotSettings::get('lot_no_pattern'), $text)) {
            throw new LotException(LotException::LOT_NO_INVALID);
        }

        return $text;
    }

    /** The number itself when free in the business, else with the first free "-2", "-3" … (FR-M09.03-04). */
    private static function freeNumber(Business $business, string $typed): string
    {
        $used = DB::table('lots')->where('business_id', $business->getKey())
            ->where(fn ($q) => $q->where('lot_no', $typed)->orWhere('lot_no', 'like', addcslashes($typed, '%_\\').'-%'))
            ->pluck('lot_no')->all();

        if (! in_array($typed, $used, true)) {
            return $typed;
        }

        for ($n = 2; ; $n++) {
            if (! in_array($typed.'-'.$n, $used, true)) {
                return $typed.'-'.$n;
            }
        }
    }

    private static function date(mixed $value): ?string
    {
        $text = trim(strtr((string) ($value ?? ''), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));

        if ($text === '') {
            return null;
        }

        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $text, $m)) {
            $text = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        $parsed = preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $text) : false;

        if ($parsed === false || $parsed->format('Y-m-d') !== $text) {
            throw new LotException(LotException::DATE_INVALID);
        }

        return $text;
    }

    private static function lockLot(Business $business, string $id): Lot
    {
        $lot = Lot::withoutGlobalScope('business')->whereKey($id)->lockForUpdate()->first();

        if (! $lot || (string) $lot->business_id !== (string) $business->getKey()) {
            throw new LotException(LotException::FOREIGN);
        }

        return $lot;
    }

    private static function shortValues(Business $business, Item $item, Lot $lot, StockLocation $store, int $balance, int $qty): array
    {
        return [
            'lot' => $lot->lot_no,
            'store' => $store->name,
            'balance' => StockQty::text($item, Num::format(max(0, $balance), 3), $business),
            'qty' => StockQty::text($item, Num::format($qty, 3), $business),
        ];
    }

    private static function lotNo(string $id): string
    {
        return (string) DB::table('lots')->where('id', $id)->value('lot_no');
    }

    /** The number of the record that made the lot (harvest, voucher, stock paper), when it has one. */
    private static function sourceNumber(string $type, string $id): ?string
    {
        try {
            $class = Relation::getMorphedModel($type) ?? $type;

            if (! class_exists($class)) {
                return null;
            }

            $model = (new $class)->newQueryWithoutScopes()->find($id);
            $number = $model?->getAttribute('number');

            return $number === null ? null : mb_substr((string) $number, 0, 40);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Collection helper for pages: the allocations of some movements, keyed by movement id. @return Collection<string, Collection> */
    public static function allocationsOf(array $movementIds): Collection
    {
        return LotAllocation::withoutGlobalScope('business')->whereIn('stock_movement_id', $movementIds)->with('lot')->get()->groupBy('stock_movement_id');
    }
}
