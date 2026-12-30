<?php

namespace App\Modules\Storefront\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Union;
use App\Models\User;
use App\Modules\Locations\Tests\LocationTree;
use App\Modules\Sellers\Models\SellerStore;
use App\Modules\Storefront\Support\BuyerArea;
use App\Modules\Storefront\Support\KnownUnion;
use App\Modules\Storefront\Support\ShopSellers;
use App\Support\Site\ShopCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M16.02 Buyers look in one union of the shop: where a seller's union comes from, the filter, the way back to the whole upazila, nearest first and the buyer's bar. Added by hand (batch 50). */
class UnionShopTest extends TestCase
{
    use LocationTree;
    use RefreshDatabase;
    use ShopTestSetup;

    /** @var array<string, mixed> */
    private array $tree;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tree = $this->locationTree();
        Union::create(['upazila_id' => $this->tree['savar']->id, 'type' => 'union', 'name_bn' => 'বিরুলিয়া', 'name_en' => 'Birulia']);
        $this->openShop();
    }

    private function place(Business $business, ?string $upazila, ?string $union, string $district = 'dhaka'): void
    {
        SellerStore::query()->where('business_id', $business->getKey())->firstOrFail()->forceFill(['district' => $district, 'upazila' => $upazila, 'union_name' => $union])->save();
    }

    /** @return list<string> */
    private function found(array $query, string $route = 'shop.products', string $key = 'products'): array
    {
        $data = $this->get(route($route, $query))->assertOk()->viewData($key);

        return array_map(fn ($p) => $p['name']['bn'], ($key === 'results' ? $data['shop'] : $data)->items());
    }

    /** Three shops: two in Savar (Ashulia, Birulia), one in Dhamrai. */
    private function threeShops(): void
    {
        $this->place($this->owner['business'], 'সাভার', 'আশুলিয়া');
        $this->onSale('আশুলিয়ার চাল', price: '70');
        $two = $this->newSeller('dhaka', 'বিরুলিয়া স্টোর', 'birulia-store');
        $this->place($two['business'], 'সাভার', 'বিরুলিয়া');
        $this->onSale('বিরুলিয়ার চাল', price: '60', owner: $two);
        $three = $this->newSeller('dhaka', 'ধামরাই স্টোর', 'dhamrai-store');
        $this->place($three['business'], 'ধামরাই', null);
        $this->onSale('ধামরাইয়ের চাল', price: '50', owner: $three);
    }

    /** The rows of the sellers are kept for a minute; a new name of a place may not empty a list until then. */
    public function test_a_renamed_upazila_finds_its_shops_at_once(): void
    {
        $this->threeShops();
        $this->assertSame(['আশুলিয়ার চাল'], $this->found(['upazila' => 'dhaka:সাভার', 'union' => 'আশুলিয়া']));

        $this->tree['savar']->refresh()->update(['name_bn' => 'সাভার নতুন']);
        $this->tree['union']->refresh()->update(['name_bn' => 'আশুলিয়া নতুন']);
        $this->assertCount(2, $this->found(['upazila' => 'dhaka:সাভার নতুন']));
        // Also from a link that was kept with the old names.
        $this->assertSame(['আশুলিয়ার চাল'], $this->found(['upazila' => 'dhaka:সাভার', 'union' => 'আশুলিয়া']));
    }

    public function test_a_buyer_looks_in_one_union_and_is_told_what_the_whole_upazila_has(): void
    {
        $this->threeShops();
        $savar = ['upazila' => 'dhaka:সাভার'];

        $this->assertCount(2, $this->found($savar));
        $this->get(route('shop.products', $savar))->assertSee('filter_union')->assertSee('সাভার পৌরসভা')->assertDontSee('সব ইউনিয়নের');
        $this->assertSame(['আশুলিয়ার চাল'], $this->found($savar + ['union' => 'আশুলিয়া']));
        $more = route('shop.products', $savar);
        $this->get(route('shop.products', $savar + ['union' => 'আশুলিয়া']))->assertSee('শুধু আশুলিয়া এলাকার')->assertSee('পুরো সাভার উপজেলা দেখুন (২)')->assertSee(e($more), false);
        // Nobody there: said in words, with the way to the upazila.
        $this->get(route('shop.products', $savar + ['union' => 'সাভার পৌরসভা']))->assertOk()->assertSee('সাভার পৌরসভা এলাকার কোনো বিক্রেতার কাছে')->assertSee('পুরো সাভার উপজেলা দেখুন (২)');
        // The other filters hold for the count of the upazila as well.
        $this->get(route('shop.products', $savar + ['union' => 'আশুলিয়া', 'min' => '৬৫']))->assertSee('আশুলিয়ার চাল')->assertDontSee('পুরো সাভার উপজেলা দেখুন');

        // Another upazila was picked while the union stood in the form; a union of nowhere; a list; no upazila at all.
        $this->assertSame(['ধামরাইয়ের চাল'], $this->found(['upazila' => 'dhaka:ধামরাই', 'union' => 'আশুলিয়া', 'union_of' => 'সাভার']));
        Union::create(['upazila_id' => $this->tree['dhamrai']->id, 'type' => 'union', 'name_bn' => 'আশুলিয়া', 'name_en' => 'Ashulia']);
        $this->assertSame(['ধামরাইয়ের চাল'], $this->found(['upazila' => 'dhaka:ধামরাই', 'union' => 'আশুলিয়া', 'union_of' => 'সাভার']));
        $this->assertSame([], $this->found(['upazila' => 'dhaka:ধামরাই', 'union' => 'আশুলিয়া', 'union_of' => 'ধামরাই']));
        $this->assertCount(2, $this->found($savar + ['union' => 'নেই']));
        $this->assertCount(2, $this->found($savar + ['union' => ['আশুলিয়া']]));
        $this->assertCount(3, $this->found(['union' => 'আশুলিয়া']));

        // The shop part of the one search, and English.
        $this->assertSame(['আশুলিয়ার চাল'], $this->found(['q' => 'চাল', 'tab' => 'shop', 'union' => 'আশুলিয়া'] + $savar, 'search', 'results'));
        $page = (string) $this->withSession(['locale' => 'en'])->get(route('search', ['q' => 'চাল', 'tab' => 'shop', 'union' => 'আশুলিয়া'] + $savar))->assertOk()->assertSee('Only products of sellers in Ashulia')->assertSee('See the whole of Savar upazila (2)')->getContent();
        $this->assertStringNotContainsString('storefront.', strip_tags($page));
    }

    public function test_an_upazila_without_unions_asks_for_none_and_samples_never_claim_one(): void
    {
        $this->threeShops();
        $this->get(route('shop.products', ['upazila' => 'dhaka:ধামরাই']))->assertOk()->assertDontSee('filter_union');
        $this->get(route('shop.products'))->assertOk()->assertDontSee('filter_union')->assertSee('ইউনিয়নও বাছা যাবে');

        config(['hisabdali.storefront.sample_products' => true]);
        $this->assertNotSame([], ShopCatalog::samples(null, null, ['upazila' => 'dhaka:সাভার']));
        $this->assertSame([], ShopCatalog::samples(null, null, ['upazila' => 'dhaka:সাভার', 'union' => 'আশুলিয়া']));
    }

    public function test_nearest_first_begins_with_the_buyers_union(): void
    {
        $this->threeShops();
        $far = $this->newSeller('gazipur', 'গাজীপুর স্টোর', 'gazipur-store');
        // The same name of a union in another district is not near.
        $this->place($far['business'], 'কাপাসিয়া', 'আশুলিয়া', 'gazipur');
        $this->onSale('গাজীপুরের চাল', owner: $far);

        $this->withSession(['shop.location' => 'dhaka', 'shop.upazila' => 'সাভার', 'shop.union' => 'আশুলিয়া']);
        $this->assertSame(['আশুলিয়ার চাল', 'বিরুলিয়ার চাল', 'ধামরাইয়ের চাল', 'গাজীপুরের চাল'], $this->found(['sort' => 'near']));
        $this->withSession(['shop.union' => 'বিরুলিয়া']);
        $this->assertSame(['বিরুলিয়ার চাল', 'আশুলিয়ার চাল', 'ধামরাইয়ের চাল', 'গাজীপুরের চাল'], $this->found(['sort' => 'near']));
        $this->assertSame([0, 1, 2, 3], array_keys(ShopSellers::byDistance('dhaka', 'সাভার', 'আশুলিয়া')));
    }

    public function test_a_new_name_of_a_place_loses_no_seller(): void
    {
        $this->threeShops();
        $this->tree['union']->update(['name_bn' => 'নতুন আশুলিয়া']);
        ShopSellers::forget();

        $this->assertSame(['আশুলিয়ার চাল'], $this->found(['upazila' => 'dhaka:সাভার', 'union' => 'নতুন আশুলিয়া']));
        // An address somebody kept with the old name.
        $this->assertSame(['আশুলিয়ার চাল'], $this->found(['upazila' => 'dhaka:সাভার', 'union' => 'আশুলিয়া']));
    }

    public function test_the_bar_keeps_the_union_while_the_upazila_stays(): void
    {
        $savar = ['district' => 'dhaka', 'upazila' => 'সাভার'];
        $this->post(route('shop.location'), $savar)->assertSessionHas('shop.upazila', 'সাভার');
        $this->get(route('shop.products'))->assertSee('buyer_union')->assertSee('আশুলিয়া');
        $this->post(route('shop.location'), $savar + ['union' => 'আশুলিয়া', 'union_of' => 'সাভার'])->assertSessionHas('shop.union', 'আশুলিয়া');
        $this->get(route('shop.products'))->assertSee(__('storefront.area.shown', ['place' => 'আশুলিয়া, সাভার, ঢাকা']));

        // A page that asks for no union, as the checkout and the page of a service.
        BuyerArea::pick('dhaka', 'সাভার');
        $this->assertSame('আশুলিয়া', BuyerArea::union());
        BuyerArea::pick('dhaka', 'ধামরাই');
        $this->assertNull(BuyerArea::union());

        $this->post(route('shop.location'), $savar + ['union' => 'আশুলিয়া']);
        $this->post(route('shop.location'), ['district' => 'dhaka', 'upazila' => 'ধামরাই', 'union' => 'আশুলিয়া', 'union_of' => 'সাভার'])->assertSessionHas('shop.upazila', 'ধামরাই');
        $this->assertNull(session('shop.union'));
        $this->get(route('shop.products'))->assertDontSee('buyer_union');
        $this->post(route('shop.location'), $savar + ['union' => ['x']])->assertSessionHasErrors('union');
    }

    public function test_a_signed_in_buyer_starts_with_the_union_of_their_profile(): void
    {
        $buyer = User::factory()->create(['district' => 'dhaka', 'upazila' => 'সাভার']);
        $buyer->forceFill(['location_level' => 'village', 'location_id' => $this->tree['village']->id])->save();
        $this->actingAs($buyer)->get(route('shop.products'))->assertOk()->assertViewHas('filters', fn ($f) => $f->buyerUnion === 'আশুলিয়া');

        // The account says another upazila than the profile: then the union is not known.
        $other = User::factory()->create(['district' => 'dhaka', 'upazila' => 'ধামরাই']);
        $other->forceFill(['location_level' => 'union', 'location_id' => $this->tree['union']->id])->save();
        $this->assertNull(KnownUnion::ofProfile($other, 'dhaka', 'ধামরাই'));
    }

    public function test_the_store_page_offers_the_union_that_is_known_and_keeps_the_picked_one(): void
    {
        $owner = $this->seller();
        $owner['business']->forceFill(['district' => 'dhaka', 'upazila' => 'সাভার'])->save();
        $plot = fn (Union $union) => (new Asset)->forceFill(['business_id' => $owner['business']->id, 'asset_type' => 'land', 'code' => 'L-'.$union->name_en, 'name' => 'জমি '.$union->name_en, 'ownership' => 'own', 'attributes' => (object) [],
            'district_id' => $this->tree['district']->id, 'upazila_id' => $this->tree['savar']->id, 'union_id' => $union->id])->save();
        $plot($this->tree['union']);
        $this->backAs($owner);
        $picked = '<option value="আশুলিয়া" selected>';
        $this->get(route('panel.seller_store.edit'))->assertOk()->assertSee($picked, false);

        $form = ['name' => 'রহিমের খামার', 'slug' => 'rahim-savar', 'district' => 'dhaka', 'upazila' => 'সাভার', 'open_days' => ['sat'], 'has_pickup' => '1'];
        $store = fn () => SellerStore::query()->where('business_id', $owner['business']->id)->firstOrFail();
        // Left empty by the seller, it stays empty: nothing is told that was only offered.
        $this->put(route('panel.seller_store.update'), $form + ['union_name' => ''])->assertSessionHasNoErrors();
        $this->assertNull($store()->union_name);
        $this->get(route('panel.seller_store.edit'))->assertDontSee($picked, false);
        $this->put(route('panel.seller_store.update'), $form + ['union_name' => 'বিরুলিয়া'])->assertSessionHasNoErrors();
        $this->assertSame('বিরুলিয়া', $store()->union_name);
        $this->assertSame('বিরুলিয়া, সাভার, ঢাকা', $store()->areaLabel());
        // Another upazila, but no union picked again.
        $this->put(route('panel.seller_store.update'), array_replace($form, ['upazila' => 'ধামরাই']) + ['union_name' => 'বিরুলিয়া'])->assertSessionHasNoErrors();
        $this->assertSame(['ধামরাই', null], [$store()->upazila, $store()->union_name]);
        $this->withSession(['locale' => 'en'])->get(route('panel.seller_store.edit'))->assertOk()->assertSee('Union or pourashava')->assertDontSee('seller_store.');

        // Plots in two unions say nothing about the shop.
        $plot(Union::query()->where('name_en', 'Birulia')->firstOrFail());
        $this->assertNull(KnownUnion::ofBusiness($owner['business'], 'dhaka', 'সাভার'));
    }

    public function test_the_list_of_unions_for_the_forms(): void
    {
        $this->getJson(route('shop.unions', ['district' => 'dhaka', 'upazila' => 'সাভার']))->assertOk()
            ->assertExactJson(['data' => [['id' => 'আশুলিয়া', 'label' => 'আশুলিয়া'], ['id' => 'বিরুলিয়া', 'label' => 'বিরুলিয়া'], ['id' => 'সাভার পৌরসভা', 'label' => 'সাভার পৌরসভা']]]);
        $this->withSession(['locale' => 'en'])->getJson(route('shop.unions', ['district' => 'dhaka', 'upazila' => 'সাভার']))->assertJsonPath('data.0.label', 'Ashulia');

        foreach ([[], ['district' => 'dhaka', 'upazila' => 'ধামরাই'], ['district' => ['x'], 'upazila' => ['y']], ['district' => 'x', 'upazila' => 'সাভার']] as $query) {
            $this->getJson(route('shop.unions', $query))->assertOk()->assertExactJson(['data' => []]);
        }
    }
}
