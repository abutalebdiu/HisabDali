<?php

namespace App\Modules\FarmerCredits\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\FarmerCredits\Models\FarmerBatch;
use App\Modules\FarmerCredits\Models\FarmerFarm;
use App\Modules\FarmerCredits\Support\CreditSales;
use App\Modules\FarmerCredits\Support\FarmerBatches;
use App\Modules\FarmerCredits\Support\FarmerBook;
use App\Modules\FarmerCredits\Support\Farmers;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M60 A feed shop with goods in the store, for the tests. It is 22 December 2026, noon. Added by hand (batch 36). */
trait FeedShopSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2026-12-22 12:00');
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class]);
        [$this->user, $this->business] = $this->owner('feed');
        BusinessBooks::setUp($this->business);
        $this->shopOn($this->business);
    }

    protected function shopOn(Business $business): void
    {
        foreach (['M60', 'M09', 'M11', 'M12', 'M14'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }
    }

    /** Feed by the kilo in bags of 50, at ৳60 a kilo; 2,000 kg in the store. */
    protected function goods(string $name = 'ব্রয়লার গ্রোয়ার', string $kg = '2000', array $data = []): Item
    {
        $unit = fn (string $key) => Unit::query()->where('key', $key)->value('id');
        $item = new Item;
        $item->forceFill($data + ['business_id' => $this->business->id, 'item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->where('status', 'active')->value('id'), 'base_unit_id' => $unit('kg'), 'pack_unit_id' => $unit('bag'), 'pack_factor' => '50', 'sell_price' => '60', 'track_stock' => true])->save();
        Adjustments::create($this->business, 'adjust_in', ['item_id' => $item->id, 'store_id' => (string) Stores::ensureDefault($this->business)->id, 'qty' => $kg, 'unit_id' => $unit('kg'), 'rate' => '50', 'date' => '2026-11-01', 'reason' => 'পরীক্ষার মাল এলো'], Posting::ONLINE, $this->user->id);

        return $item->refresh();
    }

    protected function farmer(string $name = 'রহিম পোল্ট্রি', array $data = []): FarmerFarm
    {
        return Farmers::add($this->business, $data + ['party_name' => $name, 'keeps' => 'poultry'], (string) $this->user->id);
    }

    protected function batch(FarmerFarm $farm, array $data = []): FarmerBatch
    {
        return FarmerBatches::add($farm, $data + ['name' => 'ব্রয়লার এক', 'started_on' => '2026-11-10', 'sells_on' => '2026-12-20'], (string) $this->user->id);
    }

    /** Bags on credit at ৳3,000 each. */
    protected function give(FarmerBatch $batch, Item $item, string $bags, string $day = '2026-12-01', array $data = []): Voucher
    {
        return CreditSales::give($this->business, $batch, $data + ['form_key' => (string) Str::uuid(), 'done_on' => $day, 'lines' => [['what' => $item->id.':'.$item->pack_unit_id, 'qty' => $bags]]], (string) $this->user->id);
    }

    protected function counterSale(FarmerFarm $farm, Item $item, string $kg, string $day = '2026-12-02'): Voucher
    {
        return SalesService::createSale($this->business, ['voucher_date' => $day, 'party_id' => (string) $farm->party_id, 'items' => [['item_id' => $item->id, 'unit_id' => $item->base_unit_id, 'qty' => $kg, 'rate' => '60', 'stock_location_id' => (string) Stores::ensureDefault($this->business)->id]]], (string) $this->user->id)[0];
    }

    protected function money(FarmerFarm $farm, string $taka, string $day = '2026-12-15'): Voucher
    {
        return SalesService::createCollection($this->business, ['party_id' => (string) $farm->party_id, 'voucher_date' => $day, 'payments' => [['account_id' => $this->cash(), 'amount' => $taka]]], (string) $this->user->id);
    }

    protected function cash(): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', '1010')->value('id');
    }

    /** What is owed, what is for no batch, and what is left of each batch by name, in taka. @return array{0: int, 1: int, 2: array<string, int>} */
    protected function standing(FarmerFarm $farm): array
    {
        $of = FarmerBook::farms($this->business, collect([$farm]))[(string) $farm->id];
        $left = [];

        foreach ($of['batches'] as $r) {
            $left[$r['batch']->name] = intdiv($r['left'], 100);
        }
        $this->assertSame(max(0, $of['owed']), $of['other'] + array_sum(array_column($of['batches'], 'left')), 'The batches and the rest are the whole debt.');
        ksort($left);

        return [intdiv($of['owed'], 100), intdiv($of['other'], 100), $left];
    }
}
