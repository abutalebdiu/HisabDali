<?php

namespace App\Modules\Storefront\Tests;

use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\Sellers\Models\SellerStore;
use App\Support\Site\ShopCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M16.02 Search words, the filters of the list and "nearest first". Added by hand (batch 13). */
class ShopSearchTest extends TestCase
{
    use RefreshDatabase;
    use ShopTestSetup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openShop();
    }

    /** @return list<string> names found, in order */
    private function found(array $query, string $route = 'shop.products', string $as = 'products'): array
    {
        $data = $this->get(route($route, $query))->assertOk()->viewData($as);

        return collect($route === 'search' ? $data['shop']->items() : $data->items())->map(fn ($p) => $p['name']['bn'])->all();
    }

    public function test_words_are_found_in_any_order_in_names_category_and_seller(): void
    {
        $this->onSale('কালিজিরা চাল ২৫ কেজির বস্তা', fields: ['name_en' => 'Kalijira rice sack']);
        $this->onSale('দেশি পেঁয়াজ', 'vegetables', '80', ['name_en' => 'Local onion']);
        $far = $this->newSeller('bogura', 'করিম স্টোর', 'karim-store');
        $this->onSale('আটাশ', 'rice_grain', '60', owner: $far);

        $this->assertSame(['কালিজিরা চাল ২৫ কেজির বস্তা'], $this->found(['q' => 'চাল কালিজিরা']));
        $this->assertSame(['কালিজিরা চাল ২৫ কেজির বস্তা'], $this->found(['q' => 'SACK kalijira']));
        // Digits of either kind.
        $this->assertSame(['কালিজিরা চাল ২৫ কেজির বস্তা'], $this->found(['q' => '25 কেজি']));
        // The seller's name, and with a word of the product.
        $this->assertSame(['আটাশ'], $this->found(['q' => 'করিম']));
        $this->assertSame(['দেশি পেঁয়াজ'], $this->found(['q' => 'রহিমের পেঁয়াজ']));
        $this->assertSame([], $this->found(['q' => 'করিম পেঁয়াজ']));
        // The category: its own name first, then what is only in the category.
        $this->assertSame(['কালিজিরা চাল ২৫ কেজির বস্তা', 'আটাশ'], $this->found(['q' => 'চাল']));
        // Signs of the search itself mean nothing.
        $this->assertSame([], $this->found(['q' => '%']));
        $this->assertSame([], $this->found(['q' => '_____']));
        $this->assertCount(3, $this->found(['q' => '   ']));
    }

    public function test_filters_by_district_upazila_price_and_kind_of_seller(): void
    {
        SellerStore::query()->where('business_id', $this->owner['business']->id)->firstOrFail()->forceFill(['upazila' => 'সাভার'])->save();
        $this->onSale('সাভারের চাল', price: '70');
        $shop = $this->newSeller('dhaka', 'ধামরাই স্টোর', 'dhamrai-store');
        SellerStore::query()->where('business_id', $shop['business']->id)->firstOrFail()->forceFill(['upazila' => 'ধামরাই'])->save();
        SellerProfile::query()->where('business_id', $shop['business']->id)->firstOrFail()->forceFill(['seller_kind' => 'person'])->save();
        $this->onSale('ধামরাইয়ের চাল', price: '60', owner: $shop);
        $far = $this->newSeller('bogura', 'করিম স্টোর', 'karim-store');
        $this->onSale('বগুড়ার চাল', price: '50', owner: $far);

        $this->assertEqualsCanonicalizing(['সাভারের চাল', 'ধামরাইয়ের চাল'], $this->found(['area' => ['Dhaka']]));
        $this->assertSame(['ধামরাইয়ের চাল'], $this->found(['area' => ['Dhaka'], 'upazila' => 'dhaka:ধামরাই']));
        $this->assertSame(['সাভারের চাল'], $this->found(['upazila' => 'dhaka:সাভার']));
        // An upazila of another district, or one that is not there, is left out of the filter.
        $this->assertSame(['বগুড়ার চাল'], $this->found(['area' => ['Bogura'], 'upazila' => 'dhaka:সাভার']));
        $this->assertCount(3, $this->found(['upazila' => 'dhaka:নেই', 'area' => ['Nowhere', ['x']], 'kind' => ['king'], 'min' => 'abc', 'category' => ['x']]));
        $this->assertSame(['ধামরাইয়ের চাল'], $this->found(['kind' => ['person']]));
        $this->assertSame(['ধামরাইয়ের চাল'], $this->found(['min' => '৫৫', 'max' => '65']));

        $this->get(route('shop.products', ['area' => ['Dhaka']]))->assertSee('dhaka:সাভার')->assertSee('dhaka:ধামরাই')->assertSee(__('storefront.filter.on'))
            ->assertSee(__('sellers.options.seller_kind.person'));
        $this->assertSame(['ঢাকা' => ['dhaka:ধামরাই' => 'ধামরাই', 'dhaka:সাভার' => 'সাভার']], ShopCatalog::upazilas());
    }

    public function test_nearest_first_goes_by_upazila_district_division_and_the_rest(): void
    {
        // In the buyer's district, but in another upazila (a shop without one of its own has that of its business).
        SellerStore::query()->where('business_id', $this->owner['business']->id)->firstOrFail()->forceFill(['upazila' => 'ধামরাই'])->save();
        $this->onSale('ঢাকার চাল');
        $places = ['চট্টগ্রামের চাল' => ['chattogram', null], 'গাজীপুরের চাল' => ['gazipur', null], 'সাভারের চাল' => ['dhaka', 'সাভার']];
        foreach ($places as $name => [$district, $upazila]) {
            $seller = $this->newSeller($district, $name.' ঘর', 'store-'.$district);
            SellerStore::query()->where('business_id', $seller['business']->id)->firstOrFail()->forceFill(['upazila' => $upazila])->save();
            $this->onSale($name, owner: $seller);
        }

        $this->withSession(['shop.location' => 'dhaka', 'shop.upazila' => 'সাভার']);
        $this->assertSame(['সাভারের চাল', 'ঢাকার চাল', 'গাজীপুরের চাল', 'চট্টগ্রামের চাল'], $this->found(['sort' => 'near']));
        $this->get(route('shop.products'))->assertSee(__('storefront.filter.near'));
        $this->assertSame('সাভারের চাল', $this->found(['q' => 'চাল', 'sort' => 'near', 'tab' => 'shop'], 'search', 'results')[0]);

        // Without a place there is nothing to be near to.
        $this->flushSession();
        $this->get(route('shop.products', ['sort' => 'near']))->assertOk()->assertDontSee(__('storefront.filter.near'))->assertViewHas('filters', fn ($f) => $f->sort === 'popular');
    }

    public function test_the_one_search_has_the_shops_filters_and_the_buyers_area(): void
    {
        $this->onSale('ঢাকার হাঁড়ি', 'crafts', '40', ['sale_scope' => 'district']);
        $this->onSale('দেশের হাঁড়ি', 'crafts', '55');
        $this->withSession(['shop.location' => 'bogura']);

        $page = $this->get(route('search', ['q' => 'হাঁড়ি', 'tab' => 'shop']))->assertOk()->assertSee('দেশের হাঁড়ি')->assertDontSee('ঢাকার হাঁড়ি');
        $page->assertViewHas('hidden', 1)->assertSee('buyer_district')->assertSee(__('storefront.area.show_all'))->assertDontSee(__('market.sample_note.shop'));
        $this->get(route('search', ['q' => 'হাঁড়ি', 'tab' => 'shop', 'all' => 1]))->assertSee('ঢাকার হাঁড়ি')->assertSee(__('storefront.area.not_here'));
        $this->assertSame(['ঢাকার হাঁড়ি'], $this->found(['q' => 'হাঁড়ি', 'tab' => 'shop', 'all' => 1, 'max' => '৪৫'], 'search', 'results'));
        $this->get(route('search', ['q' => 'হাঁড়ি', 'tab' => 'ads']))->assertOk()->assertDontSee('buyer_district');
        $this->get(route('search'))->assertOk()->assertSee(__('market.search.empty_query'));
    }

    public function test_samples_follow_the_same_words_and_filters(): void
    {
        config(['hisabdali.storefront.sample_products' => true]);

        $this->assertContains('মিনিকেট চাল', $this->found(['q' => 'চাল মিনিকেট']));
        $this->assertContains('মিনিকেট চাল', $this->found(['q' => 'রহিম চাল']));
        $this->assertSame([], $this->found(['kind' => ['farmer']]));
        $dhaka = ShopCatalog::samples(null, null, ['upazila' => 'dhaka:সাভার']);
        $this->assertSame(['savar-sobji'], array_values(array_unique(array_column($dhaka, 'seller_slug'))));
        $near = ShopCatalog::samples(null, null, ['sort' => 'near', 'near' => ['dhaka', 'সাভার']]);
        $this->assertSame('savar-sobji', $near[0]['seller_slug']);
    }
}
