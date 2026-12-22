<?php

namespace App\Modules\SellerOrders\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Listings\Support\Listings;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Sellers\Tests\SellerTestSetup;
use App\Modules\Settings\ShopRules;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;

/**
 * A verified seller in Savar, Dhaka with 100 kg of lentils on sale online:
 * ৳110 a kg, from 1 kg. Added by hand (batch 12).
 */
trait SellerOrderTestSetup
{
    use SellerTestSetup;

    private array $owner;

    private Business $business;

    private string $ownerId;

    private Item $item;

    private StockLocation $store;

    private OnlineListing $listing;

    private function setUpSeller(): void
    {
        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        // The buyer's code (M19.02, batch 14) has its own tests in the Delivery module.
        ShopRules::fake(['door_code' => false]);
        PublicListings::forget();

        $this->owner = $this->seller();
        $this->business = $this->owner['business'];
        $this->business->forceFill(['district' => 'dhaka', 'upazila' => 'সাভার'])->save();
        $this->ownerId = (string) $this->owner['user']->id;
        BusinessBooks::setUp($this->business);
        $this->store = Stores::ensureDefault($this->business);
        $this->approveSeller($this->business, $this->owner['user'], User::factory()->create());

        $this->item = $this->makeItem('মসুর ডাল');
        $this->listing = $this->makeListing($this->item);
    }

    protected function tearDown(): void
    {
        ShopRules::fake(null);
        parent::tearDown();
    }

    private function kg(): string
    {
        return (string) Unit::where('key', 'kg')->value('id');
    }

    private function makeItem(string $name, int $kg = 100): Item
    {
        $item = new Item;
        $item->forceFill([
            'business_id' => $this->business->id, 'item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'),
            'base_unit_id' => $this->kg(), 'buy_price' => 80, 'sell_price' => 110, 'track_stock' => true, 'status' => Item::ACTIVE,
        ])->save();
        OpeningStock::create($this->business, [[
            'item_id' => $item->id, 'store_id' => $this->store->id, 'qty' => (string) $kg, 'unit_id' => $this->kg(), 'rate' => '80',
        ]], now('Asia/Dhaka')->toDateString(), userId: $this->ownerId);

        return $item;
    }

    /** On sale at once, past the photo and review steps that are not tested here. */
    private function makeListing(Item $item, array $fields = [], array $row = []): OnlineListing
    {
        [$listing] = Listings::draftFor($this->business, $item, $this->ownerId);
        Listings::save($this->business, $listing, array_replace(['name' => $item->name, 'sale_scope' => 'country', 'category_id' => ProductCategory::query()->where('key', 'other')->value('id')], $fields), [array_replace([
            'item_id' => (string) $item->id, 'unit_id' => $this->kg(), 'label' => null, 'price' => '110', 'min_order' => '1', 'order_step' => '1', 'max_order' => null,
            'tiers' => [], 'mode' => 'shared', 'online_qty' => null, 'safety' => '0',
        ], $row)], $this->ownerId);
        $listing->refresh()->forceFill(['status' => OnlineListing::LIVE, 'first_live_at' => now(), 'live_at' => now()])->save();
        ListingRefresh::listing($this->business, $listing);
        PublicListings::forget();

        return $listing->refresh();
    }

    private function line(int $kg, ?OnlineListing $listing = null): array
    {
        return ['variant_id' => (string) ($listing ?? $this->listing)->variants()->value('id'), 'qty' => $kg * 1000];
    }

    /** @param array<string, mixed> $over */
    private function data(int $kg = 5, array $over = []): array
    {
        return array_replace([
            'client_key' => 'cart-'.bin2hex(random_bytes(6)),
            'method' => 'delivery',
            'lines' => [$this->line($kg)],
            'buyer' => ['name' => 'করিম মিয়া', 'mobile' => '01712345678', 'district' => 'dhaka', 'upazila' => 'ধামরাই', 'address' => 'বাসা ৫, কলেজ রোড', 'note' => null],
        ], $over);
    }

    private function order(int $kg = 5, array $over = []): SellerOrder
    {
        return SellerOrders::place($this->business, $this->data($kg, $over));
    }
}
