<?php

namespace App\Modules\Stock\Database\Seeders;

use App\Models\Business;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\StockBackfill;
use App\Modules\Stock\Support\Stores;
use Illuminate\Database\Seeder;

/**
 * Local demo stock (M09.01, M09.02, M13.07) for "রহিম ট্রেডার্স"
 * (PortalDemoSeeder): the main store "বাড়ি" plus "দোকান" and
 * "হাটের গুদাম"; the BN-11 opening stock of the sample products turned
 * into one opening paper (OS-…, Dr 1200 / Cr 3030); then rice, oil and
 * urea moved between stores, broken eggs (damage, 5230), a lentil count
 * that found 2 kg less (5910) and a bag of sugar found (adjust in with a
 * cost, since sugar had none: MSG-M09.02-04).
 *
 * Every other business gets its main store. Run after PortalDemoSeeder and
 * LedgerDemoSeeder. Safe to run again: a business that already has stock
 * papers is left alone.
 */
class StockDemoSeeder extends Seeder
{
    public function run(): void
    {
        Business::query()->orderBy('created_at')->each(fn (Business $b) => Stores::ensureDefault($b));

        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->first();

        if (! $shop || $shop->status !== 'active') {
            $this->command?->warn('StockDemoSeeder: রহিম ট্রেডার্স is missing or not active; no demo stock.');

            return;
        }

        if (StockEntry::withoutGlobalScope('business')->where('business_id', $shop->id)->exists()) {
            return;
        }

        $owner = User::query()->where('mobile', '+8801711000001')->value('id');
        $home = Stores::ensureDefault($shop);
        $shopStore = $this->store($shop, 'দোকান', 'own_store', 'বাজার রোড, সাভার', $owner);
        $market = $this->store($shop, 'হাটের গুদাম', 'rented_store', 'সাভার বাজার', $owner);

        StockBackfill::forBusiness($shop, $owner);

        $item = fn (string $name) => Item::withoutGlobalScope('business')->where('business_id', $shop->id)->where('name', $name)->first();
        $unit = fn (string $key) => (string) Unit::where('key', $key)->value('id');
        $today = now('Asia/Dhaka')->toDateString();
        $day = fn (string $date) => min($date, $today);

        $papers = [
            ['transfer', 'মিনিকেট চাল', ['store_id' => $home->id, 'to_store_id' => $shopStore->id, 'qty' => '4', 'unit_id' => $unit('bag'), 'date' => $day('2026-12-03'), 'reason' => 'দোকানে বিক্রির জন্য']],
            ['transfer', 'সয়াবিন তেল ৫ লিটার', ['store_id' => $home->id, 'to_store_id' => $shopStore->id, 'qty' => '12', 'unit_id' => $unit('piece'), 'date' => $day('2026-12-03'), 'reason' => null]],
            ['transfer', 'ইউরিয়া সার', ['store_id' => $home->id, 'to_store_id' => $market->id, 'qty' => '10', 'unit_id' => $unit('bag'), 'date' => $day('2026-12-04'), 'reason' => 'হাটের দিনে বিক্রির জন্য']],
            ['damage', 'ডিম (লাল)', ['store_id' => $home->id, 'qty' => '3', 'unit_id' => $unit('hali'), 'date' => $day('2026-12-05'), 'reason' => 'আনার সময় ভেঙে গেছে']],
            ['count', 'মসুর ডাল (মোটা)', ['store_id' => $home->id, 'qty' => '78', 'unit_id' => $unit('kg'), 'date' => $day('2026-12-08'), 'reason' => 'মাসের শেষে গুনে কম পাওয়া গেছে']],
            ['adjust_in', 'চিনি', ['store_id' => $shopStore->id, 'qty' => '1', 'unit_id' => $unit('bag'), 'rate' => '6000', 'date' => $day('2026-12-09'), 'reason' => 'আগের চালানের এক বস্তা হিসাবে বাদ পড়েছিল']],
        ];

        foreach ($papers as [$kind, $name, $data]) {
            $found = $item($name);

            if (! $found) {
                $this->command?->warn("StockDemoSeeder: item {$name} not found; skipped.");

                continue;
            }

            Adjustments::create($shop, $kind, ['item_id' => $found->id] + $data, Posting::SYSTEM, $owner);
        }
    }

    private function store(Business $business, string $name, string $kind, string $address, ?string $owner): StockLocation
    {
        $store = StockLocation::withoutGlobalScope('business')->where('business_id', $business->id)->where('name', $name)->first();

        if ($store) {
            return $store;
        }

        $store = new StockLocation(['name' => $name, 'kind' => $kind, 'address' => $address]);
        $store->business_id = $business->id;
        $store->created_by = $owner;
        $store->save();

        return $store;
    }
}
