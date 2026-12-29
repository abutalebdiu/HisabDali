<?php

namespace App\Modules\FactoryOrders\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\FactoryBoms\Support\Boms;
use App\Modules\FactoryGoods\Support\FactoryBook;
use App\Modules\FactoryGoods\Support\FactoryException;
use App\Modules\FactoryOrders\Models\FactoryOrder;
use App\Modules\FactoryOrders\Models\FactoryOrderLine;
use App\Modules\FactoryOrders\Models\FactoryRun;
use App\Modules\Items\Models\Item;
use App\Modules\Operations\Support\Operations;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M70.02 The only writer of factory_orders and factory_order_lines. An order
 * has an operation of its own (factory_order, FY) and a copy of what it needs:
 * a list of materials that changes later changes no order.
 *
 *   planned    nothing was made yet; can be called off
 *   going      something was made (FactoryRuns starts it and, when the last
 *              run is taken back, puts it back to planned)
 *   done       closed by a person, with a word why when less was made
 *   cancelled  called off; can be opened again
 *
 * Locks: the business (as every voucher does), then the order, then the stock.
 * Added by hand (batch 41).
 */
final class Orders
{
    /**
     * A new order. $data: form_key (uuid), item_id (a good or part made here),
     * qty (thousandths of its unit), start_on, ready_on, for_whom, note. The
     * same form_key once more gives the order that is there already.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FactoryException good, qty, whole, ready_before; and those of Boms
     */
    public static function create(Business $b, array $data, ?string $userId): FactoryOrder
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $again = self::query($b)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $good = FactoryBook::needOwn($b, $data['item_id']);
            $qty = self::qty($good->item, (int) $data['qty']);
            $words = self::words($data);
            $operation = Operations::create($b, Operation::FACTORY_ORDER, ['title' => mb_substr($good->item->name.', '.Display::quantity(Num::format($qty, Num::QTY)).' '.$good->item->unitSymbol(), 0, 100), 'planned_start_on' => $words['start_on'], 'planned_end_on' => $words['ready_on']], $userId);
            $order = new FactoryOrder;
            $order->forceFill(['business_id' => $b->getKey(), 'operation_id' => $operation->getKey(), 'item_id' => $good->item_id, 'qty' => Num::format($qty, Num::QTY), 'state' => FactoryOrder::PLANNED, 'form_key' => $data['form_key'], 'created_by' => $userId] + $words)->save();
            self::copyList($b, $order);
            Audit::record('commerce.factory.order.created', $order->setRelation('operation', $operation), summary: (string) __('factory_orders.audit.created', ['code' => $operation->code, 'name' => $good->item->name], 'bn'), business: $b);

            return $order->setRelation('item', $good->item);
        });
    }

    /**
     * Quantity, days and words of an open order; with another quantity its
     * materials change in the same measure.
     *
     * @param  array<string, mixed>  $data  qty (thousandths), start_on, ready_on, for_whom, note
     *
     * @throws FactoryException closed, qty, whole, ready_before
     */
    public static function change(FactoryOrder $given, array $data): FactoryOrder
    {
        return DB::transaction(function () use ($given, $data) {
            $order = self::lock($given);
            $order->isOpen() || throw self::no('closed');
            $was = $order->milli();
            $qty = self::qty($order->item, (int) $data['qty']);
            $order->forceFill(['qty' => Num::format($qty, Num::QTY)] + self::words($data));
            $changed = array_keys($order->getDirty());
            $order->save();

            if ($qty !== $was) {
                // From the list it was copied from, in the units as they were then: measured from one quantity to the next, what was rounded for few pieces would be wrong for many.
                $units = $order->lines->mapWithKeys(fn (FactoryOrderLine $l) => [(string) $l->item_id => [(string) $l->unit_id => Num::parse((string) $l->factor, Num::FACTOR)]])->all();
                $b = Business::query()->findOrFail($order->business_id);
                $list = collect($order->bom_id === null || $units === [] ? [] : Boms::scaled($b, Boms::find($b, (string) $order->bom_id), $qty, $units))->keyBy(fn (array $l) => (string) $l['item']->getKey());

                foreach ($order->lines as $l) {
                    $new = $list[(string) $l->item_id] ?? ['qty' => max(1, Num::mulDiv(Num::parse((string) $l->qty, Num::QTY), $qty, $was)), 'base' => max(1, Num::mulDiv($l->base(), $qty, $was))];
                    $l->forceFill(['qty' => Num::format($new['qty'], Num::QTY), 'qty_base' => Num::format($new['base'], Num::QTY)])->save();
                }
            }

            $changed === [] || Audit::record('commerce.factory.order.updated', $order, summary: (string) __('factory_orders.audit.updated', ['code' => $order->operation->code], 'bn'), meta: ['fields' => $changed], business: (string) $order->business_id);

            return $order;
        });
    }

    /** The list of materials in use now takes the place of the one that was copied. @throws FactoryException closed, no_bom */
    public static function takeList(FactoryOrder $given): FactoryOrder
    {
        return DB::transaction(function () use ($given) {
            $order = self::lock($given);
            $order->isOpen() || throw self::no('closed');
            self::copyList(Business::query()->findOrFail($order->business_id), $order) || throw self::no('no_bom');
            Audit::record('commerce.factory.order.updated', $order, summary: (string) __('factory_orders.audit.updated', ['code' => $order->operation->code], 'bn'), meta: ['fields' => ['materials']], business: (string) $order->business_id);

            return $order;
        });
    }

    /** No more is made for it. With less than was planned a word why is needed. @throws FactoryException not_going, less */
    public static function finish(FactoryOrder $given, ?string $reason): FactoryOrder
    {
        return DB::transaction(function () use ($given, $reason) {
            $order = self::lock($given);
            $order->state === FactoryOrder::GOING || throw self::no('not_going');
            $reason = self::word($reason);
            self::made($order)['good'] < $order->milli() && $reason === null && throw self::no('less', [], 'reason');
            self::to($order, FactoryOrder::DONE, $reason);

            return $order;
        });
    }

    /** Closed or called off too early: it goes on. @throws FactoryException open */
    public static function reopen(FactoryOrder $given): FactoryOrder
    {
        return DB::transaction(function () use ($given) {
            $order = self::lock($given);
            $order->isOpen() && throw self::no('open');
            self::to($order, self::runs($order)->exists() ? FactoryOrder::GOING : FactoryOrder::PLANNED, null);

            return $order;
        });
    }

    /** It will not be made. Only while nothing was. @throws FactoryException closed, was_made, why */
    public static function cancel(FactoryOrder $given, ?string $reason): FactoryOrder
    {
        return DB::transaction(function () use ($given, $reason) {
            $order = self::lock($given);
            $order->isOpen() || throw self::no('closed');
            self::runs($order)->exists() && throw self::no('was_made');
            self::to($order, FactoryOrder::CANCELLED, self::word($reason) ?? throw self::no('why', [], 'reason'));

            return $order;
        });
    }

    /**
     * For FactoryRuns, under its lock: after a run was written or taken back
     * the state says whether something stands. A closed order that loses a run
     * goes on: what it was closed with is not true any more.
     */
    public static function settle(FactoryOrder $order, ?string $day = null): void
    {
        $to = self::runs($order)->exists() ? FactoryOrder::GOING : FactoryOrder::PLANNED;
        $order->state === $to || self::to($order, $to, null, $day);
    }

    /** The business before the order: every voucher takes them in this order. */
    public static function lock(FactoryOrder $order): FactoryOrder
    {
        Business::query()->whereKey($order->business_id)->lockForUpdate()->first();

        return FactoryOrder::query()->withoutGlobalScope('business')->with(['operation', 'item.baseUnit', 'lines.item.baseUnit', 'lines.unit'])->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @return Builder<FactoryOrder> */
    public static function query(Business $b): Builder
    {
        return FactoryOrder::query()->withoutGlobalScope('business')->where('factory_orders.business_id', $b->getKey());
    }

    /** Orders whose day is over and that are still open. @return Builder<FactoryOrder> */
    public static function late(Business $b, string $today): Builder
    {
        return self::query($b)->whereIn('state', FactoryOrder::OPEN)->where('ready_on', '<', $today);
    }

    /** One of this factory, or 404. */
    public static function find(Business $b, string $id): FactoryOrder
    {
        abort_unless(Str::isUuid($id), 404);

        return self::query($b)->with(['item.baseUnit', 'item.packUnit', 'operation', 'lines.item.baseUnit', 'lines.item.packUnit', 'lines.item.stockCost', 'lines.unit', 'runs.creator', 'creator', 'bom'])->findOrFail($id);
    }

    /** Runs that stand. @return Builder<FactoryRun> */
    public static function runs(FactoryOrder $order): Builder
    {
        return FactoryRun::query()->withoutGlobalScope('business')->where('order_id', $order->getKey())->where('state', FactoryRun::DONE);
    }

    /** Good and spoilt so far, thousandths. @return array{good: int, spoilt: int} */
    public static function made(FactoryOrder $order): array
    {
        return self::madeOf([(string) $order->getKey()])[(string) $order->getKey()] ?? ['good' => 0, 'spoilt' => 0];
    }

    /** The same for many orders at once. @param list<string> $ids @return array<string, array{good: int, spoilt: int}> */
    public static function madeOf(array $ids): array
    {
        return DB::table('factory_runs')->whereIn('order_id', $ids)->where('state', FactoryRun::DONE)->groupBy('order_id')->selectRaw('order_id, sum(good) as good, sum(spoilt) as spoilt')->get()
            ->mapWithKeys(fn ($r) => [(string) $r->order_id => ['good' => Num::parse((string) $r->good, Num::QTY), 'spoilt' => Num::parse((string) $r->spoilt, Num::QTY)]])->all();
    }

    /**
     * Its materials for so many pieces, each in the unit of the list.
     *
     * @return list<array{item: Item, unit_id: string, unit: string, factor: int, qty: string, base: int, words: ?string}> qty as typed, base in thousandths of the item's own unit
     */
    public static function materials(FactoryOrder $order, int $pieces): array
    {
        $all = $order->milli();

        return $order->lines->map(fn (FactoryOrderLine $l) => [
            'item' => $l->item, 'unit_id' => (string) $l->unit_id, 'unit' => Boms::unitName($l->unit), 'factor' => Num::parse((string) $l->factor, Num::FACTOR), 'words' => $l->words,
            'qty' => Num::format(max(1, Num::mulDiv(Num::parse((string) $l->qty, Num::QTY), $pieces, $all)), Num::QTY), 'base' => max(1, Num::mulDiv($l->base(), $pieces, $all)),
        ])->values()->all();
    }

    /** The owner deletes the account: words of the closed factories go, the figures stay in the books. */
    public static function forget(string $userId): void
    {
        $mine = fn () => DB::table('businesses')->where('owner_id', $userId)->select('id');
        DB::table('factory_orders')->whereIn('business_id', $mine())->update(['for_whom' => null, 'note' => null, 'reason' => null, 'updated_at' => now()]);
        DB::table('factory_order_lines')->whereIn('business_id', $mine())->update(['words' => null]);
        DB::table('factory_runs')->whereIn('business_id', $mine())->update(['note' => null, 'undo_reason' => null, 'updated_at' => now()]);
    }

    /** By the piece only whole ones. @throws FactoryException qty, whole */
    public static function qty(Item $item, int $milli, string $field = 'qty'): int
    {
        $milli > 0 || throw self::no('qty', ['name' => $item->name], $field);
        self::whole($item, $milli, $field);

        return $milli;
    }

    /** @throws FactoryException whole */
    public static function whole(Item $item, int $milli, string $field): void
    {
        $item->baseUnit?->key === 'piece' && $milli % 1000 !== 0 && throw self::no('whole', ['name' => $item->name], $field);
    }

    /** @param array<string, mixed> $values */
    public static function no(string $reason, array $values = [], string $field = 'form'): FactoryException
    {
        return new FactoryException($reason, $values, $field, 'factory_orders');
    }

    // ------------------------------------------------------------------ steps

    /** The list in use, for the whole order. False when the good has none. */
    private static function copyList(Business $b, FactoryOrder $order): bool
    {
        $bom = Boms::current($b, (string) $order->item_id);

        if ($bom === null) {
            return false;
        }

        FactoryOrderLine::query()->withoutGlobalScope('business')->where('order_id', $order->getKey())->delete();

        foreach (Boms::scaled($b, $bom, $order->milli()) as $i => $l) {
            (new FactoryOrderLine)->forceFill([
                'business_id' => $order->business_id, 'order_id' => $order->getKey(), 'item_id' => $l['item']->getKey(), 'sort' => $i, 'qty' => Num::format($l['qty'], Num::QTY), 'unit_id' => $l['unit_id'], 'factor' => Num::format($l['factor'], Num::FACTOR),
                'qty_base' => Num::format($l['base'], Num::QTY), 'words' => $l['words'],
            ])->save();
        }

        $order->forceFill(['bom_id' => $bom->getKey()])->save();
        $order->unsetRelation('lines');

        return true;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> @throws FactoryException ready_before */
    private static function words(array $data): array
    {
        $ready = blank($data['ready_on'] ?? null) ? null : (string) $data['ready_on'];
        $ready !== null && $ready < (string) $data['start_on'] && throw self::no('ready_before', [], 'ready_on');
        $word = fn (string $k, int $most) => blank($data[$k] ?? null) ? null : mb_substr(trim((string) $data[$k]), 0, $most);

        return ['start_on' => $data['start_on'], 'ready_on' => $ready, 'for_whom' => $word('for_whom', 120), 'note' => $word('note', 1000)];
    }

    private static function word(?string $reason): ?string
    {
        $reason = mb_substr(trim((string) $reason), 0, 300);

        return mb_strlen($reason) >= 3 ? $reason : null;
    }

    private static function to(FactoryOrder $order, string $state, ?string $reason, ?string $day = null): void
    {
        $closed = ! in_array($state, FactoryOrder::OPEN, true);
        $from = $order->state;
        $order->forceFill(['state' => $state, 'reason' => $reason, 'closed_on' => $closed ? now('Asia/Dhaka')->toDateString() : null])->save();
        $order->operation->status === FactoryOrder::OPERATION[$state] || Operations::transition($order->operation, FactoryOrder::OPERATION[$state], $day, $reason, true);
        $from === FactoryOrder::PLANNED && $state === FactoryOrder::GOING || Audit::record('commerce.factory.order.'.$state, $order, summary: (string) __('factory_orders.audit.'.$state, ['code' => $order->operation->code], 'bn'), business: (string) $order->business_id);
    }
}
