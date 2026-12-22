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
use App\Modules\Listings\Models\OnlineListingPhoto;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Support\Listings;
use App\Modules\OnlineStock\Support\OnlineMath;
use App\Modules\OnlineStock\Support\OnlineStock;
use App\Modules\Sellers\Tests\SellerTestSetup;
use App\Modules\Settings\ShopRules;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Support\Access\Access;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/** M15.10 many online products at once: drafts, on and off, prices and quantities. Added by hand (batch 12). */
class ListingBulkTest extends TestCase
{
    use RefreshDatabase;
    use SellerTestSetup;

    /** @var array{user: User, business: Business} */
    private array $owner;

    private Business $business;

    private StockLocation $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ShopRules::fake(['review_first' => 0]);
        $this->owner = $this->seller();
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
        $this->store = Stores::ensureDefault($this->business);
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

    private function item(string $name, array $over = [], int $kg = 100): Item
    {
        $item = new Item;
        $item->forceFill(array_replace([
            'business_id' => $this->business->id, 'item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'),
            'base_unit_id' => $this->kg(), 'buy_price' => 80, 'sell_price' => 110, 'track_stock' => true, 'status' => Item::ACTIVE,
        ], $over))->save();

        if ($kg > 0) {
            OpeningStock::create($this->business, [['item_id' => $item->id, 'store_id' => $this->store->id, 'qty' => (string) $kg, 'unit_id' => $this->kg(), 'rate' => '80']],
                now('Asia/Dhaka')->toDateString(), userId: (string) $this->owner['user']->id);
        }

        return $item;
    }

    private function draft(Item $item, bool $ready = false): OnlineListing
    {
        [$listing] = Listings::draftFor($this->business, $item, (string) $this->owner['user']->id);

        if ($ready) {
            $listing->forceFill(['description' => 'দেশি পণ্য, পাথর বাছা, ভালো করে শুকানো।'])->save();
            $photo = new OnlineListingPhoto;
            $photo->forceFill(['business_id' => $this->business->id, 'online_listing_id' => $listing->id] + $this->photoRow())->save();
        }

        return $listing->refresh();
    }

    private function photoRow(): array
    {
        return ['path' => 'x/1.jpg', 'thumb_path' => 'x/1t.jpg', 'sort' => 1];
    }

    private function row(OnlineListing $listing): OnlineListingVariant
    {
        return OnlineListingVariant::query()->where('online_listing_id', $listing->id)->sole();
    }

    private function given(Item $item): array
    {
        $n = OnlineStock::of($this->business, (string) $item->id, (string) $this->store->id);

        return [$n['mode'], intdiv($n['given'], 1000), intdiv($n['safety'], 1000)];
    }

    public function test_the_page_lists_only_products_that_are_not_online_yet(): void
    {
        $this->item('মসুর ডাল');
        $this->item('হালচাষ', ['item_type' => 'service', 'track_stock' => false], 0);
        $this->draft($this->item('ছোলা বুট'));

        $this->get(route('panel.online_listings.bulk'))->assertOk()->assertSee('মসুর ডাল')->assertDontSee('ছোলা বুট')->assertDontSee('হালচাষ');
        $this->get(route('panel.online_listings.bulk', ['q' => 'নেই এমন']))->assertOk()->assertDontSee('মসুর ডাল');
    }

    public function test_many_products_become_drafts_and_the_line_says_how_many(): void
    {
        $a = $this->item('মসুর ডাল');
        $b = $this->item('ছোলা বুট', [], 0);
        $there = $this->item('মুগ ডাল');
        $this->draft($there);
        $service = $this->item('হালচাষ', ['item_type' => 'service', 'track_stock' => false], 0);

        $this->post(route('panel.online_listings.bulk_store'), ['items' => [$a->id, $b->id, $there->id, $service->id]])
            ->assertRedirect(route('panel.online_listings.bulk'))->assertSessionHas('success')->assertSessionHas('listing_bulk');

        $this->assertSame(3, OnlineListing::query()->count());
        $this->assertStringContainsString('২টি খসড়া', session('success'));
        $this->assertSame('হালচাষ', session('listing_bulk.refused.0.name'));

        $this->post(route('panel.online_listings.bulk_store'), [])->assertSessionHasErrors('items');
        config(['hisabdali.listings.bulk_max' => 1]);
        $this->post(route('panel.online_listings.bulk_store'), ['items' => [$a->id, $b->id]])->assertSessionHasErrors('items');
    }

    public function test_on_and_off_together_and_one_refusal_stops_nobody(): void
    {
        $this->approveSeller($this->business, $this->owner['user'], $this->signInAdmin());
        $this->backAs($this->owner);
        $ready = $this->draft($this->item('মসুর ডাল'), ready: true);
        $bare = $this->draft($this->item('ছোলা বুট'));

        $this->from(route('panel.online_listings.index'))->post(route('panel.online_listings.bulk_state'), ['action' => 'live', 'ids' => [$bare->id, $ready->id]])
            ->assertRedirect(route('panel.online_listings.index'))->assertSessionHas('success');

        $this->assertSame(OnlineListing::LIVE, $ready->refresh()->status);
        $this->assertSame(OnlineListing::DRAFT, $bare->refresh()->status);
        $this->assertSame('ছোলা বুট', session('listing_bulk.refused.0.name'));

        $this->post(route('panel.online_listings.bulk_state'), ['action' => 'pause', 'ids' => [$bare->id, $ready->id]])->assertSessionHas('success');
        $this->assertSame(OnlineListing::PAUSED, $ready->refresh()->status);
        $this->assertStringContainsString('১টি বন্ধ', session('success'));
        $this->assertStringContainsString('১টি আগে থেকেই', session('success'));
    }

    public function test_the_first_ones_of_a_new_seller_go_to_review(): void
    {
        ShopRules::fake(['review_first' => 5]);
        $this->approveSeller($this->business, $this->owner['user'], $this->signInAdmin());
        $this->backAs($this->owner);
        $listing = $this->draft($this->item('মসুর ডাল'), ready: true);

        $this->post(route('panel.online_listings.bulk_state'), ['action' => 'live', 'ids' => [$listing->id]])->assertSessionHas('success');
        $this->assertSame(OnlineListing::IN_REVIEW, $listing->refresh()->status);
        $this->assertStringContainsString('যাচাইয়ে', session('success'));
    }

    public function test_the_toolbar_has_the_form_the_list_ties_its_boxes_to(): void
    {
        $html = view('listings::bulk._toolbar', ['errors' => new ViewErrorBag])->render().view('listings::bulk._links')->render();

        $this->assertStringContainsString('id="bulk-form"', $html);
        $this->assertStringContainsString(route('panel.online_listings.bulk_state'), $html);
        $this->assertStringContainsString(route('panel.online_listings.prices'), $html);
        $this->assertStringContainsString('kind=listings', $html);
    }

    public function test_prices_and_quantities_of_many_with_bangla_digits(): void
    {
        $lentil = $this->item('মসুর ডাল');
        $gram = $this->item('ছোলা বুট');
        $a = $this->row($this->draft($lentil));
        $b = $this->row($this->draft($gram));

        // The product's own price stands in the empty box.
        $this->get(route('panel.online_listings.prices'))->assertOk()->assertSee('মসুর ডাল')->assertSee('placeholder="১১০.০০"', false);
        $this->get(route('panel.online_listings.prices', ['status' => 'live']))->assertOk()->assertDontSee('মসুর ডাল');

        $this->put(route('panel.online_listings.prices_update'), ['rows' => [
            $a->id => ['price' => '১,২০০.৫০', 'was_price' => '', 'mode' => 'fixed', 'online_qty' => '৪০', 'safety' => '', 'was_mode' => 'off', 'was_qty' => '', 'was_safety' => ''],
            $b->id => ['price' => '', 'was_price' => '', 'mode' => 'shared', 'online_qty' => '', 'safety' => '5', 'was_mode' => 'off', 'was_qty' => '', 'was_safety' => ''],
        ]])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame(120050, $a->refresh()->price_paisa);
        $this->assertNull($b->refresh()->price_paisa);
        $this->assertSame([OnlineMath::FIXED, 40, 0], $this->given($lentil));
        $this->assertSame([OnlineMath::SHARED, 0, 5], $this->given($gram));

        // Empty again: back to the product's own price, the quantity not touched.
        $this->put(route('panel.online_listings.prices_update'), ['rows' => [
            $a->id => ['price' => '', 'was_price' => '1200.50', 'mode' => 'fixed', 'online_qty' => '৪০', 'was_mode' => 'fixed', 'was_qty' => '40'],
        ]])->assertSessionHasNoErrors();
        $this->assertNull($a->refresh()->price_paisa);
        $this->assertSame(11000, $a->price_now_paisa);
        $this->assertSame([OnlineMath::FIXED, 40, 0], $this->given($lentil));
    }

    public function test_one_wrong_row_saves_nothing_and_the_error_is_at_its_row(): void
    {
        $lentil = $this->item('মসুর ডাল');
        $a = $this->row($this->draft($lentil));
        $b = $this->row($this->draft($this->item('ছোলা বুট')));

        // More than there is.
        $this->put(route('panel.online_listings.prices_update'), ['rows' => [
            $a->id => ['price' => '150', 'was_price' => ''],
            $b->id => ['price' => '', 'was_price' => '', 'mode' => 'fixed', 'online_qty' => '101', 'was_mode' => 'off'],
        ]])->assertSessionHasErrors('rows.'.$b->id.'.online_qty');
        $this->assertNull($a->refresh()->price_paisa);

        // A price that is no number, and a set quantity with no figure.
        $this->put(route('panel.online_listings.prices_update'), ['rows' => [$a->id => ['price' => '১২a', 'was_price' => '']]])->assertSessionHasErrors('rows.'.$a->id.'.price');
        $this->put(route('panel.online_listings.prices_update'), ['rows' => [$a->id => ['price' => '', 'mode' => 'fixed', 'online_qty' => '', 'was_mode' => 'off']]])
            ->assertSessionHasErrors('rows.'.$a->id.'.online_qty');
        $this->assertSame([OnlineMath::OFF, 0, 0], $this->given($lentil));
    }

    public function test_a_product_sold_in_two_units_changes_its_quantity_in_one_row_only(): void
    {
        $item = $this->item('মসুর ডাল');
        $listing = $this->draft($item);
        $mon = (string) Unit::where('key', 'maund')->value('id');
        $line = fn (string $unit) => ['item_id' => (string) $item->id, 'unit_id' => $unit];
        Listings::save($this->business, $listing, [], [$line($this->kg()), $line($mon)], (string) $this->owner['user']->id);
        [$a, $b] = OnlineListingVariant::query()->where('online_listing_id', $listing->id)->orderBy('sort')->get()->all();
        $give = fn (string $qty) => ['price' => '', 'mode' => 'fixed', 'online_qty' => $qty, 'was_mode' => 'off'];

        $this->put(route('panel.online_listings.prices_update'), ['rows' => [$a->id => $give('40'), $b->id => $give('1')]])
            ->assertSessionHasErrors('rows.'.max((string) $a->id, (string) $b->id).'.online_qty');
        $this->assertSame(OnlineMath::OFF, $this->given($item)[0]);

        $this->put(route('panel.online_listings.prices_update'), ['rows' => [$b->id => $give('1')]])->assertSessionHasNoErrors();
        $this->assertSame(OnlineMath::FIXED, $this->given($item)[0]);
        $this->assertGreaterThan(30, $this->given($item)[1]);
        $this->get(route('panel.online_listings.prices'))->assertOk();
    }

    public function test_a_row_of_another_business_and_staff_without_the_right_are_refused(): void
    {
        $lentil = $this->item('মসুর ডাল');
        $a = $this->row($this->draft($lentil));

        $other = $this->seller();
        $this->put(route('panel.online_listings.prices_update'), ['rows' => [$a->id => ['price' => '1', 'was_price' => '']]])->assertSessionHasErrors();
        $this->post(route('panel.online_listings.bulk_state'), ['action' => 'pause', 'ids' => [$a->online_listing_id]])->assertSessionHas('error');
        $this->assertNull(OnlineListingVariant::withoutGlobalScope('business')->findOrFail($a->id)->price_paisa);
        $this->assertNotSame($other['business']->id, $this->business->id);

        $this->signInStaff($this->business, 'viewer');

        foreach (['bulk', 'prices'] as $page) {
            $this->get(route('panel.online_listings.'.$page))->assertForbidden();
        }

        $this->post(route('panel.online_listings.bulk_state'), ['action' => 'pause', 'ids' => [$a->online_listing_id]])->assertForbidden();
        $this->assertFalse(Access::allows('commerce.seller.listing.update'));
    }
}
