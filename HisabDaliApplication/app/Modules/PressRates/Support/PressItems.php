<?php

namespace App\Modules\PressRates\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M46.02 "ছাপার কাজ": the one row of the product list (type service) that
 * quotations and invoices of a press are written with, made when it is first
 * needed. VAT of printing is set on this item by the business. An item that
 * was archived is taken into use again. Added by hand (batch 28).
 */
final class PressItems
{
    public static function work(Business $business): Item
    {
        return DB::transaction(function () use ($business) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $id = PressSettings::of($row)['item_id'];
            $all = fn () => Item::query()->withoutGlobalScope('business')->where('business_id', $row->getKey());
            $item = Str::isUuid($id) ? $all()->find($id) : null;

            if ($item === null) {
                $name = (string) __('press_rates.item', [], 'bn');
                $item = $all()->where('item_type', 'service')->where('name', $name)->orderBy('created_at')->first();

                if ($item === null) {
                    $item = new Item(['item_type' => 'service', 'track_stock' => false, 'name' => $name, 'name_en' => (string) __('press_rates.item', [], 'en'), 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => (string) Unit::query()->where('key', 'piece')->value('id')]);
                    $item->forceFill(['business_id' => $row->getKey()])->save();
                }

                PressSettings::save($business, ['item_id' => (string) $item->getKey()]);
            }

            $item->isArchived() && $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();

            return $item;
        });
    }
}
