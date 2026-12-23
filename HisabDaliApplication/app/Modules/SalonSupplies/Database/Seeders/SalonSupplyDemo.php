<?php

namespace App\Modules\SalonSupplies\Database\Seeders;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonSupplies\Models\ServiceSupply;
use App\Modules\SalonSupplies\Support\Recipes;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Stores;
use Illuminate\Support\Carbon;

/** Local demo for M42.05, called by SalonDemoSeeder before the bills: two items marked "নমুনা" and what three services take of them. Quantities and prices are invented. Does nothing when something is written. Added by hand (batch 26). */
final class SalonSupplyDemo
{
    public static function fill(Business $business): void
    {
        $units = Unit::query()->whereIn('key', ['litre', 'ml', 'kg', 'gram'])->pluck('id', 'key');
        $category = ProductCategory::query()->where('status', 'active')->value('id');

        if ($category === null || $units->count() < 4 || ServiceSupply::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $by = (string) $business->owner_id;
        $items = [];

        foreach (['নমুনা: ফেস ক্রিম' => ['kg', '900'], 'নমুনা: শ্যাম্পু' => ['litre', '600']] as $name => [$unit, $rate]) {
            $item = new Item;
            $item->forceFill(['business_id' => $business->getKey(), 'item_type' => 'goods', 'name' => $name, 'category_id' => $category, 'base_unit_id' => $units[$unit], 'track_stock' => true, 'track_lots' => false])->save();
            Adjustments::create($business, 'adjust_in', ['item_id' => $item->getKey(), 'store_id' => (string) Stores::ensureDefault($business)->getKey(), 'qty' => '2', 'unit_id' => $units[$unit], 'rate' => $rate, 'date' => Carbon::now('Asia/Dhaka')->toDateString(), 'reason' => 'নমুনা মজুদ (ডেমো)'], userId: $by);
            $items[] = (string) $item->getKey();
        }

        $services = Services::active($business)->keyBy(fn (SalonService $s) => $s->name_bn);

        foreach (['ফেসিয়াল' => [0, '25', 'gram'], 'হেয়ার স্পা' => [1, '30', 'ml'], 'চুল কাটা (নারী)' => [1, '10', 'ml']] as $name => [$i, $qty, $unit]) {
            isset($services[$name]) && Recipes::save($services[$name], [['item_id' => $items[$i], 'qty' => $qty, 'unit_id' => (string) $units[$unit]]], $by);
        }
    }
}
