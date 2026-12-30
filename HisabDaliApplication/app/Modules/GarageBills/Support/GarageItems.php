<?php

namespace App\Modules\GarageBills\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BooksLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M84.03 The two rows of the product list (type service) a garage bills with
 * beside its parts: labour (income of services, 4010), and parts brought from
 * another shop (sale of goods, 4020: isOutside() is asked by
 * Sales\Support\LedgerLines). Made when first needed, kept as
 * businesses.settings "garage_items", as RepairItems does. Added by hand (batch 47).
 */
final class GarageItems
{
    public const ALL = ['labour', 'outside'];

    private const KEY = 'garage_items';

    public static function get(Business $business, string $which): Item
    {
        $find = function (array $ids) use ($business, $which): ?Item {
            return Str::isUuid($ids[$which] ?? null) ? Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($ids[$which]) : null;
        };

        // As a rule it is there: no lock for it.
        if (($there = $find(self::ids($business))) !== null && ! $there->isArchived()) {
            return $there;
        }

        return DB::transaction(function () use ($business, $which, $find) {
            BooksLock::take((string) $business->getKey());
            $row = Business::query()->whereKey($business->getKey())->firstOrFail();
            $ids = self::ids($row);
            $item = $find($ids);

            if ($item === null) {
                $item = new Item(['item_type' => 'service', 'track_stock' => false, 'name' => (string) __('garage_bills.items.'.$which, [], 'bn'), 'name_en' => (string) __('garage_bills.items.'.$which, [], 'en'), 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id')]);
                $item->forceFill(['business_id' => $row->getKey()])->save();
                $row->forceFill(['settings' => [self::KEY => [$which => (string) $item->getKey()] + $ids] + (array) ($row->settings ?? [])])->save();
                $business->setRawAttributes($row->getAttributes(), true);
            }

            // What a bill needs is always there: one that was archived on the page of products is taken into use again.
            $item->isArchived() && $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();

            return $item;
        });
    }

    /** Is this row of the product list a part that was brought from another shop? */
    public static function isOutside(Business $business, string $itemId): bool
    {
        return (self::ids($business)['outside'] ?? null) === $itemId;
    }

    /** @return array<string, string> */
    public static function ids(Business $business): array
    {
        return array_filter((array) (($business->settings ?? [])[self::KEY] ?? []), is_string(...));
    }
}
