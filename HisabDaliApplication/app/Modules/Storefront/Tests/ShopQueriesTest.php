<?php

namespace App\Modules\Storefront\Tests;

use App\Models\ProductCategory;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Listings\Support\Listings;
use App\Support\Site\ShopCategories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The public pages ask the database a few times, however many products they
 * show: before 30 December 2026 the front page of the shop read the list of
 * categories 684 times. And what an admin or a seller changes shows on the
 * next page all the same. Added by hand.
 */
class ShopQueriesTest extends TestCase
{
    use RefreshDatabase;
    use ShopTestSetup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openShop();
    }

    /** @return array{all: int, categories: int, most: int} questions of one page opened by a visitor with nothing kept */
    private function asked(string $url): array
    {
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        $asked = array_map(fn (array $q) => $q['query'].json_encode($q['bindings']), DB::getQueryLog());
        DB::disableQueryLog();

        return [
            'all' => count($asked),
            'categories' => count(array_filter($asked, fn (string $q) => str_contains($q, 'from "product_categories" where "status"'))),
            'most' => $asked === [] ? 0 : max(array_count_values($asked)),
        ];
    }

    /** @return array<string, string> */
    private function pages(): array
    {
        return [
            'shop' => route('shop.index'), 'products' => route('shop.products'), 'category' => route('shop.products', ['category' => 'rice-grain']),
            'offers' => route('shop.offers'), 'cart' => route('shop.cart'), 'reviews' => route('shop.reviews.rules'), 'search' => route('search', ['q' => 'চাল']),
            'ads' => route('ads.index'), 'home' => route('home'),
        ];
    }

    public function test_every_public_page_reads_the_categories_once_and_asks_little(): void
    {
        $this->onSale('কালিজিরা চাল');

        foreach ([false, true] as $samples) {
            config(['hisabdali.storefront.sample_products' => $samples]);

            foreach ($this->pages() as $name => $url) {
                $asked = $this->asked($url);
                // The search also looks for the words in the names of all categories.
                $this->assertLessThanOrEqual($name === 'search' ? 3 : 1, $asked['categories'], $name);
                $this->assertLessThanOrEqual(6, $asked['most'], $name);
                $this->assertLessThan($name === 'shop' ? 60 : 45, $asked['all'], $name);
            }
        }
    }

    public function test_more_products_and_sellers_ask_no_more_questions(): void
    {
        $other = $this->newSeller('dhaka', 'করিম স্টোর', 'karim-store');
        $this->onSale('চাল ১');
        $this->onSale('আপেল ১', 'fruits');
        $this->onSale('চাল ক', owner: $other);
        $few = array_map(fn (string $url) => $this->asked($url)['all'], $this->pages());

        foreach (range(2, 6) as $n) {
            $this->onSale('চাল '.$n);
            $this->onSale('আপেল '.$n, 'fruits');
            $this->onSale('চাল ক'.$n, owner: $other);
        }

        foreach ($this->pages() as $name => $url) {
            $this->assertLessThanOrEqual($few[$name] + 2, $this->asked($url)['all'], $name);
        }
    }

    public function test_a_change_of_a_category_a_price_or_the_stock_shows_on_the_next_page(): void
    {
        $listing = $this->onSale('কালিজিরা চাল');
        $url = route('shop.products');
        $category = ProductCategory::query()->where('key', 'rice_grain')->sole();
        $this->get($url)->assertOk()->assertSee('৳৬৮')->assertSee($category->name_bn);

        // In the admin's own request, and in one that goes past the model.
        $category->update(['name_bn' => 'চাল ও শস্য দানা']);
        $this->assertSame('চাল ও শস্য দানা', ShopCategories::find('rice-grain')['bn']);
        $this->get($url)->assertOk()->assertSee('চাল ও শস্য দানা');
        ProductCategory::query()->whereKey($category->id)->update(['name_bn' => 'সব রকম চাল']);
        $this->get($url)->assertOk()->assertSee('সব রকম চাল')->assertDontSee('চাল ও শস্য দানা');

        // The seller's price.
        $this->backAs($this->owner);
        $row = $listing->variants()->sole();
        Listings::save($this->owner['business'], $listing->refresh(), ['name' => 'কালিজিরা চাল'],
            [['id' => (string) $row->id, 'item_id' => (string) $row->item_id, 'unit_id' => (string) $row->unit_id, 'mode' => 'shared', 'safety' => '0', 'price' => '75']], (string) $this->owner['user']->id);
        auth('web')->logout();
        $this->flushSession();
        $this->get($url)->assertOk()->assertSee('৳৭৫')->assertDontSee('৳৬৮');

        // Out of the shop.
        $listing->refresh()->forceFill(['status' => OnlineListing::DRAFT])->save();
        ListingRefresh::listing($this->owner['business'], $listing);
        $this->get($url)->assertOk()->assertDontSee('কালিজিরা চাল');
    }

    public function test_what_is_kept_does_not_outlive_a_job_or_a_request(): void
    {
        $this->assertNotNull(ShopCategories::find('rice-grain'));
        ProductCategory::query()->where('key', 'rice_grain')->update(['status' => ProductCategory::ARCHIVED]);
        $this->assertNotNull(ShopCategories::find('rice-grain'));

        // What the queue worker does between two jobs.
        $this->app->forgetScopedInstances();
        $this->assertNull(ShopCategories::find('rice-grain'));
    }
}
