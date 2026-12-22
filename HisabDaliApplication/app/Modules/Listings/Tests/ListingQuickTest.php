<?php

namespace App\Modules\Listings\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Support\Listings;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sellers\Tests\SellerTestSetup;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M15.09 "অনলাইনে দিন" on the product list and the product page. Added by hand (batch 12). */
class ListingQuickTest extends TestCase
{
    use RefreshDatabase;
    use SellerTestSetup;

    private Business $business;

    private string $ownerId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $owner = $this->seller();
        $this->business = $owner['business'];
        $this->ownerId = (string) $owner['user']->id;
        BusinessBooks::setUp($this->business);
    }

    private function item(string $name, array $over = [], ?Business $business = null): Item
    {
        $item = new Item;
        $item->forceFill(array_replace([
            'business_id' => ($business ?? $this->business)->id, 'item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'),
            'base_unit_id' => Unit::where('key', 'kg')->value('id'), 'buy_price' => 80, 'sell_price' => 110, 'track_stock' => true, 'status' => Item::ACTIVE,
        ], $over))->save();

        return $item;
    }

    public function test_one_press_makes_a_draft_and_opens_it(): void
    {
        $item = $this->item('মসুর ডাল');

        $response = $this->post(route('panel.online_listings.quick'), ['item_id' => $item->id])->assertSessionHas('success');

        $variant = OnlineListingVariant::query()->where('item_id', $item->id)->with('listing')->sole();
        $response->assertRedirect(route('panel.online_listings.edit', $variant->listing));
        $this->assertSame('মসুর ডাল', $variant->listing->name);
        $this->assertSame(OnlineListing::DRAFT, $variant->listing->status);
        // The message says what is missing: no photo, no description yet.
        $this->assertStringContainsString(__('online_listings.missing.description'), session('success'));

        // A second press opens the same one.
        $this->post(route('panel.online_listings.quick'), ['item_id' => $item->id])->assertRedirect(route('panel.online_listings.edit', $variant->listing));
        $this->assertSame(1, OnlineListing::query()->count());
    }

    public function test_a_service_and_a_product_of_another_business_are_refused(): void
    {
        $service = $this->item('হালচাষ', ['item_type' => 'service', 'track_stock' => false]);
        $this->from(route('panel.items.index'))->post(route('panel.online_listings.quick'), ['item_id' => $service->id])
            ->assertRedirect(route('panel.items.index'))->assertSessionHas('error');

        $mine = $this->business;
        $other = $this->signInOwner('retail')['business'];
        $theirs = $this->item('অন্যের পণ্য', [], $other);
        $this->backAs(['user' => $mine->owner, 'business' => $mine]);
        $this->post(route('panel.online_listings.quick'), ['item_id' => $theirs->id])->assertNotFound();
        $this->assertSame(0, OnlineListing::query()->withoutGlobalScope('business')->count());
    }

    public function test_the_product_pages_show_the_button_or_the_state(): void
    {
        $new = $this->item('নতুন পণ্য');
        $online = $this->item('অনলাইনের পণ্য এক');
        $this->item('হালচাষ', ['item_type' => 'service', 'track_stock' => false]);
        [$listing] = Listings::draftFor($this->business, $online, $this->ownerId);

        $page = $this->get(route('panel.items.index'))->assertOk();
        $html = $page->getContent();
        // One button: not for the service, not for the one that is online already.
        $this->assertSame(1, substr_count($html, route('panel.online_listings.quick')));
        $this->assertStringContainsString('name="item_id" value="'.$new->id.'"', $html);
        $this->assertStringContainsString(route('panel.online_listings.show', $listing), $html);
        // The button is never inside a link.
        $this->assertDoesNotMatchRegularExpression('#<a\b(?:(?!</a>).)*<form#s', $html);

        $this->get(route('panel.items.show', $new))->assertOk()->assertSee(route('panel.online_listings.quick'));
        $this->get(route('panel.items.show', $online))->assertOk()->assertDontSee(route('panel.online_listings.quick'))
            ->assertSee(route('panel.online_listings.show', $listing));
    }

    public function test_the_list_asks_once_for_all_products(): void
    {
        foreach (range(1, 6) as $i) {
            Listings::draftFor($this->business, $this->item('পণ্য '.$i), $this->ownerId);
        }

        DB::enableQueryLog();
        $this->get(route('panel.items.index'))->assertOk();
        $asked = array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'online_listing_variants'));
        DB::disableQueryLog();

        $this->assertCount(1, $asked);
    }

    public function test_without_the_module_or_the_right_there_is_no_button(): void
    {
        $item = $this->item('মসুর ডাল');
        BusinessModule::updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M15'], ['enabled' => false]);
        ModuleSwitch::flush();

        $this->get(route('panel.items.index'))->assertOk()->assertDontSee(route('panel.online_listings.quick'));
        // A module that is off sends the person away; nothing is made.
        $this->post(route('panel.online_listings.quick'), ['item_id' => $item->id])->assertRedirect();
        $this->assertSame(0, OnlineListing::query()->count());

        BusinessModule::updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M15'], ['enabled' => true]);
        ModuleSwitch::flush();
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.items.index'))->assertOk()->assertDontSee(route('panel.online_listings.quick'));
        $this->post(route('panel.online_listings.quick'), ['item_id' => $item->id])->assertForbidden();
        $this->assertSame(0, OnlineListing::query()->count());
    }
}
