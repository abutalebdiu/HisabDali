<?php

namespace App\Modules\Storefront\Tests;

use App\Models\ProductCategory;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingPhotos;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Listings\Support\Listings;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\Sellers\Support\Sellers;
use App\Support\Site\SampleCatalog;
use App\Support\Site\ShopBag;
use App\Support\Site\ShopCatalog;
use App\Support\Site\ShopCategories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M16.01 The shop's pages with the sellers' own products: front page, categories, product, search and bag. Added by hand (batch 12). */
class ShopPagesTest extends TestCase
{
    use RefreshDatabase;
    use ShopTestSetup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openShop();
    }

    public function test_a_visitor_sees_a_sellers_product_on_every_page_of_the_shop(): void
    {
        $listing = $this->onSale('কালিজিরা চাল', fields: ['name_en' => 'Kalijira rice'], photo: true);
        $photo = ListingPhotos::url($listing, $listing->photos->first());

        $this->get(route('shop.index'))->assertOk()->assertSee(__('storefront.home.new'))->assertSee('কালিজিরা চাল')->assertSee('৳৬৮')->assertSee('রহিমের খামার')->assertSee($photo);
        $this->get(route('shop.products', ['category' => 'rice-grain']))->assertOk()->assertSee('কালিজিরা চাল');
        $this->get(route('shop.products', ['category' => 'fruits']))->assertOk()->assertDontSee('কালিজিরা চাল')->assertSee(__('storefront.none_in_category'));
        $this->get(route('shop.show', $listing->slug))->assertOk()->assertSee('কালিজিরা চাল')->assertSee('ক্ষেত থেকে সরাসরি আনা')->assertSee(route('shop.store', 'rahim-farm'));
        $this->get(route('shop.store', 'rahim-farm'))->assertOk()->assertSee('কালিজিরা চাল')->assertDontSee(__('seller_store.public.no_products'));
        $this->get(route('search', ['q' => 'কালিজিরা']))->assertOk()->assertSee(route('shop.show', $listing->slug));
        $this->withSession(['locale' => 'en'])->get(route('shop.products', ['q' => 'kalijira']))->assertOk()->assertSee('Kalijira rice')->assertSee('৳68');

        $this->get($photo)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('shop.listing_photo', [$listing->slug, '0197a3b2-0000-7000-8000-000000000000', 'small']))->assertNotFound();
    }

    public function test_it_is_gone_everywhere_when_the_seller_is_suspended(): void
    {
        $listing = $this->onSale('কালিজিরা চাল', photo: true);
        $photo = ListingPhotos::url($listing, $listing->photos->first());
        $this->withSession(['shop.cart' => [ShopBag::key($listing->slug, (string) $listing->variants->first()->id) => '2.000']])->get(route('shop.cart'))->assertSee('কালিজিরা চাল');

        Sellers::decide(SellerProfile::query()->where('business_id', $this->owner['business']->id)->firstOrFail(), 'suspend', 'অভিযোগ এসেছে', (string) $this->admin->id);
        $cart = session('shop.cart');
        $this->visitor();

        $this->get(route('shop.index'))->assertOk()->assertDontSee('কালিজিরা চাল')->assertSee(__('storefront.home.empty_title'));
        $this->get(route('shop.products'))->assertOk()->assertDontSee('কালিজিরা চাল');
        $this->get(route('shop.show', $listing->slug))->assertNotFound();
        $this->get($photo)->assertNotFound();
        // The bag takes it out and says so.
        $this->withSession(['shop.cart' => $cart])->get(route('shop.cart'))->assertDontSee('কালিজিরা চাল')->assertSessionHas('shop.cart', []);
    }

    public function test_paused_draft_and_out_of_stock_products_are_not_shown(): void
    {
        $paused = $this->onSale('বন্ধ করা চাল');
        $paused->forceFill(['status' => OnlineListing::PAUSED])->save();
        $empty = $this->onSale('ফুরানো চাল', stock: 0);
        $this->onSale('আছে চাল');

        $this->assertSame('stock', $empty->hold_reason);
        $page = $this->get(route('shop.products'))->assertOk()->assertSee('আছে চাল')->assertDontSee('বন্ধ করা চাল')->assertDontSee('ফুরানো চাল');
        $page->assertViewHas('products', fn ($p) => $p->total() === 1);
        $this->get(route('shop.show', $paused->slug))->assertNotFound();
        $this->get(route('shop.show', $empty->slug))->assertNotFound();
    }

    public function test_the_buyers_district_decides_what_is_shown(): void
    {
        $this->onSale('দেশের চাল');
        $this->onSale('ঢাকার লাউ', 'vegetables', '40');
        $far = $this->newSeller('bogura', 'করিম স্টোর', 'karim-store');
        $this->onSale('বগুড়ার আলু', 'vegetables', '30', owner: $far);
        $this->onSale('বিভাগের দই', 'snacks', '200', ['sale_scope' => 'division'], owner: $far);
        $this->onSale('দোকানে এসে নেওয়ার মাটির হাঁড়ি', 'crafts', '90', ['sale_scope' => 'pickup'], owner: $far);

        $names = fn (?string $district) => collect(ShopCatalog::search(null, null, ['reach' => $district])->items())->map(fn ($p) => $p['name']['bn'])->sort()->values()->all();
        $this->assertCount(5, $names(null));
        $this->assertEqualsCanonicalizing(['দেশের চাল', 'ঢাকার লাউ'], $names('dhaka'));
        $this->assertEqualsCanonicalizing(['দেশের চাল', 'বগুড়ার আলু', 'বিভাগের দই', 'দোকানে এসে নেওয়ার মাটির হাঁড়ি'], $names('bogura'));
        $this->assertEqualsCanonicalizing(['দেশের চাল', 'বিভাগের দই'], $names('rajshahi'));

        $this->withSession(['shop.location' => 'dhaka'])->get(route('shop.products'))->assertSee('ঢাকার লাউ')->assertDontSee('বগুড়ার আলু')->assertViewHas('hidden', 3);
        $this->withSession(['shop.location' => 'dhaka'])->get(route('shop.products', ['all' => 1]))->assertSee('বগুড়ার আলু')->assertViewHas('hidden', 3);
        $this->get(route('shop.products', ['area' => ['Bogura'], 'sort' => 'price_low', 'max' => '১০০', 'all' => 1]))->assertViewHas('products',
            fn ($p) => collect($p->items())->map(fn ($x) => $x['name']['bn'])->all() === ['বগুড়ার আলু', 'দোকানে এসে নেওয়ার মাটির হাঁড়ি']);
        $this->assertSame(2, ShopCatalog::counts()['vegetables']);
        $this->assertSame(['rice-grain', 'vegetables', 'snacks', 'crafts'], array_column(ShopCatalog::categories(), 'slug'));
    }

    public function test_sub_categories_count_under_their_parent(): void
    {
        $child = ProductCategory::create(['key' => 'aromatic_rice', 'name_bn' => 'সুগন্ধি চাল', 'name_en' => 'Aromatic rice', 'parent_id' => ProductCategory::query()->where('key', 'rice_grain')->value('id'), 'sections' => ['shop']]);
        $this->onSale('চিনিগুঁড়া চাল', 'aromatic_rice');

        $this->assertSame(1, ShopCatalog::counts()['rice-grain']);
        $this->get(route('shop.products', ['category' => 'rice-grain']))->assertSee('চিনিগুঁড়া চাল');
        $this->get(route('shop.products', ['category' => ShopCategories::slug($child)]))->assertSee('চিনিগুঁড়া চাল')->assertSee('সুগন্ধি চাল');
    }

    public function test_popular_is_what_was_sold_and_an_empty_shop_says_so(): void
    {
        $this->visitor();
        $this->get(route('shop.index'))->assertOk()->assertSee(__('storefront.home.empty_title'))->assertDontSee('মিনিকেট চাল');

        $this->onSale('নতুন চাল');
        $this->get(route('shop.index'))->assertDontSee(__('site.shop.featured'));

        $sold = $this->onSale('বেশি বিক্রির চাল');
        $sold->forceFill(['sold_count' => 12])->save();
        $this->get(route('shop.index'))->assertSee(__('site.shop.featured'))->assertViewHas('popular', fn ($p) => array_column($p, 'slug') === [$sold->slug]);

        // A district nothing reaches.
        OnlineListing::query()->withoutGlobalScope('business')->update(['sale_scope' => 'district']);
        $this->withSession(['shop.location' => 'bogura'])->get(route('shop.index'))->assertSee(__('storefront.home.far_title', ['district' => 'বগুড়া']));
    }

    public function test_samples_come_after_the_real_ones_and_only_while_they_are_on(): void
    {
        $listing = $this->onSale('কালিজিরা চাল');
        $this->get(route('shop.show', 'miniket-rice'))->assertNotFound();
        $this->get(route('shop.seller', 'rahim-traders'))->assertNotFound();
        $this->get(route('shop.products'))->assertDontSee('মিনিকেট চাল');

        config(['hisabdali.storefront.sample_products' => true]);
        $page = $this->get(route('shop.products'))->assertOk()->assertSee('মিনিকেট চাল');
        $page->assertViewHas('products', fn ($p) => $p->total() === 1 + count(SampleCatalog::products()) && $p->items()[0]['slug'] === $listing->slug);
        $this->assertSame($listing->slug, ShopCatalog::search('rice-grain', null, [], 1, 1)->items()[0]['slug']);
        $this->assertFalse(ShopCatalog::search('rice-grain', null, [], 2, 1)->items()[0]['live']);
        // The platform's own category stands for the sample's old one.
        $this->get(route('shop.products', ['category' => 'books']))->assertOk()->assertViewHas('current', 'stationery');
        $this->get(route('shop.show', 'miniket-rice'))->assertOk();

        // Not decided in .env: off in production.
        config(['hisabdali.storefront.sample_products' => null]);
        $this->app['env'] = 'production';
        $this->assertNull(ShopCatalog::find('miniket-rice'));
    }

    public function test_the_bag_prices_a_product_with_its_minimum_step_and_wholesale_price(): void
    {
        $listing = $this->onSale('কালিজিরা চাল', price: '68.50', row: ['min_order' => '5', 'order_step' => '5', 'max_order' => '60', 'tiers' => [['min_qty' => '20', 'price' => '60']]]);
        $key = ShopBag::key($listing->slug, (string) $listing->variants->first()->id);

        $this->get(route('shop.show', $listing->slug))->assertOk()->assertSee('৳৬৮.৫০')->assertSee(__('storefront.listing.wholesale'))->assertSee('২০ ');
        // The card's button takes the minimum.
        $this->post(route('shop.cart.add'), ['slug' => $listing->slug])->assertSessionHasNoErrors()->assertSessionHas('shop.cart', [$key => '5.000']);
        $this->post(route('shop.cart.update'), ['slug' => $key, 'qty' => '৭'])->assertSessionHasErrors('slug');
        $this->post(route('shop.cart.update'), ['slug' => $key, 'qty' => '100'])->assertSessionHasErrors('slug');
        $this->post(route('shop.cart.update'), ['slug' => $key, 'qty' => '-5'])->assertSessionHasErrors('qty');
        $this->get(route('shop.cart'))->assertOk()->assertSee('৳৩৪২.৫০');

        $this->post(route('shop.cart.update'), ['slug' => $key, 'qty' => '২০'])->assertSessionHasNoErrors();
        $cart = ShopBag::make(session('shop.cart'), 'dhaka');
        $this->assertSame([120000, 50, 125000, 0, 0], [$cart['subtotal_paisa'], $cart['delivery'], $cart['total_paisa'], $cart['blocked'], $cart['problems']]);
        $this->assertTrue($cart['lines'][0]['wholesale']);
        $this->assertSame(1, ShopBag::make(session('shop.cart'), 'bogura')['count']);
        $this->get(route('shop.cart'))->assertSee('৳১,২০০')->assertSee(__('storefront.bag.wholesale'));

        $this->post(route('shop.cart.update'), ['slug' => $key, 'qty' => '0'])->assertSessionHas('shop.cart', []);
    }

    public function test_more_than_there_is_and_other_districts_are_refused(): void
    {
        $listing = $this->onSale('ঢাকার লাউ', 'vegetables', '40', stock: 3);
        $key = ShopBag::key($listing->slug, (string) $listing->variants->first()->id);

        $this->post(route('shop.cart.add'), ['slug' => $listing->slug, 'qty' => '4'])->assertSessionHasErrors('slug');
        $this->withSession(['shop.location' => 'bogura'])->post(route('shop.cart.add'), ['slug' => $listing->slug])->assertSessionHasErrors('slug')->assertSessionMissing('shop.cart');
        $this->withSession(['shop.location' => 'dhaka'])->post(route('shop.cart.add'), ['slug' => $listing->slug, 'qty' => '3'])->assertSessionHasNoErrors();
        // One more on top of the three in the bag.
        $this->post(route('shop.cart.add'), ['slug' => $listing->slug])->assertSessionHasErrors('slug');

        // A line that no longer fits is marked and left out of the money.
        $cart = ShopBag::make([$key => '9.000'], 'dhaka');
        $this->assertSame([1, 0, 0], [$cart['problems'], $cart['subtotal_paisa'], $cart['delivery']]);
        $this->withSession(['shop.cart' => [$key => '9.000'], 'shop.location' => 'dhaka'])->get(route('shop.cart'))->assertOk()->assertSee(__('storefront.bag.problems', ['count' => '১']));
    }

    public function test_a_sellers_product_is_never_ordered_without_the_seller(): void
    {
        $listing = $this->onSale('কালিজিরা চাল');
        $this->post(route('shop.cart.add'), ['slug' => $listing->slug, 'buy' => 1])->assertRedirect(route('shop.checkout'));

        $this->withSession(['shop.location' => 'dhaka'])->get(route('shop.checkout'))->assertRedirect(route('shop.cart'))->assertSessionHasErrors('slug');
        $this->post(route('shop.checkout.store'), ['name' => 'আবু তালেব', 'mobile' => '01712345678', 'district' => 'dhaka', 'thana' => 'সাভার', 'address' => 'বাড়ি ১২', 'payment' => 'cod'])
            ->assertRedirect(route('shop.cart'))->assertSessionMissing('shop.last_order');
        $this->get(route('shop.cart'))->assertSee(__('storefront.bag.ask_seller'))->assertSee(route('shop.store', 'rahim-farm'));
    }

    public function test_a_product_in_several_sizes_must_be_chosen(): void
    {
        $this->backAs($this->owner);
        $small = $this->item('চাল ৫ কেজির বস্তা', 'rice_grain', 50, '350');
        $big = $this->item('চাল ২৫ কেজির বস্তা', 'rice_grain', 0, '1600');
        $business = $this->owner['business'];
        $rows = collect([$small, $big])->map(fn ($i, $n) => ['item_id' => (string) $i->id, 'unit_id' => $this->unit(), 'label' => $n ? '২৫ কেজি' : '৫ কেজি', 'mode' => 'shared', 'safety' => '0'])->all();
        [$listing] = Listings::draftFor($business, $small, (string) $this->owner['user']->id);
        $listing = $this->live(Listings::save($business, $listing, ['name' => 'বস্তার চাল', 'sale_scope' => 'country'], $rows, (string) $this->owner['user']->id));
        [$five, $twentyFive] = $listing->variants->all();

        $this->get(route('shop.products'))->assertSee(__('storefront.choose_row'))->assertSee(__('storefront.from', ['price' => '৳৩৫০']));
        $this->get(route('shop.show', $listing->slug))->assertOk()->assertSee('৫ কেজি')->assertSee('২৫ কেজি')->assertSee(__('storefront.bag.stock_out'));
        $this->post(route('shop.cart.add'), ['slug' => $listing->slug])->assertRedirect(route('shop.show', $listing->slug))->assertSessionHasErrors('slug');
        $this->post(route('shop.cart.add'), ['slug' => $listing->slug, 'variant' => (string) $twentyFive->id])->assertSessionHasErrors('slug');
        $this->post(route('shop.cart.add'), ['slug' => $listing->slug, 'variant' => (string) $five->id, 'qty' => '২'])->assertSessionHasNoErrors();
        $this->get(route('shop.cart'))->assertSee('৫ কেজি')->assertSee('৳৭০০');
    }

    public function test_saved_products_and_their_removal_after_they_are_gone(): void
    {
        $listing = $this->onSale('কালিজিরা চাল');
        $this->post(route('shop.wishlist.toggle'), ['slug' => $listing->slug])->assertSessionHas('shop.wishlist', [$listing->slug]);
        $this->get(route('shop.wishlist'))->assertSee('কালিজিরা চাল');

        $listing->forceFill(['status' => OnlineListing::PAUSED])->save();
        $this->get(route('shop.wishlist'))->assertOk()->assertDontSee('কালিজিরা চাল');
        $this->post(route('shop.wishlist.toggle'), ['slug' => $listing->slug])->assertSessionHas('shop.wishlist', []);
        $this->post(route('shop.wishlist.toggle'), ['slug' => $listing->slug])->assertNotFound();
        $this->assertGreaterThanOrEqual(0, ListingRefresh::run());
    }
}
