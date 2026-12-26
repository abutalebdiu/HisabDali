<?php

namespace App\Modules\Repairs\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M63.03 The rows of the product list (type service) a repair is billed with: the work, the fee for looking, a part in words; so memos, VAT and reports know what was sold. Made when first needed, as TailorItems does. Added by hand (batch 38). */
final class RepairItems
{
    public const ALL = ['work', 'look', 'part'];

    public static function get(Business $business, string $which): Item
    {
        return DB::transaction(function () use ($business, $which) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $ids = (array) RepairSettings::of($row)['items'];
            $item = Str::isUuid($ids[$which] ?? null) ? Item::query()->withoutGlobalScope('business')->where('business_id', $row->getKey())->find($ids[$which]) : null;

            if ($item === null) {
                $item = new Item(['item_type' => 'service', 'track_stock' => false, 'name' => (string) __('repairs.items.'.$which, [], 'bn'), 'name_en' => (string) __('repairs.items.'.$which, [], 'en'), 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id')]);
                $item->forceFill(['business_id' => $row->getKey()])->save();
                RepairSettings::save($business, ['items' => [$which => (string) $item->getKey()] + $ids]);
            }

            // What a bill needs is always there: one that was archived on the page of products is taken into use again.
            $item->isArchived() && $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();

            return $item;
        });
    }
}
