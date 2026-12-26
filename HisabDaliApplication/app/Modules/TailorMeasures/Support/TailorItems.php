<?php

namespace App\Modules\TailorMeasures\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\TailorMeasures\Models\TailorGarment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M62.03 The rows of the product list (type service) the sewing is billed with, one for each kind of clothes, one for the urgent charge and one for work on an order that was called off; so memos, VAT and reports know what was sold. Made when first needed. Added by hand (batch 37). */
final class TailorItems
{
    /** "সেলাই: পাঞ্জাবি" */
    public static function sewing(TailorGarment $garment): Item
    {
        return DB::transaction(function () use ($garment) {
            $business = Business::query()->whereKey($garment->business_id)->lockForUpdate()->firstOrFail();
            $row = TailorGarment::query()->withoutGlobalScope('business')->findOrFail($garment->getKey());
            $item = $row->item_id === null ? null : Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($row->item_id);

            if ($item === null) {
                $item = self::make($business, (string) __('tailor_measures.items.sewing', ['name' => $row->name_bn], 'bn'), (string) __('tailor_measures.items.sewing', ['name' => $row->name_en ?: $row->name_bn], 'en'));
                $row->forceFill(['item_id' => $item->getKey()])->save();
            }

            return self::ready($item);
        });
    }

    public static function urgent(Business $business): Item
    {
        return self::own($business, 'urgent');
    }

    /** Work done on an order that was called off. */
    public static function work(Business $business): Item
    {
        return self::own($business, 'work');
    }

    private static function own(Business $business, string $which): Item
    {
        return DB::transaction(function () use ($business, $which) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $ids = (array) TailorSettings::of($row)['items'];
            $item = Str::isUuid($ids[$which] ?? null) ? Item::query()->withoutGlobalScope('business')->where('business_id', $row->getKey())->find($ids[$which]) : null;

            if ($item === null) {
                $item = self::make($row, (string) __('tailor_measures.items.'.$which, [], 'bn'), (string) __('tailor_measures.items.'.$which, [], 'en'));
                TailorSettings::save($business, ['items' => [$which => (string) $item->getKey()] + $ids]);
            }

            return self::ready($item);
        });
    }

    private static function make(Business $business, string $name, string $nameEn): Item
    {
        $item = new Item(['item_type' => 'service', 'track_stock' => false, 'name' => $name, 'name_en' => $nameEn, 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id')]);
        $item->forceFill(['business_id' => $business->getKey()])->save();

        return $item;
    }

    /** What a bill needs is always there: one that was archived on the page of products is taken into use again. */
    private static function ready(Item $item): Item
    {
        $item->isArchived() && $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();

        return $item;
    }
}
