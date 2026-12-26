<?php

namespace App\Modules\ColdRents\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\ColdRooms\Support\ColdSettings;
use App\Modules\Items\Models\Item;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M61.03 The service "rent of the cold storage" in the list of products, made with the first bill, so that sales, VAT and reports know what was sold (pattern LaundryPrices\Support\LaundryItems). Added by hand (batch 37). */
final class RentItem
{
    public static function of(Business $business): Item
    {
        $id = ColdSettings::itemId($business);
        $there = Str::isUuid($id) ? Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($id) : null;

        if ($there !== null && ! $there->isArchived()) {
            return $there;
        }

        return DB::transaction(function () use ($business) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $id = ColdSettings::itemId($row);
            $item = Str::isUuid($id) ? Item::query()->withoutGlobalScope('business')->where('business_id', $row->getKey())->find($id) : null;

            if ($item === null) {
                $item = new Item(['item_type' => 'service', 'track_stock' => false, 'name' => (string) __('cold_rents.item', [], 'bn'), 'name_en' => (string) __('cold_rents.item', [], 'en'), 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => Unit::query()->where('key', 'bag')->value('id') ?? Unit::query()->where('key', 'piece')->value('id')]);
                $item->forceFill(['business_id' => $row->getKey()])->save();
                ColdSettings::save($business, ['item_id' => (string) $item->getKey()]);
            }

            // Archived on the page of products: a bill needs it again.
            $item->isArchived() && $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();

            return $item;
        });
    }
}
