<?php

namespace App\Modules\Harvests\Support;

use App\Models\Business;
use App\Models\Crop;
use App\Models\CropVariety;
use App\Models\Operation;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Models\ProduceItem;
use App\Modules\Stock\Support\StockAccounts;

/**
 * Items that hold harvested crop. The SRS has item types crop and
 * crop_variety (M08.01 BR-M08.01-02); the Items module of BN-11 has goods,
 * input and service only, so a crop item here is a "goods" item (category
 * other, base unit kg) with a produce_items row naming its crop and
 * variety. That row makes it produce for the stock account (1210 on the
 * farm chart) and for the main-crop check. Stand-in until M04.02 gets the
 * crop types.
 */
final class ProduceItems
{
    /** The main crop item of a cycle: its variety's item, else its crop's item; made on first use. */
    public static function mainFor(Business $business, Operation $cycle): ?Item
    {
        if (! $cycle->crop_id) {
            return null;
        }

        $found = ProduceItem::withoutGlobalScope('business')->where('business_id', $business->id)
            ->where('crop_id', $cycle->crop_id)
            ->when($cycle->crop_variety_id,
                fn ($q) => $q->where('crop_variety_id', $cycle->crop_variety_id),
                fn ($q) => $q->whereNull('crop_variety_id'))
            ->first();

        if ($found && ($item = Item::withoutGlobalScope('business')->find($found->item_id))) {
            return $item;
        }

        $crop = Crop::find($cycle->crop_id);
        $variety = $cycle->crop_variety_id ? CropVariety::find($cycle->crop_variety_id) : null;
        $name = $variety ? $variety->name_bn : $crop?->name_bn;
        $nameEn = $variety ? $variety->name_en : $crop?->name_en;

        if (! $name) {
            return null;
        }

        return self::make($business, $name, $nameEn, $cycle->crop_id, $cycle->crop_variety_id);
    }

    /**
     * Is $item the main crop of the cycle? A sibling variety of the same
     * crop is not (MSG-M08.01-05); an item that is not produce is not.
     */
    public static function isMainOf(Item $item, Operation $cycle): bool
    {
        $row = ProduceItem::withoutGlobalScope('business')->where('item_id', $item->id)->first();

        if (! $row || $row->crop_id !== $cycle->crop_id) {
            return false;
        }

        return $cycle->crop_variety_id ? $row->crop_variety_id === $cycle->crop_variety_id : $row->crop_variety_id === null;
    }

    /** A by-product item by its typed name (খড়, ভুসি): an existing item with that name, else a new one. */
    public static function byProduct(Business $business, string $name, Operation $cycle): Item
    {
        $wanted = Item::normalizeName($name);
        $existing = Item::withoutGlobalScope('business')->where('business_id', $business->id)->where('status', Item::ACTIVE)
            ->get(['id', 'name', 'business_id'])->first(fn (Item $i) => Item::normalizeName($i->name) === $wanted);

        if ($existing) {
            $item = Item::withoutGlobalScope('business')->find($existing->id);
            self::mark($business, $item, $cycle->crop_id, null);

            return $item;
        }

        return self::make($business, trim(preg_replace('/\s+/u', ' ', $name)), null, $cycle->crop_id, null);
    }

    /** By-product items already used by the business: id => name. */
    public static function byProductOptions(Business $business, Operation $cycle): array
    {
        $main = self::mainFor($business, $cycle);

        return Item::withoutGlobalScope('business')->where('items.business_id', $business->id)
            ->where('status', Item::ACTIVE)
            ->whereIn('id', ProduceItem::withoutGlobalScope('business')->where('business_id', $business->id)->select('item_id'))
            ->when($main, fn ($q) => $q->where('id', '!=', $main->id))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    private static function make(Business $business, string $name, ?string $nameEn, ?string $cropId, ?string $varietyId): Item
    {
        $wanted = Item::normalizeName($name);
        $item = Item::withoutGlobalScope('business')->where('business_id', $business->id)
            ->get()->first(fn (Item $i) => Item::normalizeName($i->name) === $wanted);

        if (! $item) {
            $item = new Item;
            $item->forceFill([
                'business_id' => $business->id,
                'item_type' => 'goods',
                'name' => mb_substr($name, 0, 100),
                'name_en' => $nameEn ? mb_substr($nameEn, 0, 100) : null,
                'category_id' => ProductCategory::where('key', 'other')->value('id') ?? ProductCategory::query()->value('id'),
                'base_unit_id' => Unit::where('key', 'kg')->value('id'),
                'track_stock' => true,
            ]);
            $item->save();
        }

        self::mark($business, $item, $cropId, $varietyId);

        return $item;
    }

    private static function mark(Business $business, Item $item, ?string $cropId, ?string $varietyId): void
    {
        if (ProduceItem::withoutGlobalScope('business')->where('item_id', $item->id)->exists()) {
            return;
        }

        $row = new ProduceItem;
        $row->forceFill(['business_id' => $business->id, 'item_id' => $item->id, 'crop_id' => $cropId, 'crop_variety_id' => $varietyId]);
        $row->save();
        StockAccounts::forget($item->id);
    }
}
