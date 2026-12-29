<?php

namespace App\Modules\BakeGoods\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\BakeGoods\Models\BakeGood;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M67.01 The only writer of bake_goods. The item is made by
 * Items\Support\ItemBook and stays the common one: stock, prices, purchase and
 * sale are its own.
 *
 * For other modules: BakeBook::made($b) are the goods that are made (kind,
 * item with its unit, shelf_days, sort), ::raw($b) what is needed for them
 * (raw materials and things to pack in), ::find($b, $itemId) one of them or
 * null, ::ids($b, ['made']) item ids of all, also of those out of use.
 * Added by hand (batch 40).
 */
final class BakeBook
{
    /** The usual raw materials for one press: name, English name, unit. Names only: no price, no quantity. */
    public const USUAL = [
        'flour' => ['ময়দা', 'Flour', 'kg'], 'sugar' => ['চিনি', 'Sugar', 'kg'], 'oil' => ['তেল', 'Oil', 'litre'], 'ghee' => ['ঘি', 'Ghee', 'kg'], 'milk' => ['দুধ', 'Milk', 'litre'], 'egg' => ['ডিম', 'Eggs', 'piece'], 'chhana' => ['ছানা', 'Chhana (fresh cheese)', 'kg'],
        'semolina' => ['সুজি', 'Semolina', 'kg'], 'milk_powder' => ['গুঁড়া দুধ', 'Milk powder', 'kg'], 'butter' => ['মাখন', 'Butter', 'kg'], 'yeast' => ['ইস্ট', 'Yeast', 'kg'], 'baking_powder' => ['বেকিং পাউডার', 'Baking powder', 'kg'], 'salt' => ['লবণ', 'Salt', 'kg'],
    ];

    /** Units a made good can have: by the piece or by the kilo. */
    public const MADE_UNITS = ['piece', 'kg'];

    public const RAW_UNITS = ['kg', 'litre', 'piece'];

    /** Goods whose item is in use, with item and unit, in the order of the shop. @return Builder<BakeGood> */
    public static function query(Business $b): Builder
    {
        return BakeGood::query()->withoutGlobalScope('business')->select('bake_goods.*')->join('items', 'items.id', '=', 'bake_goods.item_id')->where('bake_goods.business_id', $b->getKey())->where('items.status', Item::ACTIVE)
            ->with(['item.baseUnit', 'item.packUnit', 'item.stockCost'])->orderBy('bake_goods.sort')->orderByRaw('lower(items.name)')->orderBy('bake_goods.id');
    }

    /** What the shop makes. @return Collection<int, BakeGood> */
    public static function made(Business $b): Collection
    {
        return self::query($b)->where('bake_goods.kind', BakeGood::MADE)->get();
    }

    /** What the shop makes or once made, also of items out of use, for reports. @return Collection<int, BakeGood> */
    public static function everMade(Business $b): Collection
    {
        return BakeGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('kind', BakeGood::MADE)->with('item.baseUnit')->get()->sortBy([['sort', 'asc'], fn (BakeGood $x, BakeGood $y) => strcmp((string) $x->item?->name, (string) $y->item?->name)])->values();
    }

    /** What is needed for it: raw materials, and with $pack also things to pack in. @return Collection<int, BakeGood> */
    public static function raw(Business $b, bool $pack = true): Collection
    {
        return self::query($b)->whereIn('bake_goods.kind', $pack ? [BakeGood::RAW, BakeGood::PACK] : [BakeGood::RAW])->orderByRaw("bake_goods.kind = 'pack'")->get();
    }

    /** The good of an item of this shop, or null. */
    public static function find(Business $b, mixed $itemId): ?BakeGood
    {
        return is_string($itemId) && Str::isUuid($itemId) ? BakeGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->with(['item.baseUnit', 'item.packUnit', 'item.stockCost'])->first() : null;
    }

    /** One that is made here and in use. @throws BakeException good */
    public static function needMade(Business $b, mixed $itemId, string $field = 'item_id'): BakeGood
    {
        $good = self::find($b, $itemId);

        return $good !== null && $good->isMade() && $good->item->status === Item::ACTIVE ? $good : throw new BakeException('good', [], $field);
    }

    /** Item ids of these kinds, also of items that are out of use. @param list<string> $kinds @return list<string> */
    public static function ids(Business $b, array $kinds = [BakeGood::MADE]): array
    {
        return BakeGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('kind', $kinds)->pluck('item_id')->map(strval(...))->all();
    }

    /** Items kept in the stock that are not on this list yet, in a unit that fits: id => name. @return array<string, string> */
    public static function others(Business $b): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->whereNotIn('id', BakeGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->select('item_id'))->orderBy('name')->limit(1000)->pluck('name', 'id')->all();
    }

    /** Usual materials that are not there yet, by the key of USUAL. @return list<string> */
    public static function missing(Business $b): array
    {
        $names = self::names($b);

        return array_values(array_filter(array_keys(self::USUAL), fn (string $k) => ! isset($names[Item::normalizeName(self::USUAL[$k][0])]) && ! isset($names[Item::normalizeName(self::USUAL[$k][1])])));
    }

    /**
     * The usual raw materials in one go: names with their unit, no price. An
     * item of the same name is taken in instead of making a second one.
     *
     * @param  list<string>  $keys
     * @return int how many are new on the list
     */
    public static function start(Business $b, array $keys, ?string $userId): int
    {
        return DB::transaction(function () use ($b, $keys, $userId) {
            self::lock($b);
            $n = 0;

            foreach (array_intersect_key(self::USUAL, array_flip($keys)) as [$bn, $en, $unit]) {
                $name = app()->getLocale() === 'en' ? $en : $bn;
                $old = self::named($b, $name);

                if ($old !== null && (! $old->track_stock || $old->item_type === 'service' || self::find($b, (string) $old->getKey()) !== null)) {
                    continue;
                }

                self::attach($b, $old ?? self::item($name, $unit, null), ['kind' => BakeGood::RAW], $userId);
                $n++;
            }

            return $n;
        });
    }

    /**
     * A new item, or one the business has.
     *
     * @param  array<string, mixed>  $data  kind, item_id or name with unit (key of a unit) and sell_price; shelf_days, sort
     *
     * @throws BakeException name_taken, item, already, unit
     */
    public static function add(Business $b, array $data, ?string $userId): BakeGood
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            // Two with the same name at once: the second waits and is refused.
            self::lock($b);

            if (filled($data['item_id'] ?? null)) {
                $item = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->with('baseUnit')->find($data['item_id']);
                $item === null || ! $item->track_stock || $item->item_type === 'service' ? throw new BakeException('item', [], 'item_id') : null;
                self::find($b, (string) $item->getKey()) === null || throw new BakeException('already', ['name' => $item->name], 'item_id');
                self::fits($data['kind'], $item);
            } else {
                self::named($b, (string) $data['name']) === null || throw new BakeException('name_taken', ['name' => $data['name']], 'name');
                $units = $data['kind'] === BakeGood::MADE ? self::MADE_UNITS : self::RAW_UNITS;
                in_array($data['unit'] ?? null, $units, true) || throw new BakeException('unit', [], 'unit');
                $item = self::item((string) $data['name'], (string) $data['unit'], $data['sell_price'] ?? null);
            }

            return self::attach($b, $item, $data, $userId);
        });
    }

    /** @param array<string, mixed> $data kind, shelf_days, sort @throws BakeException used_kind, unit */
    public static function change(BakeGood $row, array $data): void
    {
        DB::transaction(function () use ($row, $data) {
            $row = BakeGood::query()->withoutGlobalScope('business')->with('item.baseUnit')->whereKey($row->getKey())->lockForUpdate()->firstOrFail();

            if ($data['kind'] !== $row->kind) {
                // What was baked stays a made good in the lists.
                self::used($row) && throw new BakeException('used_kind', ['name' => $row->item->name], 'kind');
                self::fits($data['kind'], $row->item);
            }

            $row->forceFill(self::words($data));
            $changed = array_keys($row->getDirty());
            $row->save();
            $changed === [] || Audit::record('commerce.bakery.good.updated', $row, summary: (string) __('bake_goods.audit.updated', ['name' => $row->item->name], 'bn'), meta: ['fields' => $changed], business: (string) $row->business_id);
        });
    }

    /** Off this list; the item and its stock stay. @throws BakeException used */
    public static function remove(BakeGood $row): void
    {
        self::used($row) && throw new BakeException('used', ['name' => $row->item->name]);
        $row->delete();
        Audit::record('commerce.bakery.good.removed', $row, summary: (string) __('bake_goods.audit.removed', ['name' => $row->item->name], 'bn'), business: (string) $row->business_id);
    }

    /** Made, used for making, or part of a recipe already. */
    public static function used(BakeGood $row): bool
    {
        return DB::table('bake_batches')->where('item_id', $row->item_id)->exists() || DB::table('bake_recipes')->where('item_id', $row->item_id)->exists() || DB::table('bake_recipe_lines')->where('item_id', $row->item_id)->exists()
            || DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.business_id', $row->business_id)->where('v.voucher_type', 'bake_run')->where('l.item_id', $row->item_id)->exists();
    }

    // ------------------------------------------------------------------ steps

    private static function lock(Business $b): void
    {
        Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
    }

    /** A made good is counted by the piece or by the kilo. @throws BakeException made_unit */
    private static function fits(string $kind, Item $item): void
    {
        $kind === BakeGood::MADE && ! in_array($item->baseUnit?->key, self::MADE_UNITS, true) && throw new BakeException('made_unit', ['name' => $item->name], 'item_id');
    }

    private static function item(string $name, string $unit, mixed $sell): Item
    {
        $category = ProductCategory::query()->active()->where('key', 'grocery')->value('id') ?? ProductCategory::query()->active()->value('id');

        return ItemBook::create(['item_type' => 'goods', 'name' => $name, 'category_id' => $category, 'base_unit_id' => Unit::query()->where('key', $unit)->value('id'), 'track_stock' => true, 'sell_price' => blank($sell) ? null : $sell]);
    }

    private static function named(Business $b, string $name): ?Item
    {
        $id = self::names($b)[Item::normalizeName($name)] ?? null;

        return $id === null ? null : Item::query()->withoutGlobalScope('business')->with('baseUnit')->find($id);
    }

    /** Name => id of the items in use. @return array<string, string> */
    private static function names(Business $b): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->toBase()->get(['id', 'name'])->mapWithKeys(fn ($i) => [Item::normalizeName((string) $i->name) => (string) $i->id])->all();
    }

    /** @param array<string, mixed> $data */
    private static function attach(Business $b, Item $item, array $data, ?string $userId): BakeGood
    {
        $row = new BakeGood;
        $row->forceFill(['business_id' => $b->getKey(), 'item_id' => $item->getKey(), 'created_by' => $userId] + self::words($data))->save();
        $row->setRelation('item', $item);
        Audit::record('commerce.bakery.good.created', $row, summary: (string) __('bake_goods.audit.created', ['name' => $item->name], 'bn'), meta: ['kind' => $row->kind], business: $b);

        return $row;
    }

    /** Only a made good keeps for so many days. @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        $days = $data['shelf_days'] ?? null;

        return ['kind' => $data['kind'], 'shelf_days' => $data['kind'] !== BakeGood::MADE || $days === null || $days === '' ? null : (int) $days, 'sort' => (int) ($data['sort'] ?? 0)];
    }
}
