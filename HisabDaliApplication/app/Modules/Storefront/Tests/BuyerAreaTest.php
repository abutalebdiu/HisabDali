<?php

namespace App\Modules\Storefront\Tests;

use App\Models\User;
use App\Modules\SellerOrders\Support\DeliveryOptions;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\Storefront\Support\BuyerArea;
use App\Support\Site\ShopCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M16.06 Where the buyer is, and that the lists show what the seller really brings there. Added by hand (batch 13). */
class BuyerAreaTest extends TestCase
{
    use RefreshDatabase;
    use ShopTestSetup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openShop();
    }

    /** @return list<string> */
    private function reaching(string $district): array
    {
        return collect(ShopCatalog::search(null, null, ['reach' => $district])->items())->map(fn ($p) => $p['name']['bn'])->sort()->values()->all();
    }

    public function test_the_pick_in_the_top_bar_is_kept_with_its_upazila(): void
    {
        $this->from(route('shop.products'))->post(route('shop.location'), ['district' => 'bogura', 'upazila' => 'শেরপুর'])->assertRedirect(route('shop.products'))
            ->assertSessionHas(['shop.location' => 'bogura', 'shop.upazila' => 'শেরপুর']);
        $this->get(route('shop.products'))->assertSee(__('storefront.area.shown', ['place' => 'শেরপুর, বগুড়া']));

        // Another district: the old upazila does not stay.
        $this->post(route('shop.location'), ['district' => 'dhaka', 'upazila' => 'শেরপুর'])->assertSessionHasNoErrors()->assertSessionHas('shop.location', 'dhaka');
        $this->assertNull(session('shop.upazila'));
        $this->post(route('shop.location'), ['district' => 'nowhere'])->assertSessionHasErrors('district');

        $this->post(route('shop.location'), ['district' => ''])->assertSessionHas('shop.location', BuyerArea::ALL);
        $this->get(route('shop.products'))->assertOk()->assertViewHas('filters', fn ($f) => $f->district === null);
    }

    public function test_a_signed_in_buyer_starts_from_their_own_area(): void
    {
        $this->onSale('ঢাকার লাউ', 'vegetables', '40');
        $this->onSale('দেশের চাল');
        $buyer = User::factory()->create(['district' => 'bogura', 'upazila' => 'শেরপুর']);

        $this->actingAs($buyer)->get(route('shop.products'))->assertOk()->assertSee(__('location.from_profile'))->assertSee('দেশের চাল')->assertDontSee('ঢাকার লাউ')->assertViewHas('hidden', 1);
        $this->get(route('shop.index'))->assertDontSee('ঢাকার লাউ')->assertViewHas('counts', fn ($c) => $c['vegetables'] === 0 && $c['rice-grain'] === 1);

        // "সব জেলা" is remembered over the account's own.
        $this->post(route('shop.location'), ['district' => '']);
        $this->get(route('shop.products'))->assertSee('ঢাকার লাউ')->assertDontSee(__('location.from_profile'));
    }

    public function test_all_products_are_shown_greyed_without_a_bag_button(): void
    {
        $far = $this->onSale('ঢাকার হাঁড়ি', 'crafts', '40', ['sale_scope' => 'district']);
        $near = $this->onSale('দেশের হাঁড়ি', 'crafts', '40');
        $button = fn ($listing) => 'name="slug" value="'.$listing->slug.'"';

        $this->withSession(['shop.location' => 'bogura'])->get(route('shop.products', ['all' => 1]))->assertSee('ঢাকার হাঁড়ি')->assertSee(__('storefront.area.not_here'))
            ->assertSee($button($near), false)->assertDontSee($button($far), false);
        // Nor on its own page, nor beside others.
        $this->get(route('shop.show', $far->slug))->assertOk()->assertSee(__('storefront.area.not_reaching'))->assertDontSee('name="qty"', false);
        $this->get(route('shop.show', $near->slug))->assertViewHas('related', []);
        $this->withSession(['shop.location' => 'dhaka'])->get(route('shop.show', $near->slug))->assertViewHas('related', fn ($r) => array_column($r, 'slug') === [$far->slug]);
    }

    public function test_the_lists_the_page_and_the_order_agree_on_what_reaches_a_buyer(): void
    {
        $listings = [];
        foreach (['pickup', 'district', 'division', 'country'] as $scope) {
            $listings[$scope] = $this->onSale('চাল '.$scope, fields: ['sale_scope' => $scope]);
        }

        $rules = [
            [], ['pickup' => false], ['widest_scope' => 'district'], ['widest_scope' => 'division', 'not_served' => ['gazipur'], 'pickup' => false],
            ['sends' => false, 'pickup' => true], ['not_served' => ['bogura', 'gazipur']],
        ];

        foreach ($rules as $n => $rule) {
            $this->deliveryRules($rule);

            foreach (['dhaka', 'gazipur', 'tangail', 'bogura'] as $buyer) {
                $expected = [];
                foreach ($listings as $scope => $listing) {
                    $ways = DeliveryOptions::for($listing->business()->first(), $listing, $buyer);
                    $gets = isset($ways['delivery']) || (isset($ways['pickup']) && $buyer === 'dhaka');
                    $this->assertSame($gets, ShopCatalog::canReach(ShopCatalog::find($listing->slug), $buyer), "rule {$n}, {$scope}, {$buyer}");
                    if ($gets) {
                        $expected[] = 'চাল '.$scope;
                    }
                }
                sort($expected);
                $this->assertSame($expected, $this->reaching($buyer), "rule {$n}, {$buyer}");
            }
        }
    }

    public function test_a_sellers_new_rule_shows_at_once(): void
    {
        $listing = $this->onSale('দেশের চাল');
        $this->assertSame(['দেশের চাল'], $this->reaching('bogura'));
        $this->assertSame('country', ShopCatalog::find($listing->slug)['scope']);

        $this->deliveryRules(['not_served' => ['bogura']]);
        $this->assertSame([], $this->reaching('bogura'));

        $this->deliveryRules(['widest_scope' => 'district']);
        $this->assertSame('district', ShopCatalog::find($listing->slug)['scope']);
        $this->assertSame([], $this->reaching('gazipur'));

        // The store page moves to Gazipur.
        $this->backAs($this->owner);
        SellerStores::save($this->owner['business'], ['is_published' => true, 'name' => 'রহিমের খামার', 'slug' => 'rahim-farm', 'district' => 'gazipur', 'upazila' => null, 'show_phone' => false, 'has_pickup' => false], [], []);
        $this->assertSame(['দেশের চাল'], $this->reaching('gazipur'));
        $this->assertSame([], $this->reaching('dhaka'));
    }
}
