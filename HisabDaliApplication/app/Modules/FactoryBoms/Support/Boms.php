<?php

namespace App\Modules\FactoryBoms\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Modules\FactoryBoms\Models\FactoryBom;
use App\Modules\FactoryBoms\Models\FactoryBomLine;
use App\Modules\FactoryGoods\Models\FactoryGood;
use App\Modules\FactoryGoods\Support\FactoryBook;
use App\Modules\FactoryGoods\Support\FactoryException;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M70.01 The only writer of factory_boms and factory_bom_lines: so much of a
 * good out of these materials, in the unit people speak in. A good has one
 * list in use; a change after an order was written by it makes a new version
 * and the old one stays to be read. A material can be a part that has a list
 * itself; a list that leads back to its own good is refused.
 *
 * The pattern of BakeRecipes\Support\Recipes (M67.01), but a class of its own:
 * parts, the percent lost on the way and words of a line would bend that one.
 *
 * A list is a secret of the factory: whoever calls this for a page checks
 * commerce.factory.bom.view first; no material and no quantity goes into a
 * notice, the audit log or a public page. Added by hand (batch 41).
 */
final class Boms
{
    private const WITH = ['lines.item.baseUnit', 'lines.item.packUnit', 'lines.item.stockCost', 'lines.unit', 'item.baseUnit', 'item.stockCost'];

    /** The list in use of an item, or null. */
    public static function current(Business $b, string $itemId): ?FactoryBom
    {
        return self::currents($b, [$itemId])->first();
    }

    /** Lists in use by item id. @param list<string>|null $itemIds @return Collection<string, FactoryBom> */
    public static function currents(Business $b, ?array $itemIds = null): Collection
    {
        return FactoryBom::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('state', FactoryBom::USED)->when($itemIds !== null, fn ($q) => $q->whereIn('item_id', $itemIds))->with(self::WITH)->get()->keyBy(fn (FactoryBom $r) => (string) $r->item_id);
    }

    /** Item ids that have a list in use: no secret, for pages of who may not read lists. @return list<string> */
    public static function have(Business $b): array
    {
        return DB::table('factory_boms')->where('business_id', $b->getKey())->where('state', FactoryBom::USED)->pluck('item_id')->map(strval(...))->all();
    }

    /** One of this factory with all it holds, or 404. */
    public static function find(Business $b, string $id): FactoryBom
    {
        abort_unless(Str::isUuid($id), 404);

        return FactoryBom::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with(self::WITH)->findOrFail($id);
    }

    /** All versions of a good, the newest first. @return Collection<int, FactoryBom> */
    public static function versions(Business $b, string $itemId): Collection
    {
        return FactoryBom::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->orderByDesc('version')->get();
    }

    /** What can stand in a list: raw materials, packing and parts made here, never the good itself. @return Collection<int, FactoryGood> */
    public static function materials(Business $b, ?string $exceptItemId = null): Collection
    {
        return FactoryBook::bought($b)->concat(FactoryBook::own($b)->where('kind', FactoryGood::PART))->reject(fn (FactoryGood $g) => (string) $g->item_id === $exceptItemId)->values();
    }

    /**
     * Writes the list of a good. $data: item_id, yield_qty (typed, in the unit
     * of the item), note, lines: by the number of the row item_id, qty
     * (typed), unit_id, loss_pct, words.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FactoryException good, no_lines, same_item, self, circle, material, unit_needed, unit, too_little
     */
    public static function save(Business $b, array $data, ?string $userId): FactoryBom
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            // One at a time for a factory: two lists written at once could lead to each other.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['factory_boms:'.$b->getKey()]);
            $good = FactoryBook::needOwn($b, $data['item_id']);
            FactoryGood::query()->withoutGlobalScope('business')->whereKey($good->getKey())->lockForUpdate()->firstOrFail();
            $lines = self::resolve($b, (array) ($data['lines'] ?? []), (string) $good->item_id);
            $lines === [] && throw new FactoryException('no_lines', [], 'lines', 'factory_boms');
            self::noCircle($b, (string) $good->item_id, $lines);
            $old = FactoryBom::query()->withoutGlobalScope('business')->where('item_id', $good->item_id)->where('state', FactoryBom::USED)->with('lines')->lockForUpdate()->first();
            $yield = Num::format(Num::parse((string) $data['yield_qty'], Num::QTY), Num::QTY);
            $note = blank($data['note'] ?? null) ? null : trim((string) $data['note']);

            if ($old !== null && self::same($old, $yield, $lines) && $old->note === $note) {
                return $old;
            }

            // Only the words changed, or no order was written by it yet: the same version is written over.
            $keep = $old !== null && (self::same($old, $yield, $lines) || ! DB::table('factory_orders')->where('bom_id', $old->getKey())->exists());
            $old !== null && ! $keep && $old->forceFill(['state' => FactoryBom::OLD])->save();
            $row = $keep ? $old : (new FactoryBom)->forceFill(['business_id' => $b->getKey(), 'item_id' => $good->item_id, 'version' => 1 + (int) DB::table('factory_boms')->where('item_id', $good->item_id)->max('version'), 'created_by' => $userId]);
            $row->forceFill(['state' => FactoryBom::USED, 'yield_qty' => $yield, 'note' => $note])->save();
            FactoryBomLine::query()->withoutGlobalScope('business')->where('bom_id', $row->getKey())->delete();

            foreach (array_values($lines) as $i => $l) {
                (new FactoryBomLine)->forceFill(['business_id' => $b->getKey(), 'bom_id' => $row->getKey(), 'item_id' => $l['item']->getKey(), 'sort' => $i, 'qty' => $l['qty'], 'unit_id' => $l['unit_id'], 'loss_pct' => $l['loss_pct'], 'words' => $l['words']])->save();
            }

            // The name of the good only: what is in it is nobody's business.
            Audit::record('commerce.factory.bom.saved', $row, summary: (string) __('factory_boms.audit.saved', ['name' => $good->item->name, 'version' => $row->version], 'bn'), meta: ['version' => $row->version], business: $b);

            return self::find($b, (string) $row->getKey());
        });
    }

    /** The same list for another good that has none yet. @throws FactoryException has_one; and those of save() */
    public static function copy(Business $b, FactoryBom $from, mixed $itemId, ?string $userId): FactoryBom
    {
        return DB::transaction(function () use ($b, $from, $itemId, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['factory_boms:'.$b->getKey()]);
            $good = FactoryBook::needOwn($b, $itemId, 'to_item_id');
            self::current($b, (string) $good->item_id) === null || throw new FactoryException('has_one', ['name' => $good->item->name], 'to_item_id', 'factory_boms');

            try {
                return self::save($b, ['item_id' => (string) $good->item_id, 'yield_qty' => (string) $from->yield_qty, 'note' => $from->note, 'lines' => self::rows($from)], $userId);
            } catch (FactoryException $e) {
                throw new FactoryException($e->reason, $e->values, 'to_item_id', $e->words);
            }
        });
    }

    /** The lines of a list as a form or save() has them. @return list<array{item_id: string, qty: string, unit_id: string, loss_pct: ?string, words: ?string}> */
    public static function rows(FactoryBom $bom): array
    {
        return $bom->lines->map(fn (FactoryBomLine $l) => ['item_id' => (string) $l->item_id, 'qty' => (string) $l->qty, 'unit_id' => (string) $l->unit_id, 'loss_pct' => $l->loss_pct === null ? null : (string) $l->loss_pct, 'words' => $l->words])->values()->all();
    }

    /** In use no more: orders ask what is needed, the old list stays to be read. */
    public static function stop(FactoryBom $row): void
    {
        DB::transaction(function () use ($row) {
            $row = FactoryBom::query()->withoutGlobalScope('business')->with('item')->whereKey($row->getKey())->lockForUpdate()->firstOrFail();

            if ($row->isUsed()) {
                $row->forceFill(['state' => FactoryBom::OLD])->save();
                Audit::record('commerce.factory.bom.stopped', $row, summary: (string) __('factory_boms.audit.stopped', ['name' => $row->item->name], 'bn'), business: (string) $row->business_id);
            }
        });
    }

    /** The owner deletes the account: how things are made was his secret, the words go. */
    public static function forget(string $userId): void
    {
        $mine = fn () => DB::table('businesses')->where('owner_id', $userId)->select('id');
        DB::table('factory_boms')->whereIn('business_id', $mine())->update(['note' => null, 'updated_at' => now()]);
        DB::table('factory_bom_lines')->whereIn('business_id', $mine())->update(['words' => null]);
    }

    /** Factors of all units of the materials of these lists, in one look. @param iterable<FactoryBom> $boms @return array<string, array<string, int>> item id => unit id => millionths */
    public static function factors(Business $b, iterable $boms): array
    {
        $items = collect($boms)->flatMap(fn (FactoryBom $r) => $r->lines->map(fn (FactoryBomLine $l) => $l->item))->unique(fn (Item $i) => (string) $i->getKey());

        return array_map(fn (array $u) => array_map(fn (array $o) => $o['factor'], $u['options']), ItemUnits::forMany($items, $b));
    }

    /**
     * The materials for so much of the good, each in the unit of the list and
     * with what is lost on the way.
     *
     * @param  int  $make  thousandths of the unit of the good
     * @param  array<string, array<string, int>>|null  $factors  factors() of many lists, looked up once
     * @return list<array{item: Item, unit_id: string, unit: string, factor: int, qty: int, base: int, loss_pct: ?string, words: ?string}> qty in thousandths of that unit, base in thousandths of the item's own
     */
    public static function scaled(Business $b, FactoryBom $bom, int $make, ?array $factors = null): array
    {
        $factors ??= self::factors($b, [$bom]);
        $yield = Num::parse((string) $bom->yield_qty, Num::QTY);
        $out = [];

        foreach ($bom->lines as $l) {
            // Its unit was taken away since: written again, not guessed.
            $factor = $factors[(string) $l->item_id][(string) $l->unit_id] ?? throw new FactoryException('unit_gone', ['item' => $l->item->name], 'form', 'factory_boms');
            // 5 percent lost on 100 kilos: 105 are taken.
            $loss = 10000 + ($l->loss_pct === null ? 0 : Num::parse((string) $l->loss_pct, 2));
            $qty = Num::parse((string) $l->qty, Num::QTY);
            // First to millionths of the item's own unit, then to so much of the good: a pinch does not become nothing.
            $base = Num::mulDiv(Num::mulDiv(Num::mulDiv($qty, $factor, 1000), $loss, 10000), $make, $yield * 1000);
            $out[] = ['item' => $l->item, 'unit_id' => (string) $l->unit_id, 'unit' => self::unitName($l->unit), 'factor' => $factor, 'qty' => max(1, Num::mulDiv(Num::mulDiv($qty * 1000, $loss, 10000), $make, $yield * 1000)), 'base' => max(1, $base), 'loss_pct' => $l->loss_pct === null ? null : (string) $l->loss_pct, 'words' => $l->words];
        }

        return $out;
    }

    /**
     * What the materials cost today at the average cost, with one step into
     * parts, and how much can be made with what is there.
     *
     * A part that was never made has no cost of its own yet: then the cost of
     * its own list stands for it (one step, no deeper).
     *
     * @param  array<string, array<string, int>>|null  $factors
     * @param  Collection<string, FactoryBom>|null  $all  lists in use by item id
     * @return array{paisa: int, unit_paisa: int, unpriced: list<string>, most: int, first: ?Item, lines: array<string, array{paisa: ?int, by_list: bool, parts: list<array<string, mixed>>}>} paisa for the whole yield, unit_paisa for one unit of the good, unpriced: materials without a cost yet, most in thousandths, first: what runs out first, lines by item id: its cost and, for a part, what it is made of
     */
    public static function figures(Business $b, FactoryBom $bom, ?array $factors = null, ?Collection $all = null): array
    {
        $yield = Num::parse((string) $bom->yield_qty, Num::QTY);
        $scaled = self::scaled($b, $bom, $yield, $factors);
        $all ??= self::currents($b, array_map(fn (array $l) => (string) $l['item']->getKey(), $scaled));
        $sum = 0;
        $unpriced = $lines = [];
        $most = $first = null;

        foreach ($scaled as $l) {
            $id = (string) $l['item']->getKey();
            $paisa = self::cost($l['item'], $l['base']);
            $parts = [];
            $byList = false;

            if (isset($all[$id])) {
                $parts = self::scaled($b, $all[$id], $l['base'], $factors !== null && self::covers($factors, $all[$id]) ? $factors : null);

                if ($paisa === null) {
                    $costs = array_map(fn (array $p) => self::cost($p['item'], $p['base']), $parts);
                    $byList = ! in_array(null, $costs, true);
                    $paisa = $byList ? array_sum($costs) : null;
                }
            }

            $paisa === null ? $unpriced[] = (string) $l['item']->name : $sum += $paisa;
            $lines[$id] = ['paisa' => $paisa, 'by_list' => $byList, 'parts' => $parts];
            $can = Num::mulDiv(max(0, Num::parse((string) $l['item']->stockQty(), Num::QTY)), $yield, $l['base']);
            // Never more than there is for.
            $can > 0 && Num::mulDiv($l['base'], $can, $yield) > Num::parse((string) $l['item']->stockQty(), Num::QTY) && $can--;

            if ($most === null || $can < $most) {
                [$most, $first] = [$can, $l['item']];
            }
        }

        // By the piece only whole ones.
        $most = $bom->item->baseUnit?->key === 'piece' ? intdiv((int) $most, 1000) * 1000 : (int) $most;

        return ['paisa' => $sum, 'unit_paisa' => Num::mulDiv($sum, 1000, $yield), 'unpriced' => $unpriced, 'most' => $most, 'first' => $first, 'lines' => $lines];
    }

    /**
     * Typed rows as lines: item, unit, factor, quantity in the item's own unit.
     * Rows with nothing in them are left out.
     *
     * @param  array<int|string, mixed>  $rows
     * @return array<string, array{item: Item, unit_id: string, factor: int, qty: string, base: int, loss_pct: ?string, words: ?string}> by item id
     *
     * @throws FactoryException same_item, self, material, unit_needed, unit, too_little
     */
    public static function resolve(Business $b, array $rows, string $madeItemId, string $field = 'lines'): array
    {
        $rows = array_filter($rows, fn ($r) => is_array($r) && filled($r['item_id'] ?? null) && filled($r['qty'] ?? null));
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', array_filter(array_column($rows, 'item_id'), fn ($v) => is_string($v) && Str::isUuid($v)))->with(['baseUnit', 'packUnit', 'stockCost'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $out = [];
        $no = fn (string $reason, array $values, int|string $i, string $at) => new FactoryException($reason, $values, $field.'.'.$i.'.'.$at, 'factory_boms');

        foreach ($rows as $i => $r) {
            $item = $items[strtolower((string) $r['item_id'])] ?? null;
            $item === null || $item->item_type === 'service' || ! $item->track_stock ? throw $no('material', [], $i, 'item_id') : null;
            $id = (string) $item->getKey();
            $id === $madeItemId && throw $no('self', ['item' => $item->name], $i, 'item_id');
            isset($out[$id]) && throw $no('same_item', ['item' => $item->name], $i, 'item_id');
            // 5 of what: gram or kilo? Only an item with one unit needs no answer.
            $units = ItemUnits::options($item, $b);
            blank($r['unit_id'] ?? null) && count($units) > 1 && throw $no('unit_needed', ['item' => $item->name], $i, 'unit_id');
            $unitId = (string) (($r['unit_id'] ?? null) ?: $item->base_unit_id);
            $factor = $units[$unitId]['factor'] ?? 0;
            $factor > 0 || throw $no('unit', ['item' => $item->name, 'units' => implode(', ', array_map(fn (array $u) => Str::before($u['label'], ' ('), $units))], $i, 'unit_id');
            $milli = Num::parse((string) $r['qty'], Num::QTY);
            $base = Num::toBase($milli, $factor);
            $milli <= 0 || $base <= 0 ? throw $no('too_little', ['item' => $item->name], $i, 'qty') : null;
            $loss = blank($r['loss_pct'] ?? null) ? null : Num::format(Num::parse((string) $r['loss_pct'], 2), 2);
            $out[$id] = ['item' => $item, 'unit_id' => $unitId, 'factor' => $factor, 'qty' => Num::format($milli, Num::QTY), 'base' => $base, 'loss_pct' => $loss, 'words' => blank($r['words'] ?? null) ? null : mb_substr(trim((string) $r['words']), 0, 160)];
        }

        return $out;
    }

    /** Units that go with these goods, for a form without javascript: item id => [unit id => name]. @param iterable<FactoryGood> $goods @return array<string, array<string, string>> */
    public static function units(Business $b, iterable $goods): array
    {
        return array_map(fn (array $u) => array_map(fn (string $l) => Str::before($l, ' ('), $u['units']), ItemUnits::forMany(collect($goods)->map(fn (FactoryGood $g) => $g->item), $b));
    }

    public static function unitName(?Unit $unit): string
    {
        return (string) (app()->getLocale() === 'en' ? $unit?->name_en : $unit?->name_bn);
    }

    // ------------------------------------------------------------------ steps

    /**
     * A bucket out of handles, and the handle out of buckets: refused, also
     * through several steps. Follows the lists in use from every material.
     *
     * @param  array<string, array{item: Item}>  $lines  by item id
     *
     * @throws FactoryException circle
     */
    private static function noCircle(Business $b, string $itemId, array $lines): void
    {
        $made = [];

        foreach (DB::table('factory_bom_lines as l')->join('factory_boms as r', 'r.id', '=', 'l.bom_id')->where('r.business_id', $b->getKey())->where('r.state', FactoryBom::USED)->where('r.item_id', '!=', $itemId)->get(['r.item_id as good', 'l.item_id as material']) as $r) {
            $made[(string) $r->good][] = (string) $r->material;
        }

        foreach ($lines as $id => $l) {
            $look = [(string) $id];
            $seen = [];

            while ($look !== []) {
                $at = array_pop($look);
                $at === $itemId && throw new FactoryException('circle', ['item' => $l['item']->name], 'lines', 'factory_boms');

                if (! isset($seen[$at])) {
                    $seen[$at] = true;
                    array_push($look, ...($made[$at] ?? []));
                }
            }
        }
    }

    /** At the average cost; null when nobody has bought or made it yet. */
    private static function cost(Item $item, int $base): ?int
    {
        $avg = $item->stockCost?->avg_unit_cost;

        return $avg === null ? null : Num::amount($base, Num::parse((string) $avg, Num::RATE));
    }

    /** @param array<string, array<string, int>> $factors */
    private static function covers(array $factors, FactoryBom $bom): bool
    {
        return $bom->lines->every(fn (FactoryBomLine $l) => isset($factors[(string) $l->item_id]));
    }

    /** @param array<string, array<string, mixed>> $lines */
    private static function same(FactoryBom $old, string $yield, array $lines): bool
    {
        $is = $old->lines->map(fn (FactoryBomLine $l) => [(string) $l->item_id, (string) $l->qty, (string) $l->unit_id, $l->loss_pct === null ? null : (string) $l->loss_pct, $l->words])->values()->all();

        return (string) $old->yield_qty === $yield && $is === array_values(array_map(fn (array $l) => [(string) $l['item']->getKey(), $l['qty'], $l['unit_id'], $l['loss_pct'], $l['words']], $lines));
    }
}
