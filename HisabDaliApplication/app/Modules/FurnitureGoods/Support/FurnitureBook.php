<?php

namespace App\Modules\FurnitureGoods\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\FurnitureGoods\Models\FurnitureGood;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M71.02 The only writer of furniture_goods. The item is made by
 * Items\Support\ItemBook and stays the common one: stock, prices, purchase
 * and sale are its own. Added by hand (batch 42) after FactoryBook.
 */
final class FurnitureBook
{
    /** Units a good of a kind is kept in (keys of units), the usual one first. */
    public const UNITS = [
        FurnitureGood::LOG => ['cft'], FurnitureGood::WOOD => ['cft'], FurnitureGood::BOARD => ['sheet', 'piece'], FurnitureGood::HARDWARE => ['piece', 'kg', 'box'],
        FurnitureGood::POLISH => ['litre', 'kg', 'piece'], FurnitureGood::MADE => ['piece'], FurnitureGood::OTHER => ['kg', 'bag', 'piece', 'cft', 'litre', 'foot'],
    ];

    private const WITH = ['item.baseUnit', 'item.packUnit', 'item.stockCost'];

    /** Goods whose item is in use, with item and unit, in the order of the workshop. @return Builder<FurnitureGood> */
    public static function query(Business $b): Builder
    {
        return FurnitureGood::query()->withoutGlobalScope('business')->select('furniture_goods.*')->join('items', 'items.id', '=', 'furniture_goods.item_id')->where('furniture_goods.business_id', $b->getKey())->where('items.status', Item::ACTIVE)
            ->with(self::WITH)->orderBy('furniture_goods.sort')->orderByRaw('lower(items.name)')->orderBy('furniture_goods.id');
    }

    /** The good of an item of this workshop, or null. */
    public static function find(Business $b, mixed $itemId): ?FurnitureGood
    {
        return is_string($itemId) && Str::isUuid($itemId) ? FurnitureGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->with(self::WITH)->first() : null;
    }

    /** item id => name with its unit, for a picker. @param list<string> $kinds @return array<string, string> */
    public static function options(Business $b, array $kinds): array
    {
        return self::query($b)->whereIn('furniture_goods.kind', $kinds)->get()->mapWithKeys(fn (FurnitureGood $g) => [(string) $g->item_id => $g->item->name.' ('.$g->item->unitSymbol().')'])->all();
    }

    /** Items kept in the stock that are not on this list yet: id => name. @return array<string, string> */
    public static function others(Business $b): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->whereNotIn('id', FurnitureGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->select('item_id'))->orderBy('name')->limit(1000)->pluck('name', 'id')->all();
    }

    /**
     * A new item, or one the business has.
     *
     * @param  array<string, mixed>  $data  kind, item_id or name with unit (key of a unit; not asked where a kind has one), sell_price and low_stock_qty; species, size, sheet_sqft, sort
     *
     * @throws FurnitureException name_taken, item, already, unit, old_unit
     */
    public static function add(Business $b, array $data, ?string $userId): FurnitureGood
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            // Two with the same name at once: the second waits and is refused.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $kind = (string) $data['kind'];

            if (filled($data['item_id'] ?? null)) {
                $item = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->with('baseUnit')->find($data['item_id']);
                $item === null || ! $item->track_stock || $item->item_type === 'service' ? throw new FurnitureException('item', [], 'item_id') : null;
                self::find($b, (string) $item->getKey()) === null || throw new FurnitureException('already', ['name' => $item->name], 'item_id');
                self::fits($item, $kind, 'item_id');
            } else {
                self::named($b, (string) $data['name']) && throw new FurnitureException('name_taken', ['name' => $data['name']], 'name');
                $units = self::UNITS[$kind];
                $unit = count($units) === 1 ? $units[0] : ($data['unit'] ?? null);
                in_array($unit, $units, true) || throw new FurnitureException('unit', ['units' => self::unitNames($units)], 'unit');
                $item = self::item(['unit' => $unit] + $data);
            }

            $row = new FurnitureGood;
            $row->forceFill(['business_id' => $b->getKey(), 'item_id' => $item->getKey(), 'created_by' => $userId] + self::own($data))->save();
            $row->setRelation('item', $item);
            Audit::record('commerce.furniture.good.created', $row, summary: (string) __('furniture_goods.audit.created', ['name' => $item->name], 'bn'), meta: ['kind' => $row->kind], business: $b);

            return $row;
        });
    }

    /** @param array<string, mixed> $data kind, species, size, sheet_sqft, sort @throws FurnitureException used_kind, old_unit */
    public static function change(FurnitureGood $given, array $data): void
    {
        DB::transaction(function () use ($given, $data) {
            $row = FurnitureGood::query()->withoutGlobalScope('business')->with('item.baseUnit')->whereKey($given->getKey())->lockForUpdate()->firstOrFail();
            $was = $row->kind;
            $row->forceFill(self::own($data));

            if ($was !== $row->kind) {
                self::used($row) && throw new FurnitureException('used_kind', ['name' => $row->item->name], 'kind');
                self::fits($row->item, $row->kind, 'kind');
            }

            $changed = array_keys($row->getDirty());
            $row->save();
            $changed === [] || Audit::record('commerce.furniture.good.updated', $row, summary: (string) __('furniture_goods.audit.updated', ['name' => $row->item->name], 'bn'), meta: ['fields' => $changed], business: (string) $row->business_id);
        });
    }

    /** Off this list; the item and its stock stay. @throws FurnitureException used */
    public static function remove(FurnitureGood $row): void
    {
        self::used($row) && throw new FurnitureException('used', ['name' => $row->item->name]);
        $row->delete();
        Audit::record('commerce.furniture.good.removed', $row, summary: (string) __('furniture_goods.audit.removed', ['name' => $row->item->name], 'bn'), business: (string) $row->business_id);
    }

    /** In a sawing, a making or an order already. */
    public static function used(FurnitureGood $row): bool
    {
        return DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.business_id', $row->business_id)->whereIn('v.voucher_type', ['furniture_run', 'furniture_use'])->where('l.item_id', $row->item_id)->exists();
    }

    /** @param list<string> $keys */
    public static function unitNames(array $keys): string
    {
        $names = Unit::query()->whereIn('key', $keys)->pluck(app()->getLocale() === 'en' ? 'name_en' : 'name_bn', 'key');

        return implode(', ', array_filter(array_map(fn (string $k) => $names[$k] ?? null, $keys)));
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function own(array $data): array
    {
        $text = fn (string $k, int $max) => blank($data[$k] ?? null) ? null : mb_substr(trim((string) $data[$k]), 0, $max);

        return ['kind' => $data['kind'], 'species' => $text('species', 60), 'size' => $text('size', 80), 'sheet_sqft' => $data['kind'] === FurnitureGood::BOARD && filled($data['sheet_sqft'] ?? null) ? $data['sheet_sqft'] : null, 'sort' => (int) ($data['sort'] ?? 0)];
    }

    /** An item the business has is kept in a unit that goes with the kind. @throws FurnitureException old_unit */
    private static function fits(Item $item, string $kind, string $field): void
    {
        in_array($item->baseUnit?->key, self::UNITS[$kind], true) || throw new FurnitureException('old_unit', ['name' => $item->name, 'unit' => $item->unitSymbol(), 'units' => self::unitNames(self::UNITS[$kind])], $field);
    }

    /** @param array<string, mixed> $data */
    private static function item(array $data): Item
    {
        $category = ProductCategory::query()->active()->where('key', 'other')->value('id') ?? ProductCategory::query()->active()->where('key', 'grocery')->value('id') ?? ProductCategory::query()->active()->value('id');

        return ItemBook::create([
            'item_type' => 'goods', 'name' => $data['name'], 'category_id' => $category, 'base_unit_id' => Unit::query()->where('key', $data['unit'])->value('id'), 'track_stock' => true,
            'sell_price' => blank($data['sell_price'] ?? null) ? null : $data['sell_price'], 'low_stock_qty' => blank($data['low_stock_qty'] ?? null) ? null : $data['low_stock_qty'],
        ])->load('baseUnit');
    }

    private static function named(Business $b, string $name): bool
    {
        $name = Item::normalizeName($name);

        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->toBase()->pluck('name')->contains(fn ($n) => Item::normalizeName((string) $n) === $name);
    }
}
