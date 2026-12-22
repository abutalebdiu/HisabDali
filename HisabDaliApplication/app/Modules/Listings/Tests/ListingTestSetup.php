<?php

namespace App\Modules\Listings\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingPhotos;
use App\Modules\Listings\Support\Listings;
use App\Modules\Listings\Support\ListingStatus;
use App\Modules\Sellers\Tests\SellerTestSetup;
use App\Modules\Settings\ShopRules;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** A verified seller with products in stock, and short ways to a listing. Added by hand (batch 12). */
trait ListingTestSetup
{
    use SellerTestSetup;

    /** @var array{user: User, business: Business} */
    private array $owner;

    private Business $business;

    private User $admin;

    private function setUpSeller(int $reviewFirst = 0): void
    {
        $this->withoutVite();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ShopRules::fake(['review_first' => $reviewFirst]);
        $this->owner = $this->seller();
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
        $this->admin = $this->signInAdmin();
        $this->approveSeller($this->business, $this->owner['user'], $this->admin);
        $this->backAs($this->owner);
    }

    protected function tearDown(): void
    {
        ShopRules::fake(null);

        parent::tearDown();
    }

    private function unit(string $key): string
    {
        return (string) Unit::where('key', $key)->value('id');
    }

    private function category(string $key = 'other'): string
    {
        return (string) ProductCategory::query()->where('key', $key)->value('id');
    }

    private function store(): string
    {
        return (string) Stores::ensureDefault($this->business)->getKey();
    }

    private function item(string $name, array $over = [], int $kg = 100): Item
    {
        $item = new Item;
        $item->forceFill(array_replace([
            'business_id' => $this->business->id, 'item_type' => 'goods', 'name' => $name, 'category_id' => $this->category(),
            'base_unit_id' => $this->unit('kg'), 'buy_price' => 80, 'sell_price' => 110, 'track_stock' => true, 'status' => Item::ACTIVE,
        ], $over))->save();

        if ($kg > 0) {
            OpeningStock::create($this->business, [['item_id' => $item->id, 'store_id' => $this->store(), 'qty' => (string) $kg, 'unit_id' => $this->unit('kg'), 'rate' => '80']],
                now('Asia/Dhaka')->toDateString(), userId: (string) $this->owner['user']->id);
        }

        return $item;
    }

    /** The fields of the form, without the rows. */
    private function fields(array $over = []): array
    {
        return array_replace([
            'name' => 'মিনিকেট চাল', 'name_en' => 'Miniket rice', 'category_id' => $this->category(), 'stock_location_id' => $this->store(),
            'description' => 'দেশি চাল, পাথর বাছা, ভালো করে শুকানো।', 'return_rule' => 'on_delivery', 'sale_scope' => 'country',
        ], $over);
    }

    /** A listing with a photo that may go online; its product has all its stock open to online. */
    private function ready(string $name = 'মিনিকেট চাল', array $fields = [], array $row = [], ?Item $item = null): OnlineListing
    {
        $item ??= $this->item($name);
        $listing = Listings::save($this->business, null, $this->fields(['name' => $name] + $fields),
            [$row + ['item_id' => (string) $item->id, 'unit_id' => (string) $item->base_unit_id, 'mode' => 'shared']], (string) $this->owner['user']->id);
        ListingPhotos::add($this->business, $listing, [UploadedFile::fake()->image('p.jpg', 600, 400)]);

        return $listing->refresh();
    }

    private function live(string $name = 'মিনিকেট চাল', array $fields = [], array $row = [], ?Item $item = null): OnlineListing
    {
        $listing = $this->ready($name, $fields, $row, $item);
        ListingStatus::submit($this->business, $listing, (string) $this->owner['user']->id);

        return $listing->refresh();
    }

    private function asAdmin(): void
    {
        $this->actingAs($this->admin, 'admin');
        $this->freshAccess();
    }
}
