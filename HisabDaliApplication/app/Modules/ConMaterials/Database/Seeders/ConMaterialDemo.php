<?php

namespace App\Modules\ConMaterials\Database\Seeders;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\ConCosts\Support\Costs;
use App\Modules\ConMaterials\Models\ConMaterialPaper;
use App\Modules\ConMaterials\Support\Materials;
use App\Modules\ConProjects\Database\Seeders\ContractorDemoSeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use Carbon\CarbonImmutable;

/** Local demo for M45.02 and M45.04, called by ContractorDemoSeeder: three materials marked "নমুনা", goods sent and used, and some costs of the sites. Prices and quantities are invented. Does nothing when something is written. Added by hand (batch 28). */
final class ConMaterialDemo
{
    public static function fill(Business $business): void
    {
        $units = Unit::query()->whereIn('key', ['kg', 'bag', 'piece'])->pluck('id', 'key');
        $category = ProductCategory::query()->where('status', 'active')->value('id');
        $school = ContractorDemoSeeder::project($business, ContractorDemoSeeder::SCHOOL);
        $house = ContractorDemoSeeder::project($business, ContractorDemoSeeder::HOUSE);

        if ($category === null || $units->count() < 2 || $school === null || $house === null || ConMaterialPaper::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $by = (string) $business->owner_id;
        $today = CarbonImmutable::now('Asia/Dhaka');
        $day = fn (int $ago) => $today->subDays($ago)->toDateString();
        $store = (string) Stores::ensureDefault($business)->getKey();
        $items = [];

        foreach (['নমুনা: রড' => ['kg', '5000', '90'], 'নমুনা: সিমেন্ট' => ['bag', '400', '500'], 'নমুনা: ইট' => ['piece', '9000', '12']] as $name => [$unit, $qty, $rate]) {
            if (! isset($units[$unit])) {
                continue;
            }

            $item = new Item;
            $item->forceFill(['business_id' => $business->getKey(), 'item_type' => 'goods', 'name' => $name, 'category_id' => $category, 'base_unit_id' => $units[$unit], 'track_stock' => true, 'track_lots' => false, 'status' => Item::ACTIVE])->save();
            OpeningStock::create($business, [['item_id' => (string) $item->getKey(), 'store_id' => $store, 'qty' => $qty, 'unit_id' => (string) $units[$unit], 'rate' => $rate]], $day(50), userId: $by);
            $items[] = (string) $item->getKey();
        }

        $rows = fn (string ...$qtys) => array_map(fn (string $id, string $q) => ['item_id' => $id, 'qty' => $q], array_slice($items, 0, count($qtys)), array_slice($qtys, 0, count($items)));
        Materials::send($school, ['store_id' => $store, 'day' => $day(15), 'used' => false, 'carried_by' => 'নমুনা চালক', 'vehicle' => 'নমুনা ট্রাক', 'rows' => $rows('2000', '150', '4000')], $by);
        Materials::use($school, ['day' => $day(8), 'note' => 'ভিত্তি ঢালাই', 'rows' => $rows('900', '70', '1500')], $by);
        Materials::use($school, ['day' => $day(1), 'rows' => $rows('150', '12')], $by);
        Materials::send($house, ['store_id' => $store, 'day' => $day(6), 'used' => true, 'rows' => $rows('300', '40')], $by);

        $cash = SalesBook::cashAccountId($business);
        $cost = fn ($project, array $data) => Costs::create($project, $data + ['payment_account_id' => $cash], $by);
        // The hire shop may be there already, when the tables were rolled back and made again.
        $shop = 'নমুনা যন্ত্র ভাড়া ঘর';
        $there = \App\Modules\Parties\Models\Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name', $shop)->value('id');
        $cost($school, ['kind' => 'hire', 'what' => 'মাটি কাটা', 'machine' => 'এক্সকাভেটর', 'qty' => '10', 'per' => 'hour', 'rate_paisa' => 200000, 'paid_paisa' => 1000000, 'party_id' => $there, 'party_name' => $there ? null : $shop, 'day' => $day(30)]);
        $cost($school, ['kind' => 'other', 'what' => 'সাইটের পানি ও বিদ্যুৎ', 'amount_paisa' => 420000, 'day' => $day(5)]);
        $cost($house, ['kind' => 'material', 'what' => 'পেরেক, তার, পলিথিন', 'amount_paisa' => 285000, 'day' => $day(4)]);
        $cost($house, ['kind' => 'hire', 'what' => '', 'machine' => 'মিক্সার মেশিন', 'qty' => '2', 'per' => 'day', 'rate_paisa' => 150000, 'day' => $day(2)]);
    }
}
