<?php

namespace App\Modules\Storefront\Tests;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Lots\Models\Lot;
use App\Modules\Settings\ShopRules;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\Storefront\Support\ProductFacts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M16.03 Harvest day, last day, stock and the ways to get a seller's product. Added by hand (batch 13). */
class ProductPageTest extends TestCase
{
    use RefreshDatabase;
    use ShopTestSetup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openShop();
        ShopRules::fake(['free_enabled' => false, 'upazila_enabled' => false, 'basis' => 'order', 'charges' => ['district' => 50, 'division' => 100, 'country' => 150]]);
    }

    protected function tearDown(): void
    {
        ShopRules::fake(null);

        parent::tearDown();
    }

    private function day(int $offset): string
    {
        return now('Asia/Dhaka')->addDays($offset)->toDateString();
    }

    /** A product whose goods are kept in lots. */
    private function lotListing(bool $expiry = true): OnlineListing
    {
        $listing = $this->onSale('মিনিকেট ধান', stock: 0);
        $listing->variants->first()->item->forceFill(['track_lots' => true, 'track_expiry' => $expiry])->save();

        return $listing;
    }

    /** @param  array<string, mixed>  $lot */
    private function lot(OnlineListing $listing, int $kg, int $day, array $lot, string $type = 'harvest_in'): Lot
    {
        $business = Business::query()->findOrFail($listing->business_id);
        $item = Item::query()->withoutGlobalScope('business')->findOrFail($listing->variants->first()->item_id);
        $this->backAs($this->owner);
        $rows = StockService::move($business, [[
            'item' => $item, 'store' => Stores::ensureDefault($business), 'type' => $type, 'qty_base' => $kg * 1000, 'total_paisa' => $kg * 1000, 'new_lot' => $lot,
        ]], ['type' => 'test', 'id' => (string) Str::uuid()], $this->day($day), userId: (string) $business->owner_id);
        ListingRefresh::listing($business, $listing->refresh());
        $this->visitor();

        return Lot::query()->withoutGlobalScope('business')->findOrFail($rows[0]->lot_id);
    }

    private function facts(OnlineListing $listing): array
    {
        return ProductFacts::of(OnlineListing::query()->withoutGlobalScope('business')->findOrFail($listing->id))[(string) $listing->variants->first()->id];
    }

    public function test_the_texts_say_the_charges_and_the_return_days_the_admin_set(): void
    {
        $listing = $this->onSale('মসুর ডাল');
        ShopRules::fake(['wrong_days' => 9, 'charges' => ['district' => 65, 'division' => 115, 'country' => 165]]);

        $this->get(route('shop.index'))->assertOk()->assertSee('নিজ জেলায় ৳৬৫, নিজ বিভাগে ৳১১৫, সারা দেশে ৳১৬৫')->assertSee('৯ দিনের মধ্যে ফেরত')->assertSee(__('site.shop.pay.door'))->assertDontSee(':days')->assertDontSee('bKash');
        $this->get(route('shop.show', $listing->slug))->assertOk()->assertSee('৯ দিনের মধ্যে ফেরত');

        // No days: nothing is said about sending wrong goods back.
        ShopRules::fake(['wrong_days' => 0]);
        $this->get(route('shop.index'))->assertOk()->assertDontSee('দিনের মধ্যে ফেরত');
        $this->get(route('shop.show', $listing->slug))->assertOk()->assertDontSee('দিনের মধ্যে ফেরত চাইতে');
    }

    public function test_a_sample_is_marked_and_never_called_checked(): void
    {
        $this->onSale('মসুর ডাল');
        $this->get(route('shop.products'))->assertOk()->assertDontSee(__('ads_public.sample'));

        config(['hisabdali.storefront.sample_products' => true]);
        $this->get(route('shop.products'))->assertOk()->assertSee(__('ads_public.sample'));
        foreach ([route('shop.show', 'miniket-rice'), route('shop.show', 'pickup-1-ton'), route('shop.seller', 'rahim-traders')] as $url) {
            $this->get($url)->assertOk()->assertSee(__('site.shop.sample_page'))->assertDontSee('✓ '.__('site.shop.verified'));
        }
    }

    public function test_the_days_are_of_the_lot_that_is_sold_first(): void
    {
        $listing = $this->lotListing();
        $this->lot($listing, 40, -20, ['source_type' => 'harvest', 'expires_on' => $this->day(-1)]);
        $first = $this->lot($listing, 40, -9, ['source_type' => 'harvest', 'expires_on' => $this->day(30)]);
        $this->lot($listing, 40, -2, ['source_type' => 'harvest', 'expires_on' => $this->day(90)]);
        $show = fn (int $offset) => strtr(now('Asia/Dhaka')->addDays($offset)->format('d-m-Y'), array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));

        $lines = [__('storefront.facts.harvested', ['date' => $show(-9), 'days' => '৯']), __('storefront.facts.expires', ['date' => $show(30)])];
        $this->assertSame($lines, $this->facts($listing)['lines']);
        $page = $this->get(route('shop.show', $listing->slug))->assertOk()->assertSee($lines[0])->assertSee($lines[1]);
        $page->assertDontSee($show(-1))->assertDontSee($show(90))->assertDontSee($first->lot_no);
    }

    public function test_nothing_is_said_about_days_that_are_not_known(): void
    {
        // Bought goods have no harvest day; one without a last day says nothing at all.
        $listing = $this->lotListing(expiry: false);
        $this->lot($listing, 30, -5, [], 'purchase_in');
        $this->assertSame([], $this->facts($listing)['lines']);

        // Only an expired lot is left.
        $old = $this->lotListing();
        $this->lot($old, 30, -50, ['source_type' => 'harvest', 'expires_on' => $this->day(-3)]);
        $this->assertSame([], $this->facts($old)['lines']);

        // Goods without lots.
        $plain = $this->onSale('কালিজিরা চাল');
        $this->assertSame(['lines' => [], 'left' => null], $this->facts($plain));
        $this->get(route('shop.show', $plain->slug))->assertOk()->assertSee(__('site.shop.in_stock'));
    }

    public function test_few_left_is_said_but_never_the_whole_stock(): void
    {
        $listing = $this->onSale('শেষের চাল', stock: 5, row: ['max_order' => '2']);
        $this->assertSame('৫ কেজি', $this->facts($listing)['left']);
        $this->get(route('shop.show', $listing->slug))->assertSee(__('storefront.facts.left', ['qty' => '৫ কেজি']));

        $much = $this->onSale('অনেক চাল', stock: 777);
        $this->assertNull($this->facts($much)['left']);
        $this->get(route('shop.show', $much->slug))->assertSee(__('site.shop.in_stock'))->assertDontSee('৭৭৭');

        config(['hisabdali.storefront.few_left' => 0]);
        $this->assertNull($this->facts($listing)['left']);
    }

    public function test_the_page_shows_the_sellers_own_charge_and_pickup(): void
    {
        $listing = $this->onSale('কালিজিরা চাল', price: '100');
        $this->deliveryRules(['charge_district' => 30, 'free_from' => 500, 'ready_hours' => 48, 'pickup_place' => 'কলেজ রোডের মোড়', 'pickup_days' => ['sat', 'sun'], 'pickup_opens' => '10:00', 'pickup_closes' => '18:00', 'pickup_note' => 'আগে ফোন দেবেন']);
        $url = route('shop.show', $listing->slug);

        $this->get($url)->assertOk()->assertSee(__('site.shop.pick_for_charge'));
        $this->withSession(['shop.location' => 'dhaka'])->get($url)->assertSee(__('storefront.ways.send_to', ['place' => 'ঢাকা']))->assertSee('৳৩০')->assertDontSee('৳৫০<', false)
            ->assertSee(__('storefront.ways.free_from', ['amount' => '৳৫০০']))->assertSee(__('storefront.ways.ready_days', ['count' => '২']))
            ->assertSee('কলেজ রোডের মোড়')->assertSee('শনিবার, রবিবার')->assertSee('১০:০০ – ১৮:০০')->assertSee('আগে ফোন দেবেন');
        $this->withSession(['shop.location' => 'bogura'])->get($url)->assertSee('৳১৫০');

        $this->deliveryRules(['pickup' => false, 'not_served' => ['bogura'], 'pickup_place' => 'কলেজ রোডের মোড়']);
        $this->withSession(['shop.location' => 'dhaka'])->get($url)->assertDontSee(__('storefront.ways.pickup'))->assertDontSee('কলেজ রোডের মোড়');
        $this->withSession(['shop.location' => 'bogura'])->get($url)->assertSee(__('storefront.area.not_reaching'))->assertSee(__('seller_order.no_delivery.not_served'))->assertDontSee(__('storefront.ways.title'));
    }

    public function test_a_shop_only_product_says_where_to_collect_it(): void
    {
        $listing = $this->onSale('মাটির হাঁড়ি', 'crafts', '90', ['sale_scope' => 'pickup']);
        $this->deliveryRules(['pickup' => true, 'pickup_place' => 'কুমারপাড়া']);

        $this->withSession(['shop.location' => 'dhaka'])->get(route('shop.show', $listing->slug))->assertSee(__('storefront.ways.not_sent'))->assertSee('কুমারপাড়া')->assertSee(__('site.shop.add_to_cart'));
        $this->withSession(['shop.location' => 'bogura'])->get(route('shop.show', $listing->slug))->assertSee(__('storefront.area.not_reaching'))->assertDontSee('কুমারপাড়া');
    }
}
