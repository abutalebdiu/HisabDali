<?php

namespace App\Modules\SiteDeliveries\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\SiteDeliveries\Models\SiteDelivery;
use Illuminate\Support\Facades\DB;

/** M64.03 The service "vehicle hire" in the product list, so that memo, VAT and reports know what the customer paid for. Made when it is first needed; one that was archived is taken into use again. Added by hand (batch 38). */
final class HireItem
{
    public static function of(Business $b): Item
    {
        return DB::transaction(function () use ($b) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $mine = fn () => Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_type', 'service');
            // The one of the last bill, whatever it is called by now; else one with this name.
            $sale = SiteDelivery::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereNotNull('hire_sale_id')->latest()->value('hire_sale_id');
            $item = ($sale === null ? null : $mine()->find(VoucherLine::query()->withoutGlobalScope('business')->where('voucher_id', $sale)->where('line_kind', VoucherLine::ITEM)->value('item_id')))
                ?? $mine()->orderBy('created_at')->get()->first(fn (Item $i) => Item::normalizeName($i->name) === Item::normalizeName((string) __('site_deliveries.hire.item', [], 'bn')));

            if ($item === null) {
                $item = new Item(['item_type' => 'service', 'track_stock' => false, 'name' => (string) __('site_deliveries.hire.item', [], 'bn'), 'name_en' => (string) __('site_deliveries.hire.item', [], 'en'), 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => (string) Unit::query()->where('key', 'piece')->value('id')]);
                $item->forceFill(['business_id' => $b->getKey()])->save();
            }

            $item->isArchived() && $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();

            return $item;
        });
    }
}
