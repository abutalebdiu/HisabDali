<?php

namespace App\Modules\Lots\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Support\LotService;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\Lots\Support\StockAlerts;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Local demo lots (M09.03, M09.04) for "রহিম ট্রেডার্স" (PortalDemoSeeder):
 * ইউরিয়া সার keeps lots and expiry dates from now on (its earlier stock
 * stays "লট ছাড়া", MSG-M09.03-16) and gets a new lot; two new input
 * items, ধানের বীজ (ব্রি ধান ২৮) and কার্বেন্ডাজিম ছত্রাকনাশক, come in
 * through stock papers (adjust in, through StockService, so every lot is
 * made by LotTracker) and their lots get expiry dates through LotService:
 * one lot of seed expires within the warning window and one packet lot of
 * the fungicide has expired. Then today's stock check runs once, so the
 * alerts page and the dashboard card have rows. Harvest lots come from
 * HarvestDemoSeeder (the Lots migrations make HarvestService keep lots).
 *
 * Run after StockDemoSeeder, HarvestDemoSeeder and SalesDemoSeeder. Safe to
 * run again: a business that already has the fungicide item is left alone.
 */
class LotDemoSeeder extends Seeder
{
    private const FUNGICIDE = 'কার্বেন্ডাজিম ছত্রাকনাশক';

    private const SEED = 'ধানের বীজ (ব্রি ধান ২৮)';

    public function run(): void
    {
        if (! LotTracker::ready()) {
            $this->command?->warn('LotDemoSeeder: the lot tables are missing; run the migrations first.');

            return;
        }

        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->first();

        if (! $shop || $shop->status !== 'active') {
            $this->command?->warn('LotDemoSeeder: রহিম ট্রেডার্স is missing or not active; no demo lots.');

            return;
        }

        if (Item::withoutGlobalScope('business')->where('business_id', $shop->id)->where('name', self::FUNGICIDE)->exists()) {
            return;
        }

        $owner = User::query()->where('mobile', '+8801711000001')->value('id');
        $membership = Membership::withoutGlobalScope('business')->where('business_id', $shop->id)->where('user_id', $owner)->first();
        if ($membership) {
            CurrentBusiness::set($shop, $membership);
        }

        $unit = fn (string $key) => (string) Unit::where('key', $key)->value('id');
        $category = fn (string $key) => ProductCategory::where('key', $key)->value('id');
        $store = Stores::ensureDefault($shop);
        $today = CarbonImmutable::now('Asia/Dhaka');
        $lotDay = min('2026-12-01', $today->toDateString());

        // Items: the urea already there, plus two inputs with an expiry date.
        $urea = Item::withoutGlobalScope('business')->where('business_id', $shop->id)->where('name', 'ইউরিয়া সার')->first();
        $seed = $this->item($shop, self::SEED, $category('seed'), $unit('kg'), null, null, 85, 95, 20, 'বীজ-২৮-নমুনা');
        $fungicide = $this->item($shop, self::FUNGICIDE, $category('pesticide'), $unit('piece'), null, null, 120, 140, 10, 'বালাই-৫০-নমুনা');

        foreach (array_filter([$urea, $seed, $fungicide]) as $item) {
            LotService::setTracking($shop, $item, true, true, $owner);
        }

        // [item, quantity, unit, rate per unit, expiry, made on, note]
        $soon = $today->addDays(20)->toDateString();
        $past = CarbonImmutable::parse($lotDay)->addDays(3);
        $lots = [
            [$urea, '20', 'bag', '1350', '2027-11-30', '2026-10-15', 'যমুনা সার কারখানার চালান'],
            [$seed, '25', 'kg', '85', $soon, '2026-06-01', 'আগের মৌসুমের বীজ; আগে বিক্রি করুন'],
            [$seed, '40', 'kg', '85', '2027-06-30', '2026-11-10', 'নতুন বীজ'],
            [$fungicide, '12', 'piece', '120', '2027-09-30', '2026-09-01', null],
        ];
        // An expired packet lot only when its expiry can be after the lot date and before today.
        if ($past->toDateString() < $today->toDateString()) {
            $lots[] = [$fungicide, '6', 'piece', '110', $past->toDateString(), '2024-12-01', 'পুরনো প্যাকেট; বিক্রি করবেন না'];
        }

        foreach ($lots as [$item, $qty, $unitKey, $rate, $expires, $made, $note]) {
            if (! $item) {
                $this->command?->warn('LotDemoSeeder: an item is missing; one lot skipped.');

                continue;
            }

            $entry = Adjustments::create($shop, 'adjust_in', [
                'item_id' => $item->id, 'store_id' => $store->id, 'qty' => $qty, 'unit_id' => $unit($unitKey),
                'rate' => $rate, 'date' => $lotDay, 'reason' => 'নমুনা লট: '.$item->name,
            ], Posting::SYSTEM, $owner);

            $lot = Lot::withoutGlobalScope('business')->where('business_id', $shop->id)
                ->where('source_ref_type', $entry->getMorphClass())->where('source_ref_id', (string) $entry->getKey())
                ->first();

            if ($lot) {
                LotService::update($lot, ['expires_on' => $expires, 'made_on' => min($made, $lotDay), 'notes' => $note], (int) $lot->version, $owner);
            }
        }

        StockAlerts::runFor($shop->refresh(), $today->toDateString());

        CurrentBusiness::clear();
    }

    private function item(Business $shop, string $name, ?string $categoryId, string $baseUnit, ?string $packUnit, ?string $packFactor, float $buy, float $sell, float $low, string $registration): Item
    {
        $item = new Item([
            'item_type' => 'input', 'name' => $name, 'category_id' => $categoryId,
            'base_unit_id' => $baseUnit, 'pack_unit_id' => $packUnit, 'pack_factor' => $packFactor,
            'buy_price' => $buy, 'sell_price' => $sell, 'track_stock' => true, 'low_stock_qty' => $low,
            'registration_no' => $registration,
        ]);
        $item->forceFill(['business_id' => $shop->id]);
        $item->save();

        return $item;
    }
}
