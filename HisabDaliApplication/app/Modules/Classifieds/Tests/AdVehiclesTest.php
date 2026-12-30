<?php

namespace App\Modules\Classifieds\Tests;

use App\Models\Union;
use App\Modules\BigListings\Models\BigListing;
use App\Modules\BigListings\Tests\BigTestSetup;
use App\Modules\Classifieds\Database\Seeders\AdCategorySeeder;
use App\Modules\Classifieds\Models\AdField;
use App\Modules\Classifieds\Support\AdMarket;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdVehicles;
use App\Modules\Classifieds\Support\OptionLines;
use App\Modules\Locations\Tests\LocationTree;
use App\Modules\Sellers\Models\SellerStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M80.16 Vehicles of showrooms stand in the shop, those of people in the ads; whoever looks for one finds both and sees which is which. Added by hand (batch 20). */
class AdVehiclesTest extends TestCase
{
    use BigTestSetup {
        setUp as private shopSetUp;
        tearDown as private shopTearDown;
    }
    use LiveAds;
    use LocationTree;
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->shopSetUp();
        AdSettings::fake();
        $this->seed(AdCategorySeeder::class);
    }

    protected function tearDown(): void
    {
        AdSettings::fake(null);
        $this->shopTearDown();
    }

    /** @param array<string, mixed> $query @return list<string> "ad: …" or "shop: …" in the order of the page */
    private function found(string $category, array $query = []): array
    {
        $page = $this->get(route('ads.category', [$category] + $query + ['district' => 'all']))->assertOk();

        return collect($page->viewData('ads')->items())->map(fn (array $t) => $t['from'].': '.($t['from'] === 'ad' ? $t['ad']->title : $t['product']['name']['bn']))->sort()->values()->all();
    }

    public function test_both_come_and_each_says_which_it_is(): void
    {
        $pickup = $this->inShop(['gear' => 'manual', 'cc' => '৮০০', 'past' => 'first_owner']);
        $car = $this->liveAd('Toyota Axio ২০১৬', 'cars', ['price_paisa' => 185000000, 'condition' => 'used_abroad', 'ad_brand_id' => null, 'brand_name' => 'Toyota', 'details' => ['made_year' => '2016', 'km' => '68000', 'fuel' => 'hybrid', 'gear' => 'auto', 'cc' => '1500', 'registration' => 'yes']]);

        $this->assertSame(['ad: Toyota Axio ২০১৬', 'shop: টাটা পিকআপ ১ টন'], $this->found('vehicles'));
        $page = $this->get(route('ads.category', ['vehicles', 'district' => 'all']))->assertSee(route('shop.show', $pickup->slug))->assertSee(route('ads.show', $car->slug))->assertSee(__('ads_public.card.showroom'))->assertSee(__('market.ads.kind_person'))
            ->assertSee(__('ads_public.vehicles.note'))->assertSee('৳১১,৫০,০০০')->assertSee('৮৪,০০০')->assertDontSee('৯১৭৩')->assertDontSee('9173');
        $this->assertSame([2, 1, 1], [$page->viewData('counts')['vehicles'], $page->viewData('counts')['trucks'], $page->viewData('counts')['cars']]);

        // Showroom, person, or both.
        $this->assertSame(['shop: টাটা পিকআপ ১ টন'], $this->found('vehicles', ['by' => 'business']));
        $this->assertSame(['ad: Toyota Axio ২০১৬'], $this->found('vehicles', ['by' => 'person']));
        $this->assertSame(['shop: টাটা পিকআপ ১ টন'], $this->found('trucks'));
        $this->assertSame(['ad: Toyota Axio ২০১৬'], $this->found('cars'));
        $this->assertSame([], $this->found('vehicle_parts'));
        $this->assertSame([], $this->found('mobiles'));

        // The shop's page of vehicles leads to those of people and holds none itself.
        $this->get(route('shop.products', ['category' => 'vehicles']))->assertOk()->assertSee('টাটা পিকআপ ১ টন')->assertDontSee('Toyota Axio ২০১৬')->assertSee(__('ads_public.vehicles.people_link', ['count' => '১']));
        $this->get(route('shop.products', ['category' => 'rice-grain']))->assertOk()->assertDontSee(__('ads_public.vehicles.people_title'));
    }

    public function test_the_same_filters_hold_for_both(): void
    {
        $this->inShop(['gear' => 'manual', 'cc' => '800', 'past' => 'accident']);
        $this->liveAd('Tata ACE ২০২২', 'trucks', ['price_paisa' => 90000000, 'condition' => 'used_here', 'brand_name' => 'Tata', 'district' => 'bogura', 'upazila' => 'শেরপুর', 'details' => ['made_year' => '2022', 'km' => '30000', 'fuel' => 'cng', 'registration' => 'yes']]);
        $both = ['ad: Tata ACE ২০২২', 'shop: টাটা পিকআপ ১ টন'];
        [$ad, $shop] = [[$both[0]], [$both[1]]];

        $this->assertSame($both, $this->found('trucks', ['brand' => 'Tata']));
        $this->assertSame([], $this->found('trucks', ['brand' => 'Hino']));
        $this->assertSame($both, $this->found('trucks', ['condition' => 'used_here']));
        $this->assertSame([], $this->found('trucks', ['condition' => 'new']));
        $this->assertSame($shop, $this->found('trucks', ['f' => ['made_year' => ['to' => '২০২০']]]));
        $this->assertSame($ad, $this->found('trucks', ['f' => ['km' => ['to' => '৫০০০০']]]));
        $this->assertSame($shop, $this->found('trucks', ['f' => ['fuel' => 'diesel']]));
        $this->assertSame($both, $this->found('trucks', ['f' => ['registration' => 'yes']]));
        $this->assertSame($shop, $this->found('trucks', ['min' => '১০,০০,০০০']));
        $this->assertSame($ad, $this->found('trucks', ['district' => 'bogura']));
        $this->assertSame($shop, $this->found('trucks', ['district' => 'dhaka']));
        $this->assertSame($both, $this->found('trucks', ['q' => 'tata']));
        $page = $this->get(route('ads.category', ['trucks', 'district' => 'all', 'sort' => 'price_high']))->viewData('ads')->items();
        $this->assertSame(['shop', 'ad'], array_column($page, 'from'));
        $page = $this->get(route('ads.category', ['trucks', 'district' => 'all', 'sort' => 'price_low']))->viewData('ads')->items();
        $this->assertSame(['ad', 'shop'], array_column($page, 'from'));
    }

    public function test_a_union_holds_for_the_vehicles_of_shops_too(): void
    {
        $savar = $this->locationTree()['savar'];
        Union::create(['upazila_id' => $savar->id, 'type' => 'union', 'name_bn' => 'বিরুলিয়া', 'name_en' => 'Birulia']);
        $pickup = $this->inShop();
        SellerStore::query()->where('business_id', $pickup->business_id)->firstOrFail()->forceFill(['district' => 'dhaka', 'upazila' => 'সাভার', 'union_name' => 'আশুলিয়া'])->save();
        $this->liveAd('Tata ACE', 'trucks', ['union_name' => 'বিরুলিয়া']);
        $place = ['district' => 'dhaka', 'upazila' => 'সাভার'];

        $this->assertCount(2, $this->found('trucks', $place));
        $this->assertSame(['shop: টাটা পিকআপ ১ টন'], $this->found('trucks', $place + ['union' => 'আশুলিয়া']));
        $this->assertSame(['ad: Tata ACE'], $this->found('trucks', $place + ['union' => 'বিরুলিয়া']));
        $this->assertSame(['shop: টাটা পিকআপ ১ টন'], $this->found('trucks', ['q' => 'ashulia']));
        $this->assertSame(1, $this->get(route('ads.category', ['trucks', 'union' => 'আশুলিয়া'] + $place))->viewData('counts')['trucks']);
    }

    public function test_the_one_search_finds_both_and_never_mixes_the_tabs(): void
    {
        $pickup = $this->inShop();
        $this->inShop(['name' => 'জেনারেটর ৫০ কেভিএ', 'name_en' => '', 'big_kind_id' => $this->kind('generator'), 'big_brand_id' => '', 'model' => '', 'registration' => 'none', 'registration_no' => '']);
        $this->liveAd('Honda Livo ২০২৩', 'motorcycles', ['brand_name' => 'Honda']);
        $this->onSale('মিনিকেট চাল');
        $count = fn (string $q, string $tab = 'ads') => $this->get(route('search', ['q' => $q, 'tab' => $tab]))->assertOk()->viewData('counts');

        // "গাড়ি" stands in neither name.
        $this->assertSame(2, $count('গাড়ি')['ads']);
        $this->assertSame(1, $count('পিকআপ')['ads']);
        $this->assertSame(1, $count('honda')['ads']);
        $this->assertSame(0, $count('জেনারেটর')['ads']);
        $this->assertSame(0, $count('মিনিকেট')['ads']);
        $this->get(route('search', ['q' => 'গাড়ি', 'tab' => 'ads']))->assertSee('Honda Livo ২০২৩')->assertSee(route('shop.show', $pickup->slug))->assertSee(__('ads_public.card.showroom'));
        $this->assertSame(1, $this->get(route('search', ['q' => 'গাড়ি', 'tab' => 'ads', 'by' => 'person']))->viewData('counts')['ads']);
        // A person's ad never stands in the shop.
        $this->get(route('search', ['q' => 'honda', 'tab' => 'shop']))->assertDontSee('Honda Livo ২০২৩');
    }

    public function test_the_fields_have_the_same_names_and_codes_on_both_sides(): void
    {
        $this->assertSame([], array_diff(AdVehicles::FIELDS, (new BigListing)->getFillable()));

        foreach (['fuel' => BigListing::FUELS, 'gear' => BigListing::GEARS, 'past' => BigListing::PASTS, 'registration' => BigListing::PAPER, 'fitness' => BigListing::PAPER, 'tax_token' => BigListing::PAPER] as $key => $codes) {
            foreach (AdField::query()->where('key', $key)->whereHas('category', fn ($q) => $q->whereHas('parent', fn ($p) => $p->where('key', 'vehicles')))->get() as $field) {
                $this->assertSame([], array_diff(array_keys(OptionLines::parse($field->choices)), $codes), $key);
            }
        }

        // Every filter the vehicles have is known of those in the shop.
        $filters = AdField::query()->where('in_filter', true)->whereHas('category', fn ($q) => $q->where('key', '!=', 'bicycles')->whereHas('parent', fn ($p) => $p->where('key', 'vehicles')))->pluck('key')->unique()->all();
        $this->assertSame([], array_values(array_diff($filters, AdVehicles::FIELDS)));
    }

    public function test_a_seller_writes_gear_engine_and_past(): void
    {
        $listing = $this->inShop(['gear' => 'auto', 'cc' => '১৫০০', 'past' => 'needs_repair']);
        $big = $this->big($listing);
        $this->assertSame(['auto', 1500, 'needs_repair'], [$big->gear, $big->cc, $big->past]);
        $this->reads(route('shop.show', $listing->slug))->assertSee('অটো')->assertSee('১৫০০ সিসি')->assertSee('মেরামত লাগবে');
        $this->backAs($this->owner);
        $this->reads(route('panel.big_listings.show', $listing))->assertSee('১৫০০ সিসি');
        $this->post(route('panel.big_listings.store'), $this->form(['gear' => 'flying', 'cc' => '0', 'past' => 'stolen']))->assertSessionHasErrors(['gear', 'cc', 'past']);
        // One without them is as before.
        $this->assertNull($this->big($this->inShop(['name' => 'আরেকটা']))->gear);
    }

    public function test_the_range_of_prices_asks_only_ads(): void
    {
        AdSettings::fake(['market_least' => 3]);
        $this->inShop(['price' => '1']);
        $ads = array_map(fn (int $lakh) => $this->liveAd('Tata '.$lakh, 'trucks', ['brand_name' => 'Tata', 'price_paisa' => $lakh * 10000000]), [5, 6, 7, 8]);
        $this->assertSame(3, AdMarket::range($ads[0])['count']);
    }
}
