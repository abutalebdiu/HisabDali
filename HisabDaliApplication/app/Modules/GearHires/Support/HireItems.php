<?php

namespace App\Modules\GearHires\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\EventGears\Support\GearSettings;
use App\Modules\Items\Models\Item;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M68.05 The services a bill of things lent is made of (rent, carrying, broken and missing things), in the list of products and made with the first bill, so that sales, VAT and reports know what was sold. The things themselves are never goods. Pattern EventMoney\Support\EventItems. Added by hand (batch 41). */
final class HireItems
{
    public const RENT = 'rent';

    public const CARRY = 'carry';

    public const DAMAGE = 'damage';

    public static function of(Business $business, string $kind): Item
    {
        $there = self::find($business, $kind);

        if ($there !== null && ! $there->isArchived()) {
            return $there;
        }

        return DB::transaction(function () use ($business, $kind) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $item = self::find($row, $kind);

            if ($item === null) {
                $item = new Item(['item_type' => 'service', 'track_stock' => false, 'name' => (string) __('gear_hires.items.'.$kind, [], 'bn'), 'name_en' => (string) __('gear_hires.items.'.$kind, [], 'en'), 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id')]);
                $item->forceFill(['business_id' => $row->getKey()])->save();
                GearSettings::saveItems($business, [$kind => (string) $item->getKey()]);
            }

            // Archived on the page of products: a bill needs it again.
            $item->isArchived() && $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();

            return $item;
        });
    }

    /** Ids of those that were made. @return array<string, string> kind => item id */
    public static function ids(Business $business): array
    {
        return array_filter(GearSettings::items($business), Str::isUuid(...));
    }

    private static function find(Business $business, string $kind): ?Item
    {
        $id = self::ids($business)[$kind] ?? null;

        return $id === null ? null : Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($id);
    }
}
