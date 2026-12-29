<?php

namespace App\Modules\FactoryGoods\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\FactoryGoods\Models\FactoryGood;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M70 The only writer of factory_goods. The item is made by
 * Items\Support\ItemBook and stays the common one: stock, prices, purchase and
 * sale are its own.
 *
 * For other modules: FactoryBook::own($b) are the goods and parts that are
 * made, ::bought($b) what is bought for them, ::find($b, $itemId) one of them
 * or null. Added by hand (batch 41).
 */
final class FactoryBook
{
    /** Units a good of a factory can have (keys of units). */
    public const UNITS = ['piece', 'kg', 'litre', 'foot'];

    private const WITH = ['item.baseUnit', 'item.packUnit', 'item.stockCost'];

    /** Goods whose item is in use, with item and unit, in the order of the factory. @return Builder<FactoryGood> */
    public static function query(Business $b): Builder
    {
        return FactoryGood::query()->withoutGlobalScope('business')->select('factory_goods.*')->join('items', 'items.id', '=', 'factory_goods.item_id')->where('factory_goods.business_id', $b->getKey())->where('items.status', Item::ACTIVE)
            ->with(self::WITH)->orderBy('factory_goods.sort')->orderByRaw('lower(items.name)')->orderBy('factory_goods.id');
    }

    /** What the factory makes, goods for sale first. @return Collection<int, FactoryGood> */
    public static function own(Business $b): Collection
    {
        return self::query($b)->whereIn('factory_goods.kind', FactoryGood::OWN)->reorder()->orderByRaw("factory_goods.kind = 'part'")->orderBy('factory_goods.sort')->orderByRaw('lower(items.name)')->orderBy('factory_goods.id')->get();
    }

    /** What is bought for it, raw materials first. @return Collection<int, FactoryGood> */
    public static function bought(Business $b): Collection
    {
        return self::query($b)->whereIn('factory_goods.kind', FactoryGood::BOUGHT)->reorder()->orderByRaw("factory_goods.kind = 'pack'")->orderBy('factory_goods.sort')->orderByRaw('lower(items.name)')->orderBy('factory_goods.id')->get();
    }

    /** The good of an item of this factory, or null. */
    public static function find(Business $b, mixed $itemId): ?FactoryGood
    {
        return is_string($itemId) && Str::isUuid($itemId) ? FactoryGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->with(self::WITH)->first() : null;
    }

    /** One that is made here and in use. @throws FactoryException good */
    public static function needOwn(Business $b, mixed $itemId, string $field = 'item_id'): FactoryGood
    {
        $good = self::find($b, $itemId);

        return $good !== null && $good->isOwn() && $good->item->status === Item::ACTIVE ? $good : throw new FactoryException('good', [], $field);
    }

    /** Items kept in the stock that are not on this list yet: id => name. @return array<string, string> */
    public static function others(Business $b): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->whereNotIn('id', FactoryGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->select('item_id'))->orderBy('name')->limit(1000)->pluck('name', 'id')->all();
    }

    /**
     * A new item, or one the business has.
     *
     * @param  array<string, mixed>  $data  kind, item_id or name with unit (key of a unit), sell_price and low_stock_qty; sort
     *
     * @throws FactoryException name_taken, item, already, unit
     */
    public static function add(Business $b, array $data, ?string $userId): FactoryGood
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            // Two with the same name at once: the second waits and is refused.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();

            if (filled($data['item_id'] ?? null)) {
                $item = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->with('baseUnit')->find($data['item_id']);
                $item === null || ! $item->track_stock || $item->item_type === 'service' ? throw new FactoryException('item', [], 'item_id') : null;
                self::find($b, (string) $item->getKey()) === null || throw new FactoryException('already', ['name' => $item->name], 'item_id');
            } else {
                self::named($b, (string) $data['name']) && throw new FactoryException('name_taken', ['name' => $data['name']], 'name');
                in_array($data['unit'] ?? null, self::UNITS, true) || throw new FactoryException('unit', [], 'unit');
                $item = self::item($data);
            }

            $row = new FactoryGood;
            $row->forceFill(['business_id' => $b->getKey(), 'item_id' => $item->getKey(), 'kind' => $data['kind'], 'sort' => (int) ($data['sort'] ?? 0), 'created_by' => $userId])->save();
            $row->setRelation('item', $item);
            Audit::record('commerce.factory.good.created', $row, summary: (string) __('factory_goods.audit.created', ['name' => $item->name], 'bn'), meta: ['kind' => $row->kind], business: $b);

            return $row;
        });
    }

    /** @param array<string, mixed> $data kind, sort @throws FactoryException used_kind */
    public static function change(FactoryGood $given, array $data): void
    {
        DB::transaction(function () use ($given, $data) {
            $row = FactoryGood::query()->withoutGlobalScope('business')->with('item')->whereKey($given->getKey())->lockForUpdate()->firstOrFail();
            $was = $row->isOwn();
            $row->forceFill(['kind' => $data['kind'], 'sort' => (int) ($data['sort'] ?? 0)]);
            // What was made stays a good that is made here; between "for sale" and "part" it can move.
            $was !== $row->isOwn() && self::used($row) && throw new FactoryException('used_kind', ['name' => $row->item->name], 'kind');
            $changed = array_keys($row->getDirty());
            $row->save();
            $changed === [] || Audit::record('commerce.factory.good.updated', $row, summary: (string) __('factory_goods.audit.updated', ['name' => $row->item->name], 'bn'), meta: ['fields' => $changed], business: (string) $row->business_id);
        });
    }

    /** Off this list; the item and its stock stay. @throws FactoryException used */
    public static function remove(FactoryGood $row): void
    {
        self::used($row) && throw new FactoryException('used', ['name' => $row->item->name]);
        $row->delete();
        Audit::record('commerce.factory.good.removed', $row, summary: (string) __('factory_goods.audit.removed', ['name' => $row->item->name], 'bn'), business: (string) $row->business_id);
    }

    /** Part of a list of materials or of an order already. */
    public static function used(FactoryGood $row): bool
    {
        foreach (['factory_boms', 'factory_bom_lines', 'factory_orders', 'factory_order_lines'] as $table) {
            if (DB::table($table)->where('item_id', $row->item_id)->exists()) {
                return true;
            }
        }

        return DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.business_id', $row->business_id)->where('v.voucher_type', 'factory_run')->where('l.item_id', $row->item_id)->exists();
    }

    // ------------------------------------------------------------------ steps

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
