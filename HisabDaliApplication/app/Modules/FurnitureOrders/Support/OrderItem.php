<?php

namespace App\Modules\FurnitureOrders\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M71.01 The service a bill of an order is made of, in the list of products and made with the first bill, so that sales, VAT and reports know what was sold (pattern EventMoney\Support\EventItems). Each line has its own name. Added by hand (batch 42). */
final class OrderItem
{
    public static function of(Business $business): Item
    {
        $there = self::find($business);

        if ($there !== null && ! $there->isArchived()) {
            return $there;
        }

        return DB::transaction(function () use ($business) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $item = self::find($row);

            if ($item === null) {
                $item = new Item(['item_type' => 'service', 'track_stock' => false, 'name' => (string) __('furniture_orders.item', [], 'bn'), 'name_en' => (string) __('furniture_orders.item', [], 'en'), 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id')]);
                $item->forceFill(['business_id' => $row->getKey()])->save();
                FurnitureSettings::save($business, ['item' => (string) $item->getKey()]);
            }

            // Archived on the page of products: a bill needs it again.
            $item->isArchived() && $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();

            return $item;
        });
    }

    /** Its id, or null while there was no bill. */
    public static function id(Business $business): ?string
    {
        $id = FurnitureSettings::of($business)['item'] ?? null;

        return is_string($id) && Str::isUuid($id) ? $id : null;
    }

    private static function find(Business $business): ?Item
    {
        $id = self::id($business);

        return $id === null ? null : Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($id);
    }
}
