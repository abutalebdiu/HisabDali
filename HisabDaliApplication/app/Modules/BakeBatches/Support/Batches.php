<?php

namespace App\Modules\BakeBatches\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BakeBatches\Models\BakeBatch;
use App\Modules\BakeGoods\Support\BakeBook;
use App\Modules\BakeGoods\Support\BakeException;
use App\Modules\BakeGoods\Support\BakeSettings;
use App\Modules\BakeRecipes\Support\Recipes;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\StockSettings;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M67.02 The only writer of bake_batches. One good made on a day is one row
 * and one voucher (bake_run, AU) that takes the materials out of the store and
 * puts in what was made, both in one go. What was made is worth exactly what
 * went into it; wages, gas and electricity stay costs of their own.
 *
 *  - Materials come from the recipe in use or as they were typed; without any
 *    a batch is refused, because it would cost nothing in the books.
 *  - Not enough of a material: refused, unless the business lets its stock go
 *    below zero (the common rule of the stock).
 *  - Locks: the batches of the shop, the business (as every voucher does), then
 *    the stock in the order of StockService.
 *
 * Added by hand (batch 40).
 */
final class Batches
{
    /**
     * One batch. $data: form_key (uuid), item_id (a made good), day, qty
     * (thousandths of the unit of the good, int), lines (null: by the recipe
     * in use; else rows of item_id, qty as typed, unit_id), store_id (null:
     * the main store), maker_party_id (one of BakerWages\Support\Makers, or
     * null), note. The same form_key and item once more gives the batch that is
     * there already.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws BakeException good, qty, day_ahead, no_materials, short, store, maker; those of Recipes, Stock and Vouchers
     */
    public static function write(Business $b, array $data, ?string $userId): BakeBatch
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            self::numbers($b);
            $again = self::query($b)->where('form_key', $data['form_key'])->where('item_id', $data['item_id'])->first();

            if ($again !== null) {
                return $again;
            }

            $good = BakeBook::needMade($b, $data['item_id']);
            $qty = (int) $data['qty'];
            $qty > 0 || throw new BakeException('qty', ['name' => $good->item->name], 'qty', 'bake_batches');
            (string) $data['day'] > BakeSettings::today() && throw new BakeException('day_ahead', [], 'day', 'bake_batches');
            $recipe = Recipes::current($b, (string) $good->item_id);
            $lines = ($data['lines'] ?? null) === null
                ? ($recipe === null ? [] : array_map(fn (array $l) => ['qty' => Num::format($l['qty'], Num::QTY)] + $l, Recipes::scaled($b, $recipe, $qty)))
                : array_values(Recipes::resolve($b, (array) $data['lines'], (string) $good->item_id));
            $lines === [] && throw new BakeException('no_materials', ['name' => $good->item->name], 'lines', 'bake_batches');
            $store = self::store($b, $data['store_id'] ?? null);
            $batch = new BakeBatch;
            $batch->forceFill([
                'business_id' => $b->getKey(), 'item_id' => $good->item_id, 'recipe_id' => $recipe?->getKey(), 'day' => $data['day'], 'qty' => Num::format($qty, Num::QTY), 'maker_party_id' => self::maker($b, $data['maker_party_id'] ?? null),
                'state' => BakeBatch::DONE, 'note' => blank($data['note'] ?? null) ? null : mb_substr(trim((string) $data['note']), 0, 200), 'form_key' => $data['form_key'], 'created_by' => $userId,
            ])->save();
            $voucher = self::voucher($b, $batch, $good->item, $qty, $lines, $store, $userId);
            $batch->forceFill(['voucher_id' => $voucher->getKey()])->save();
            Audit::record('commerce.bakery.batch.done', $batch->setRelation('item', $good->item), summary: (string) __('bake_batches.audit.done', ['name' => $good->item->name, 'qty' => Display::quantity(Num::format($qty, Num::QTY)), 'number' => $voucher->number], 'bn'), business: $b);

            return $batch->setRelation('voucher', $voucher);
        });
    }

    /**
     * Many goods of one morning, all or none. $rows by item id: qty
     * (thousandths), lines (null: by the recipe), maker_party_id.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $all  form_key, day, store_id, note, maker_party_id for all
     * @return list<BakeBatch>
     *
     * @throws BakeException nothing, and those of write(), at rows.<item id>
     */
    public static function writeMany(Business $b, array $rows, array $all, ?string $userId): array
    {
        $rows === [] && throw new BakeException('nothing', [], 'rows', 'bake_batches');

        return DB::transaction(function () use ($b, $rows, $all, $userId) {
            $out = [];

            foreach ($rows as $itemId => $row) {
                try {
                    $out[] = self::write($b, array_filter($row, fn ($v) => $v !== null) + ['item_id' => (string) $itemId] + $all, $userId);
                } catch (BakeException $e) {
                    throw $e->at('rows.'.$itemId.'.'.$e->field);
                }
            }

            return $out;
        });
    }

    /** Written wrongly: the materials go back into the store and what was made goes out again. @throws BakeException undone; and those of Stock and Vouchers */
    public static function undo(BakeBatch $given, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($given, $reason, $userId) {
            $batch = self::lock($given);
            $batch->isDone() || throw new BakeException('undone', [], 'reason', 'bake_batches');
            // First the mark: then BatchKeeper has nothing left to do.
            self::cross($batch, $reason, $userId);
            $voucher = $batch->voucher;
            $voucher !== null && $voucher->isPosted() && Vouchers::reverse($voucher, $reason, $userId);
            $given->setRawAttributes($batch->getAttributes(), true);
            $given->unsetRelations();
        });
    }

    /** The voucher was reversed on the general page: its batch follows. */
    public static function voucherGone(Voucher $voucher): void
    {
        $batch = BakeBatch::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', BakeBatch::DONE)->first();
        $batch && self::cross($batch, (string) $voucher->reversal_reason, $voucher->reversed_by === null ? null : (string) $voucher->reversed_by);
    }

    /** The business before the batch: a reckoning of wages (BakerWages) holds the business and waits for the batches it counts. */
    public static function lock(BakeBatch $batch): BakeBatch
    {
        Business::query()->whereKey($batch->business_id)->lockForUpdate()->first();

        return BakeBatch::query()->withoutGlobalScope('business')->with(['voucher', 'item'])->whereKey($batch->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @return Builder<BakeBatch> */
    public static function query(Business $b): Builder
    {
        return BakeBatch::query()->withoutGlobalScope('business')->where('bake_batches.business_id', $b->getKey());
    }

    /** One of this shop, or 404. */
    public static function find(Business $b, string $id): BakeBatch
    {
        abort_unless(Str::isUuid($id), 404);

        return self::query($b)->with(['item.baseUnit', 'item.packUnit', 'voucher.lines.item.baseUnit', 'recipe', 'maker', 'creator'])->findOrFail($id);
    }

    /** What was made on these days, thousandths by item. @return array<string, int> */
    public static function made(Business $b, string $from, string $to): array
    {
        return self::query($b)->where('state', BakeBatch::DONE)->whereBetween('day', [$from, $to])->groupBy('item_id')->selectRaw('item_id, sum(qty) as qty')->toBase()->pluck('qty', 'item_id')->map(fn ($q) => Num::parse((string) $q, Num::QTY))->all();
    }

    /** The owner deletes the account: words of the closed shops go, the figures stay in the books. */
    public static function forget(string $userId): void
    {
        DB::table('bake_batches')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->select('id'))->update(['note' => null, 'undo_reason' => null, 'updated_at' => now()]);
    }

    /**
     * Materials that are not enough, one line of words for each. $need: item
     * id => [item, base in thousandths, have in thousandths].
     *
     * @param  array<string, array{item: Item, base: int, have: int}>  $need
     * @return list<string>
     */
    public static function short(Business $b, array $need): array
    {
        return array_values(array_map(fn (array $n) => (string) __('bake_batches.short_line', ['item' => $n['item']->name, 'need' => StockQty::text($n['item'], Num::format($n['base'], Num::QTY), $b), 'have' => StockQty::text($n['item'], Num::format(max(0, $n['have']), Num::QTY), $b)]), array_filter($need, fn (array $n) => $n['base'] > $n['have'])));
    }

    // ------------------------------------------------------------------ steps

    /** One at a time for a shop: two forms sent at once, and the same form twice. */
    private static function numbers(Business $b): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['bake_batches:'.$b->getKey()]);
        // Every voucher takes the row of the business first and the stock after it. So does this, or a sale at the counter
        // in the same moment waits for it and it for the sale.
        Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
    }

    /** @param list<array{item: Item, unit_id: string, factor: int, qty: string, base: int}> $lines */
    private static function voucher(Business $b, BakeBatch $batch, Item $made, int $qty, array $lines, StockLocation $store, ?string $userId): Voucher
    {
        StockAccounts::ensureBooks($b);
        $at = (string) $store->getKey();
        $madeId = (string) $made->getKey();
        $held = StockService::lockBalances($b, array_map(fn (string $id) => [$id, $at], array_values(array_unique([$madeId, ...array_map(fn (array $l) => (string) $l['item']->getKey(), $lines)]))));
        $need = [];

        foreach ($lines as $l) {
            $need[(string) $l['item']->getKey()] = ['item' => $l['item'], 'base' => $l['base'], 'have' => $held[$l['item']->getKey().'|'.$at] ?? 0];
        }

        // All that is missing at once, not only the first material the stock stumbles on.
        $short = StockSettings::allowsNegative($b) ? [] : self::short($b, $need);
        $short === [] || throw new BakeException('short', ['name' => $made->name, 'list' => implode('; ', $short), 'names' => implode(', ', array_map(fn (array $n) => (string) $n['item']->name, array_filter($need, fn (array $n) => $n['base'] > $n['have'])))], 'qty', 'bake_batches');
        $costs = OutCosts::preview($b, array_map(fn (array $l) => ['item_id' => (string) $l['item']->getKey(), 'qty_base' => $l['base']], $lines));
        $line = fn (Item $item, string $typed, string $unit, int $factor, int $base, int $paisa, string $side) => [
            'line_kind' => VoucherLine::ITEM, 'item_id' => (string) $item->getKey(), 'stock_location_id' => $at, 'description' => mb_substr((string) $item->name, 0, 200), 'qty' => $typed, 'unit_id' => $unit, 'factor' => Num::format($factor, Num::FACTOR),
            'qty_base' => Num::format($base, Num::QTY), 'amount_paisa' => $paisa, 'rate_paisa' => OutCosts::rate($paisa, Num::parse($typed, Num::QTY)), 'meta' => ['side' => $side],
        ];

        return Vouchers::create($b, 'bake_run', ['voucher_date' => $batch->day->toDateString(), 'notes' => $batch->note, 'meta' => ['bake_batch_id' => (string) $batch->getKey()]], [
            ...array_map(fn (array $l, int $cost) => $line($l['item'], $l['qty'], $l['unit_id'], $l['factor'], $l['base'], $cost, BakeRunType::OUT), $lines, $costs),
            $line($made, Num::format($qty, Num::QTY), (string) $made->base_unit_id, 1000000, $qty, array_sum($costs), BakeRunType::IN),
        ], $userId);
    }

    /** Only one of the staff of HR; without HR nobody is written (the owner's rule of 29 Dec 2026). @throws BakeException maker */
    private static function maker(Business $b, mixed $partyId): ?string
    {
        if (blank($partyId)) {
            return null;
        }

        return isset(self::makers($b)[strtolower((string) $partyId)]) ? strtolower((string) $partyId) : throw new BakeException('maker', [], 'maker_party_id', 'bake_batches');
    }

    /** Who can be written as maker: the staff of HR (M79); empty without it. @return array<string, string> party id => name */
    public static function makers(Business $b): array
    {
        $makers = \App\Modules\BakerWages\Support\Makers::class;

        return class_exists($makers) ? $makers::options($b) : [];
    }

    private static function store(Business $b, mixed $id): StockLocation
    {
        if (blank($id)) {
            return Stores::ensureDefault($b);
        }

        return (Str::isUuid($id) ? StockLocation::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->active()->find($id) : null) ?? throw new BakeException('store', [], 'store_id', 'bake_batches');
    }

    private static function cross(BakeBatch $batch, string $reason, ?string $userId): void
    {
        $batch->forceFill(['state' => BakeBatch::UNDONE, 'undo_reason' => mb_substr($reason, 0, 300), 'undone_at' => now(), 'undone_by' => $userId])->save();
        Audit::record('commerce.bakery.batch.undone', $batch, summary: (string) __('bake_batches.audit.undone', ['name' => $batch->item?->name, 'reason' => $reason], 'bn'), business: (string) $batch->business_id);
    }
}
