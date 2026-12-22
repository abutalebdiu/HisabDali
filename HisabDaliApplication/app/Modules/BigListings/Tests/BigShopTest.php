<?php

namespace App\Modules\BigListings\Tests;

use App\Modules\BigListings\Support\BigSettings;
use App\Modules\Listings\Support\ListingStock;
use App\Modules\ShopOrders\Support\Cart;
use App\Modules\Storefront\Support\BuyerArea;
use App\Support\Site\ShopCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M15.14 What buyers see: the page, the lists, the filters, the seller's number, and never the bag. Added by hand (batch 17). */
class BigShopTest extends TestCase
{
    use BigTestSetup;
    use RefreshDatabase;

    public function test_the_page_shows_the_facts_and_covers_the_number(): void
    {
        $listing = $this->inShop();
        $page = $this->reads(route('shop.show', $listing->slug));
        $page->assertSee('টাটা পিকআপ ১ টন')->assertSee('৳১১,৫০,০০০')->assertSee('২০১৯')->assertSee('৮৪,০০০')->assertSee('ঢাকা মেট্রো-ন ••-••••')
            ->assertSee('সাভার বাসস্ট্যান্ড')->assertSee(__('big_listings.site.rules.1'))
            ->assertDontSee('৯১৭৩')->assertDontSee('9173')->assertDontSee(__('site.shop.add_to_cart'))->assertDontSee('2233')->assertDontSee('২২৩৩');
        $this->get(route('shop.contact', $listing->slug))->assertRedirect(route('shop.show', $listing->slug).'#viewing');

        // Without a price, in English.
        $talk = $this->inShop(['name' => 'হিনো ট্রাক', 'name_en' => 'Hino truck', 'price_kind' => 'ask', 'price' => '', 'big_brand_id' => $this->brand('Hino')]);
        $this->withSession(['locale' => 'en'])->get(route('shop.show', $talk->slug))->assertSee('Hino truck')->assertSee('Price in a talk')->assertSee('Used');
        $this->assertNull($talk->price_paisa);
    }

    public function test_it_never_goes_into_the_bag(): void
    {
        $listing = $this->inShop();
        $this->from(route('shop.index'))->post(route('shop.cart.add'), ['slug' => $listing->slug])->assertRedirect();
        $this->assertSame([], (array) Cart::items());
        // Rows from the time it was an ordinary product do not help.
        $rice = $this->onSale('মিনিকেট চাল');
        $row = $rice->variants()->first();
        $rice->forceFill(['kind' => 'big'])->save();
        $this->post(route('shop.cart.add'), ['slug' => $rice->slug, 'variant' => (string) $row->id]);
        $this->assertSame([], (array) Cart::items());
        $this->assertSame(0, ListingStock::orderable($this->business, $rice, $row->load('item.baseUnit')));
    }

    public function test_the_lists_the_front_page_and_the_filters_find_it(): void
    {
        $pickup = $this->inShop();
        $new = $this->inShop(['name' => 'নতুন ইজিবাইক', 'name_en' => '', 'big_kind_id' => $this->kind('easy_bike'), 'big_brand_id' => '', 'brand_text' => 'লোকাল', 'made_year' => '2026', 'km' => '', 'condition' => 'new', 'price_kind' => 'fixed', 'price' => '185000']);
        $this->inShop(['name' => 'দাম ছাড়া বাস', 'name_en' => '', 'big_kind_id' => $this->kind('bus'), 'price_kind' => 'ask', 'made_year' => '2012']);
        $this->onSale('মিনিকেট চাল');

        // A buyer far away sees them too: they come to the seller.
        BuyerArea::pick('bogura', null);
        $this->assertSame(3, ShopCatalog::total('vehicles', null, ['reach' => 'bogura']));
        $this->assertSame(3, ShopCatalog::counts('bogura')['vehicles']);
        $this->reads(route('shop.index'))->assertSee('টাটা পিকআপ ১ টন')->assertSee(__('site.shop.vehicles'));

        $list = fn (array $q) => $this->reads(route('shop.products', $q + ['category' => 'vehicles']));
        $list([])->assertSee('টাটা পিকআপ ১ টন')->assertSee('নতুন ইজিবাইক')->assertSee('দাম ছাড়া বাস')->assertSee('name="vkind"', false)->assertDontSee('মিনিকেট চাল');
        $list(['vkind' => 'pickup'])->assertSee('টাটা পিকআপ ১ টন')->assertDontSee('নতুন ইজিবাইক');
        $list(['vbrand' => 'Tata', 'vkind' => 'bus'])->assertSee('দাম ছাড়া বাস')->assertDontSee('টাটা পিকআপ ১ টন');
        $list(['vfrom' => '২০২০'])->assertSee('নতুন ইজিবাইক')->assertDontSee('টাটা পিকআপ ১ টন');
        $list(['vto' => '2015'])->assertSee('দাম ছাড়া বাস')->assertDontSee('নতুন ইজিবাইক');
        $list(['vstate' => 'new', 'max' => '২০০০০০'])->assertSee('নতুন ইজিবাইক')->assertDontSee('দাম ছাড়া বাস');
        $list(['vstate' => 'stolen', 'vkind' => 'x', 'vfrom' => 'abc'])->assertSee('টাটা পিকআপ ১ টন')->assertSee('নতুন ইজিবাইক');
        $list(['area' => ['Bogura']])->assertSee('টাটা পিকআপ ১ টন');
        // Highest price first, the one without a price last.
        $this->assertSame([$pickup->slug, $new->slug], array_slice(array_column(ShopCatalog::search('vehicles', null, ['sort' => 'price_high'])->items(), 'slug'), 0, 2));
        // Elsewhere those filters mean nothing.
        $this->get(route('shop.products', ['category' => 'rice-grain', 'vkind' => 'pickup']))->assertOk()->assertSee('মিনিকেট চাল')->assertDontSee('name="vkind"', false);

        // Found by brand, kind and year although the name does not say them.
        foreach (['mahindra' => 0, 'pickup ace' => 1, 'ইজিবাইক ২০২৬' => 1, 'লোকাল' => 1] as $words => $n) {
            $this->assertSame($n, ShopCatalog::total(null, (string) $words), (string) $words);
        }
    }

    public function test_the_number_is_shown_after_a_press_to_people_with_an_account_and_counted_once(): void
    {
        $listing = $this->inShop();
        $second = $this->inShop(['name' => 'আরেকটা পিকআপ']);
        $show = route('shop.show', $listing->slug);
        $call = route('shop.big.call', $listing->slug);
        $this->get($show)->assertSee(__('big_listings.site.call_login'))->assertDontSee('01711223344');
        $this->post($call)->assertSessionHasErrors('call');
        $this->get(route('shop.big.login', $listing->slug))->assertRedirect(route('login'))->assertSessionHas('url.intended', $show);

        $this->buyer();
        $this->get($show)->assertSee(__('big_listings.site.call'))->assertDontSee('1711223344');
        $this->post($call)->assertRedirect($show.'#call')->assertSessionHasNoErrors();
        $this->get($show)->assertSee('tel:+8801711223344', false)->assertSee('০১৭১১২২৩৩৪৪');
        $this->post($call);
        $this->assertSame(1, $this->big($listing)->calls);

        // Enough for today.
        BigSettings::fake(['call_per_day' => 1]);
        $this->post(route('shop.big.call', $second->slug))->assertSessionHasErrors('call');
        $this->get(route('shop.show', $second->slug))->assertDontSee('1711223344');

        // Everybody, when the admin says so.
        BigSettings::fake(['call_login' => 0]);
        $this->visitor();
        $this->post(route('shop.big.call', $second->slug))->assertSessionHasNoErrors();
        $this->get(route('shop.show', $second->slug))->assertSee('tel:+8801711223344', false);
        $this->post(route('shop.big.call', 'not-there'))->assertNotFound();
    }
}
