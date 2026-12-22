<?php

namespace App\Modules\Pos\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Sync\Support\SyncGate;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A shop with module M14 on, its main outlet, one item with 100 kg in the
 * store (cost ৳80, price ৳110) and the cash account, for the M14.05 and
 * M14.06 tests. Written by hand (batch 10); not run in the build box (no
 * vendor/).
 */
abstract class PosTestCase extends TestCase
{
    use RefreshDatabase;

    protected Business $business;

    protected string $ownerId;

    protected Item $item;

    protected string $cash;

    protected Outlet $outlet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([PlatformModuleSeeder::class, UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ModuleCatalog::flush();
        SyncEntities::flush();
        SyncGate::flush();

        $owner = $this->signInOwner('retail');
        $this->business = $owner['business'];
        $this->ownerId = (string) $owner['user']->id;
        BusinessBooks::setUp($this->business);
        BusinessModule::updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M14'], ['enabled' => true]);

        $this->item = new Item;
        $this->item->forceFill([
            'business_id' => $this->business->id, 'item_type' => 'goods', 'name' => 'মসুর ডাল', 'code' => 'DAL001',
            'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $this->kg(),
            'buy_price' => 80, 'sell_price' => 110, 'track_stock' => true, 'status' => Item::ACTIVE,
        ])->save();
        OpeningStock::create($this->business, [[
            'item_id' => $this->item->id, 'store_id' => Stores::ensureDefault($this->business)->id, 'qty' => '100', 'unit_id' => $this->kg(), 'rate' => '80',
        ]], now()->toDateString(), userId: $this->ownerId);

        $this->cash = (string) SalesBook::cashAccountId($this->business);
        $this->outlet = PosOutlets::ensureDefault($this->business, $this->ownerId);
    }

    protected function kg(): string
    {
        return (string) Unit::where('key', 'kg')->value('id');
    }

    protected function customer(string $name = 'নাসির'): Party
    {
        $party = new Party(['name' => $name]);
        $party->business_id = $this->business->id;
        $party->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party;
    }

    /** 2 kg at ৳110 = ৳220, paid in full in cash. */
    protected function bill(array $over = []): array
    {
        return array_replace([
            'kind' => 'retail',
            'party_id' => null,
            'items' => [['item_id' => $this->item->id, 'unit_id' => $this->kg(), 'qty' => '2', 'rate' => '110', 'discount_type' => 'amount', 'discount_value' => null]],
            'bill_discount_type' => 'amount',
            'bill_discount_value' => null,
            'payments' => [['account_id' => $this->cash, 'amount' => '220']],
            'auto_pay' => false,
        ], $over);
    }

    protected function sales(): \Illuminate\Database\Eloquent\Builder
    {
        return Voucher::query()->where('voucher_type', 'sale');
    }
}
