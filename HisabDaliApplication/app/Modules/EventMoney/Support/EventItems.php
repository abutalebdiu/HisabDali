<?php

namespace App\Modules\EventMoney\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\EventBookings\Models\EventBookingLine;
use App\Modules\EventBookings\Support\EventSettings;
use App\Modules\Items\Models\Item;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M68.03 The services a bill of an event is made of (rent of a hall, menu and decoration, other things), in the list of products and made with the first bill, so that sales, VAT and reports know what was sold (pattern ColdRents\Support\RentItem). Added by hand (batch 40). */
final class EventItems
{
    public const KINDS = [EventBookingLine::HALL, EventBookingLine::PACKAGE, EventBookingLine::EXTRA];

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
                $item = new Item(['item_type' => 'service', 'track_stock' => false, 'name' => (string) __('event_money.items.'.$kind, [], 'bn'), 'name_en' => (string) __('event_money.items.'.$kind, [], 'en'), 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id')]);
                $item->forceFill(['business_id' => $row->getKey()])->save();
                EventSettings::save($business, ['items' => [$kind => (string) $item->getKey()] + EventSettings::of($row)['items']]);
            }

            // Archived on the page of products: a bill needs it again.
            $item->isArchived() && $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();

            return $item;
        });
    }

    /** Ids of those that were made. @return array<string, string> kind => item id */
    public static function ids(Business $business): array
    {
        return array_filter(array_map(fn ($id) => Str::isUuid($id) ? (string) $id : null, EventSettings::of($business)['items']));
    }

    private static function find(Business $business, string $kind): ?Item
    {
        $id = self::ids($business)[$kind] ?? null;

        return $id === null ? null : Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($id);
    }
}
