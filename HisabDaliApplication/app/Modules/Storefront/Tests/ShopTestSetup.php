<?php

namespace App\Modules\Storefront\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingPhotos;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Listings\Support\Listings;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\SellerOrders\Support\DeliveryRules;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\Sellers\Tests\SellerTestSetup;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\Storefront\Support\ShopSellers;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/** A verified seller with a store page and products on sale, looked at by a visitor who is not signed in. Added by hand (batch 12, 13). */
trait ShopTestSetup
{
    use SellerTestSetup;

    /** @var array{user: User, business: Business} */
    private array $owner;

    private User $admin;

    private function openShop(string $district = 'dhaka'): void
    {
        $this->withoutVite();
        Storage::fake('local');
        config(['hisabdali.storefront.sample_products' => false]);
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $this->owner = $this->newSeller($district, 'রহিমের খামার', 'rahim-farm');
    }

    /** @return array{user: User, business: Business} a verified seller whose page is public */
    private function newSeller(string $district, string $name, string $slug): array
    {
        $owner = $this->seller();
        $business = $owner['business'];
        BusinessBooks::setUp($business);
        $this->admin = $this->signInAdmin();
        $this->approveSeller($business, $owner['user'], $this->admin);
        $this->backAs($owner);
        SellerStores::save($business, ['is_published' => true, 'name' => $name, 'slug' => $slug, 'district' => $district, 'upazila' => null, 'show_phone' => false, 'has_pickup' => true], [], []);

        return $owner;
    }

    private function unit(string $key = 'kg'): string
    {
        return (string) Unit::where('key', $key)->value('id');
    }

    private function item(string $name, string $category, int $stock, string $price, ?Business $business = null): Item
    {
        $business ??= $this->owner['business'];
        $item = new Item;
        $item->forceFill([
            'business_id' => $business->id, 'item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->where('key', $category)->value('id'),
            'base_unit_id' => $this->unit(), 'buy_price' => 10, 'sell_price' => $price, 'track_stock' => true, 'status' => Item::ACTIVE,
        ])->save();

        if ($stock > 0) {
            OpeningStock::create($business, [['item_id' => $item->id, 'store_id' => Stores::ensureDefault($business)->id, 'qty' => (string) $stock, 'unit_id' => $this->unit(), 'rate' => '10']],
                now('Asia/Dhaka')->toDateString(), userId: (string) $business->owner_id);
        }

        return $item;
    }

    /**
     * A product on sale: 100 kg in stock, all of it online unless a row says
     * otherwise.
     *
     * @param  array<string, mixed>  $fields  of the listing
     * @param  array<string, mixed>  $row  of its one row
     */
    private function onSale(string $name, string $category = 'rice_grain', string $price = '68', array $fields = [], array $row = [], int $stock = 100, bool $photo = false, ?array $owner = null): OnlineListing
    {
        $owner ??= $this->owner;
        $this->backAs($owner);
        $item = $this->item($name, $category, $stock, $price, $owner['business']);
        $listing = Listings::save($owner['business'], null, $fields + [
            'name' => $name, 'category_id' => (string) $item->category_id, 'stock_location_id' => (string) Stores::ensureDefault($owner['business'])->id,
            'description' => 'ক্ষেত থেকে সরাসরি আনা', 'sale_scope' => $category === 'vegetables' ? 'district' : 'country',
        ], [$row + ['item_id' => (string) $item->id, 'unit_id' => $this->unit(), 'mode' => 'shared', 'safety' => '0']], (string) $owner['user']->id);

        if ($photo) {
            ListingPhotos::add($owner['business'], $listing, [UploadedFile::fake()->image('p.jpg', 1500, 900)]);
        }

        return $this->live($listing);
    }

    /** Put it on sale without the admin's look (that is Listings' own test), then come back as a visitor. */
    private function live(OnlineListing $listing): OnlineListing
    {
        $listing->forceFill(['status' => OnlineListing::LIVE, 'first_live_at' => now(), 'live_at' => now()])->save();
        ListingRefresh::listing(Business::query()->findOrFail($listing->business_id), $listing);
        $this->visitor();

        return $listing->refresh();
    }

    /** The seller's delivery page (M15.06); what is not given has the usual value. @param array<string, mixed> $rules */
    private function deliveryRules(array $rules, ?array $owner = null): void
    {
        $owner ??= $this->owner;
        DeliveryRules::save($owner['business'], $rules + ['sends' => true, 'widest_scope' => 'country', 'not_served' => [], 'ready_hours' => 24, 'pickup' => true], (string) $owner['user']->id);
    }

    /** Nobody is signed in and no business is open, as for a buyer. */
    private function visitor(): void
    {
        $this->app['auth']->guard('web')->logout();
        $this->app['auth']->guard('admin')->logout();
        $this->flushSession();
        CurrentBusiness::clear();
        Access::flush();
        PublicListings::forget();
        ShopSellers::forget();
        Cache::flush();
    }
}
