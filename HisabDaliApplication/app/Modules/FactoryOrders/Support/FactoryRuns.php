<?php

namespace App\Modules\FactoryOrders\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FactoryBoms\Support\Boms;
use App\Modules\FactoryGoods\Support\FactoryException;
use App\Modules\FactoryGoods\Support\FactorySettings;
use App\Modules\FactoryOrders\Models\FactoryOrder;
use App\Modules\FactoryOrders\Models\FactoryRun;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\StockSettings;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Support\RunMakers;
use App\Modules\WorkWages\Support\Shared;
use App\Modules\WorkWages\Support\WageException;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M70.02 The only writer of factory_runs and factory_run_wastes: "কত তৈরি
 * হলো" for a production order.
 *
 *  - With good pieces one voucher (factory_run, FN) takes the materials out of
 *    the store and puts in what was made. That is worth exactly what went in:
 *    the good pieces carry the spoilt ones. Something of worth left over comes
 *    in as a second good at the worth that was typed, never more than went in,
 *    and what was made carries the rest.
 *  - Without one good piece nothing can carry the materials: they go to waste
 *    by papers of the stock (damage, 5230).
 *  - Not enough of a material: refused, unless the business lets its stock go
 *    below zero (the common rule of the stock).
 *  - Locks: the business (as every voucher does), the order, then the stock in
 *    the order of StockService.
 *
 * Added by hand (batch 41).
 */
final class FactoryRuns
{
    /**
     * One run. $data: form_key (uuid), day, good and spoilt (thousandths),
     * spoilt_reason, lines (null: by the order for good and spoilt together;
     * else rows of item_id, qty as typed, unit_id), store_out_id, store_in_id
     * (null: the main store), leftover (null or item_id, qty in thousandths,
     * paisa), note, people (rows of id, step, share: who made it). The same form_key once more gives the run that is there.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FactoryException closed, nothing, whole, reason, day_ahead, no_materials, short, store, leftover_*; those of Boms, Stock and Vouchers
     */
    public static function write(FactoryOrder $given, array $data, ?string $userId): FactoryRun
    {
        return DB::transaction(function () use ($given, $data, $userId) {
            $order = Orders::lock($given);
            $again = FactoryRun::query()->withoutGlobalScope('business')->where('business_id', $order->business_id)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $order->isOpen() || throw Orders::no('closed');
            $b = Business::query()->findOrFail($order->business_id);
            [$good, $spoilt] = [(int) $data['good'], (int) ($data['spoilt'] ?? 0)];
            $good < 0 || $spoilt < 0 || $good + $spoilt <= 0 ? throw Orders::no('nothing', [], 'good') : null;
            Orders::whole($order->item, $good, 'good');
            Orders::whole($order->item, $spoilt, 'spoilt');
            $why = $spoilt > 0 ? ($data['spoilt_reason'] ?? null) : null;
            $spoilt > 0 && ! in_array($why, FactoryRun::REASONS, true) && throw Orders::no('reason', [], 'spoilt_reason');
            (string) $data['day'] > FactorySettings::today() && throw Orders::no('day_ahead', [], 'day');
            $lines = ($data['lines'] ?? null) === null ? Orders::materials($order, $good + $spoilt) : array_values(Boms::resolve($b, (array) $data['lines'], (string) $order->item_id));
            $lines === [] && throw Orders::no('no_materials', ['name' => $order->item->name], 'lines');
            $from = self::store($b, $data['store_out_id'] ?? null, 'store_out_id');
            $into = self::store($b, $data['store_in_id'] ?? null, 'store_in_id');
            $left = self::leftover($b, $order, $lines, $good, $data['leftover'] ?? null);
            self::enough($b, $order, $lines, $from, $into, $left);

            $run = new FactoryRun;
            $run->forceFill([
                'business_id' => $b->getKey(), 'order_id' => $order->getKey(), 'item_id' => $order->item_id, 'day' => $data['day'], 'good' => Num::format($good, Num::QTY), 'spoilt' => Num::format($spoilt, Num::QTY), 'spoilt_reason' => $why,
                'state' => FactoryRun::DONE, 'note' => blank($data['note'] ?? null) ? null : mb_substr(trim((string) $data['note']), 0, 200), 'form_key' => $data['form_key'], 'created_by' => $userId,
            ])->save();
            // The first one starts the order; its voucher wants an operation that is open.
            Orders::settle($order, (string) $data['day']);

            if ($good > 0) {
                $run->forceFill(['voucher_id' => self::voucher($b, $order, $run, $lines, $from, $into, $left, $userId)->getKey()])->save();
            } else {
                self::waste($b, $order, $run, $lines, $from, $userId);
            }

            // M70.03 (batch 42): who made it.
            self::wages(fn () => ($rows = Shared::rows($data['people'] ?? null)) === [] || RunMakers::write($run, $rows, (string) $userId));
            Audit::record('commerce.factory.order.made', $run->setRelation('order', $order), summary: (string) __('factory_orders.audit.made', ['code' => $order->operation->code, 'good' => Display::quantity($run->good), 'spoilt' => Display::quantity($run->spoilt)], 'bn'), business: $b);

            return $run;
        });
    }

    /** Written wrongly: the materials go back into the store and what was made goes out again. @throws FactoryException undone; and those of Stock and Vouchers */
    public static function undo(FactoryRun $given, string $reason, ?string $userId): FactoryRun
    {
        return DB::transaction(function () use ($given, $reason, $userId) {
            $run = self::lock($given);
            $run->isDone() || throw Orders::no('undone', [], 'reason');
            // First the mark: then RunKeeper and entryUndone have nothing left to do.
            self::cross($run, $reason, $userId);

            if ($run->voucher !== null) {
                $run->voucher->isPosted() && Vouchers::reverse($run->voucher, $reason, $userId);
            } else {
                self::reverseWastes($run, $reason, $userId);
            }

            return $run;
        });
    }

    /** The voucher was reversed on the general page: its run follows. */
    public static function voucherGone(Voucher $voucher): void
    {
        $run = FactoryRun::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', FactoryRun::DONE)->first();
        $run && self::cross(self::lock($run), (string) $voucher->reversal_reason, $voucher->reversed_by === null ? null : (string) $voucher->reversed_by);
    }

    /** For Stock\Support\Adjustments::reverse: a paper of waste is taken back on the pages of the stock; the locks in our order first. */
    public static function entryAsked(string $entryId): void
    {
        $run = self::ofEntry($entryId);
        $run && self::lock($run);
    }

    /** And afterwards: the run and its other papers follow, all or none. */
    public static function entryUndone(StockEntry $entry, string $reason, ?string $userId): void
    {
        $run = self::ofEntry((string) $entry->getKey());

        if ($run !== null && $run->isDone()) {
            $run = self::lock($run);
            self::cross($run, $reason, $userId);
            self::reverseWastes($run, $reason, $userId);
        }
    }

    /** The business, the order, the run. */
    public static function lock(FactoryRun $run): FactoryRun
    {
        $order = Orders::lock($run->order()->firstOrFail());

        return FactoryRun::query()->withoutGlobalScope('business')->with(['voucher', 'item'])->whereKey($run->getKey())->lockForUpdate()->firstOrFail()->setRelation('order', $order);
    }

    /**
     * Materials that are not enough, one line of words for each.
     *
     * @param  list<array{item: Item, base: int}>  $lines
     * @param  array<string, int>  $have  thousandths by item id
     * @return array<string, string> by item id
     */
    public static function short(Business $b, array $lines, array $have): array
    {
        $out = [];

        foreach ($lines as $l) {
            $id = (string) $l['item']->getKey();
            $l['base'] > ($have[$id] ?? 0) && $out[$id] = (string) __('factory_orders.short_line', ['item' => $l['item']->name, 'need' => StockQty::text($l['item'], Num::format($l['base'], Num::QTY), $b), 'have' => StockQty::text($l['item'], Num::format(max(0, $have[$id] ?? 0), Num::QTY), $b)]);
        }

        return $out;
    }

    // ------------------------------------------------------------------ steps

    /** @param list<array<string, mixed>> $lines @param array{item: Item, qty: int, paisa: int}|null $left */
    private static function enough(Business $b, FactoryOrder $order, array $lines, StockLocation $from, StockLocation $into, ?array $left): void
    {
        StockAccounts::ensureBooks($b);
        $pairs = array_map(fn (array $l) => [(string) $l['item']->getKey(), (string) $from->getKey()], $lines);
        $pairs[] = [(string) $order->item_id, (string) $into->getKey()];
        $left !== null && $pairs[] = [(string) $left['item']->getKey(), (string) $into->getKey()];
        $held = StockService::lockBalances($b, $pairs);

        if (StockSettings::allowsNegative($b)) {
            return;
        }

        $have = [];

        foreach ($lines as $l) {
            $have[(string) $l['item']->getKey()] = $held[$l['item']->getKey().'|'.$from->getKey()] ?? 0;
        }

        // All that is missing at once, not only the first material the stock stumbles on.
        $short = self::short($b, $lines, $have);
        $short === [] || throw Orders::no('short', ['list' => implode('; ', $short), 'names' => implode(', ', array_map(fn (array $l) => (string) $l['item']->name, array_filter($lines, fn (array $l) => isset($short[(string) $l['item']->getKey()]))))], 'good');
    }

    /** @param list<array<string, mixed>> $lines @param array{item: Item, qty: int, paisa: int}|null $left */
    private static function voucher(Business $b, FactoryOrder $order, FactoryRun $run, array $lines, StockLocation $from, StockLocation $into, ?array $left, ?string $userId): Voucher
    {
        $costs = OutCosts::preview($b, array_map(fn (array $l) => ['item_id' => (string) $l['item']->getKey(), 'qty_base' => $l['base']], $lines));
        // What was made carries all that went in but the worth of what is left over.
        $rest = array_sum($costs) - ($left['paisa'] ?? 0);
        $rest < 0 && throw Orders::no('leftover_more', [], 'leftover.taka');
        $line = fn (Item $item, StockLocation $store, string $typed, string $unit, int $factor, int $base, int $paisa, array $meta) => [
            'line_kind' => VoucherLine::ITEM, 'item_id' => (string) $item->getKey(), 'stock_location_id' => (string) $store->getKey(), 'description' => mb_substr((string) $item->name, 0, 200), 'qty' => $typed, 'unit_id' => $unit, 'factor' => Num::format($factor, Num::FACTOR),
            'qty_base' => Num::format($base, Num::QTY), 'amount_paisa' => $paisa, 'rate_paisa' => OutCosts::rate($paisa, Num::parse($typed, Num::QTY)), 'meta' => $meta,
        ];
        $made = fn (Item $item, int $qty, int $paisa, array $meta) => $line($item, $into, Num::format($qty, Num::QTY), (string) $item->base_unit_id, 1000000, $qty, $paisa, ['side' => FactoryRunType::IN] + $meta);

        return Vouchers::create($b, 'factory_run', ['voucher_date' => $run->day->toDateString(), 'operation_id' => $order->operation_id, 'notes' => $run->note, 'meta' => ['factory_run_id' => (string) $run->getKey()]], [
            ...array_map(fn (array $l, int $cost) => $line($l['item'], $from, $l['qty'], $l['unit_id'], $l['factor'], $l['base'], $cost, ['side' => FactoryRunType::OUT]), $lines, $costs),
            $made($order->item, $run->goodMilli(), $rest, []),
            ...($left === null ? [] : [$made($left['item'], $left['qty'], $left['paisa'], ['left' => true])]),
        ], $userId);
    }

    /** Nothing good came out: every material goes to waste, with one paper each. @param list<array<string, mixed>> $lines */
    private static function waste(Business $b, FactoryOrder $order, FactoryRun $run, array $lines, StockLocation $from, ?string $userId): void
    {
        $reason = (string) __('factory_orders.waste_words', ['code' => $order->operation->code, 'reason' => __('factory_orders.reasons.'.$run->spoilt_reason)]);

        foreach ($lines as $l) {
            // In the item's own unit: the quantity that was looked at above, to the last thousandth.
            $entry = Adjustments::create($b, 'damage', ['item_id' => (string) $l['item']->getKey(), 'store_id' => (string) $from->getKey(), 'qty' => Num::format($l['base'], Num::QTY), 'unit_id' => (string) $l['item']->base_unit_id, 'date' => $run->day->toDateString(), 'reason' => $reason], userId: $userId);
            DB::table('factory_run_wastes')->insert(['id' => (string) Str::uuid7(), 'business_id' => $b->getKey(), 'run_id' => $run->getKey(), 'stock_entry_id' => $entry->getKey()]);
        }
    }

    private static function reverseWastes(FactoryRun $run, string $reason, ?string $userId): void
    {
        foreach ($run->wastes()->orderBy('stock_entries.id')->get() as $entry) {
            $entry->isReversed() || Adjustments::reverse($entry, $reason, userId: $userId);
        }
    }

    /**
     * Something of worth that is left over: another good than the one made and
     * than the materials, with a worth that is typed.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array{item: Item, qty: int, paisa: int}|null
     */
    private static function leftover(Business $b, FactoryOrder $order, array $lines, int $good, mixed $given): ?array
    {
        if (! is_array($given) || blank($given['item_id'] ?? null)) {
            return null;
        }

        $good > 0 || throw Orders::no('leftover_alone', [], 'leftover.item_id');
        $item = Str::isUuid((string) $given['item_id']) ? Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')->with('baseUnit')->find($given['item_id']) : null;
        $item === null && throw Orders::no('leftover_item', [], 'leftover.item_id');
        $id = (string) $item->getKey();
        $id === (string) $order->item_id || in_array($id, array_map(fn (array $l) => (string) $l['item']->getKey(), $lines), true) ? throw Orders::no('leftover_same', ['name' => $item->name], 'leftover.item_id') : null;
        (int) ($given['qty'] ?? 0) > 0 || throw Orders::no('leftover_qty', [], 'leftover.qty');
        Orders::whole($item, (int) $given['qty'], 'leftover.qty');
        (int) ($given['paisa'] ?? 0) > 0 || throw Orders::no('leftover_taka', [], 'leftover.taka');

        return ['item' => $item, 'qty' => (int) $given['qty'], 'paisa' => (int) $given['paisa']];
    }

    private static function store(Business $b, mixed $id, string $field): StockLocation
    {
        if (blank($id)) {
            return Stores::ensureDefault($b);
        }

        return (Str::isUuid((string) $id) ? StockLocation::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->active()->find($id) : null) ?? throw Orders::no('store', [], $field);
    }

    private static function ofEntry(string $entryId): ?FactoryRun
    {
        $runId = DB::table('factory_run_wastes')->where('stock_entry_id', $entryId)->value('run_id');

        return $runId === null ? null : FactoryRun::query()->withoutGlobalScope('business')->find($runId);
    }

    /** $run as lock() gives it. */
    private static function cross(FactoryRun $run, string $reason, ?string $userId): void
    {
        // M70.03 (batch 42): the work of who made it counts no more; refused while its wage is reckoned.
        self::wages(fn () => RunMakers::gone($run));
        $run->forceFill(['state' => FactoryRun::UNDONE, 'undo_reason' => mb_substr($reason, 0, 300), 'undone_at' => now(), 'undone_by' => $userId])->save();
        Orders::settle($run->order);
        Audit::record('commerce.factory.order.unmade', $run, summary: (string) __('factory_orders.audit.unmade', ['code' => $run->order->operation->code, 'reason' => $reason], 'bn'), business: (string) $run->business_id);
    }

    /** What the wages refuse is told like what a voucher refuses. @throws VoucherException */
    private static function wages(\Closure $do): void
    {
        try {
            $do();
        } catch (WageException $e) {
            throw new VoucherException('work_wage_'.$e->reason, $e->userMessage());
        }
    }
}
