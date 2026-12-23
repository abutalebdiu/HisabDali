<?php

namespace App\Modules\LaundryPrices\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\LaundryPrices\Models\LaundryWork;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M43.02 The rows of the product list (type service) behind the work of a
 * laundry, so that POS, VAT and reports know what was sold. What a bill
 * needs is always there: an item that was archived on the page of products
 * is taken into use again. Added by hand (batch 27).
 */
final class LaundryItems
{
    /** The item of a kind of work, ready to be sold. */
    public static function of(LaundryWork $work): Item
    {
        return self::ready(Item::query()->withoutGlobalScope('business')->where('business_id', $work->business_id)->findOrFail($work->item_id));
    }

    /** The charge for an order that has to be ready soon. */
    public static function express(Business $business): Item
    {
        return self::own($business, 'express');
    }

    /** Fetching clothes and bringing them back. */
    public static function carry(Business $business): Item
    {
        return self::own($business, 'carry');
    }

    /** Take or make the item of a kind of work; an item of the product list with this name is the same service. Inside a transaction that has locked the business. */
    public static function forWork(Business $business, string $name, ?string $nameEn, string $unit): Item
    {
        $unitId = (string) Unit::query()->where('key', $unit === LaundryWork::KG ? 'kg' : 'piece')->value('id');
        $item = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('item_type', 'service')->where('status', Item::ACTIVE)->where('base_unit_id', $unitId)
            ->whereNotIn('id', LaundryWork::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->select('item_id'))
            ->whereNotIn('id', array_values((array) LaundrySettings::of($business)['items']))->orderBy('created_at')->get()
            ->first(fn (Item $i) => Item::normalizeName($i->name) === Item::normalizeName($name));

        return $item ?? self::make($business, $name, $nameEn, $unitId);
    }

    /** A row of the product list that stands behind this module. */
    public static function isOurs(Item $item): bool
    {
        return LaundryWork::query()->withoutGlobalScope('business')->where('item_id', $item->getKey())->exists()
            || in_array((string) $item->getKey(), (array) LaundrySettings::of(Business::query()->findOrFail($item->business_id))['items'], true);
    }

    private static function own(Business $business, string $which): Item
    {
        return DB::transaction(function () use ($business, $which) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $ids = (array) LaundrySettings::of($row)['items'];
            $item = Str::isUuid($ids[$which] ?? null) ? Item::query()->withoutGlobalScope('business')->where('business_id', $row->getKey())->find($ids[$which]) : null;

            if ($item !== null) {
                return self::ready($item);
            }

            $item = self::make($row, (string) __('laundry_prices.items.'.$which, [], 'bn'), (string) __('laundry_prices.items.'.$which, [], 'en'), (string) Unit::query()->where('key', 'piece')->value('id'));
            LaundrySettings::save($business, ['items' => [$which => (string) $item->getKey()] + $ids]);

            return $item;
        });
    }

    private static function make(Business $business, string $name, ?string $nameEn, string $unitId): Item
    {
        $item = new Item(['item_type' => 'service', 'track_stock' => false, 'name' => $name, 'name_en' => $nameEn, 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => $unitId]);
        $item->forceFill(['business_id' => $business->getKey()])->save();

        return $item;
    }

    private static function ready(Item $item): Item
    {
        $item->isArchived() && $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();

        return $item;
    }
}
