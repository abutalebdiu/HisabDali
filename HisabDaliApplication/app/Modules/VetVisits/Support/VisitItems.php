<?php

namespace App\Modules\VetVisits\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M78.02, M78.04 The rows of the product list (type service) a visit is billed with, so that sales, VAT and reports know what was sold; their income is 4990. Made when first needed, as Repairs\Support\RepairItems does. Added by hand (batch 45). */
final class VisitItems
{
    /** Which row a kind of fee stands on. */
    public const OF = ['clinic' => 'visit', 'again' => 'visit', 'further' => 'visit', 'farm' => 'farm', 'way' => 'way', 'work' => 'work'];

    public static function get(Business $business, string $kind): Item
    {
        $which = self::OF[$kind];

        return DB::transaction(function () use ($business, $which) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $ids = (array) VetSettings::of($row)['items'];
            $item = Str::isUuid($ids[$which] ?? null) ? Item::query()->withoutGlobalScope('business')->where('business_id', $row->getKey())->find($ids[$which]) : null;

            if ($item === null) {
                $item = new Item(['item_type' => 'service', 'track_stock' => false, 'name' => (string) __('vet_visits.items.'.$which, [], 'bn'), 'name_en' => (string) __('vet_visits.items.'.$which, [], 'en'), 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id')]);
                $item->forceFill(['business_id' => $row->getKey()])->save();
                VetSettings::save($business, ['items' => [$which => (string) $item->getKey()] + $ids]);
            }

            // What a bill needs is always there: one that was archived on the page of products is taken into use again.
            $item->isArchived() && $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();

            return $item;
        });
    }
}
