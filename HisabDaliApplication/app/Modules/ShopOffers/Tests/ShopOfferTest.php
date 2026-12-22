<?php

namespace App\Modules\ShopOffers\Tests;

use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopOffers\Models\ShopCampaign;
use App\Modules\ShopOffers\Models\ShopOffer;
use App\Modules\ShopOffers\Support\OfferBook;
use App\Modules\ShopOffers\Support\PromotionSettings;
use App\Modules\ShopOffers\Support\ShopOffers;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use App\Support\Site\ShopCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M21.02 Offers of a seller: lentils at ৳110 a kg, delivery in the district ৳50. Added by hand (batch 18). */
class ShopOfferTest extends TestCase
{
    use RefreshDatabase;
    use ShopOrderTestSetup {
        setUp as setUpShop;
        tearDown as tearDownShop;
    }

    protected function setUp(): void
    {
        $this->setUpShop();
        PromotionSettings::fake();
    }

    protected function tearDown(): void
    {
        PromotionSettings::fake(null);
        $this->travelBack();
        $this->tearDownShop();
    }

    private function day(int $add = 0): string
    {
        return now('Asia/Dhaka')->addDays($add)->toDateString();
    }

    /** @param array<string, mixed> $over */
    private function fields(array $over = []): array
    {
        return array_replace(['name' => 'শীতের অফার', 'kind' => 'percent', 'percent' => '১০', 'off' => '', 'scope' => 'listings', 'listings' => [(string) $this->listing->id],
            'starts_on' => $this->day(), 'ends_on' => $this->day(6), 'shop_campaign_id' => ''], $over);
    }

    /** @param array<string, mixed> $over */
    private function send(array $over = []): TestResponse
    {
        return $this->post(route('panel.shop_offers.store'), $this->fields($over));
    }

    /** @param array<string, mixed> $over */
    private function offer(array $over = []): ShopOffer
    {
        $this->send($over)->assertSessionHasNoErrors()->assertSessionHas('success');

        return ShopOffer::query()->withoutGlobalScope('business')->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    /** What the lists sort by, and the usual price beside it while there is an offer. @return array{0: int, 1: ?int} */
    private function kept(): array
    {
        $v = OnlineListingVariant::query()->withoutGlobalScope('business')->where('online_listing_id', $this->listing->id)->firstOrFail();

        return [$v->price_now_paisa, $v->price_before_paisa];
    }

    private function price(): array
    {
        $this->freshAccess();
        OfferBook::now()->forget();
        $p = ShopCatalog::find($this->listing->slug);

        return [(int) $p['price_paisa'], $p['before_paisa'] ?? null];
    }

    public function test_the_whole_way_from_an_offer_to_the_sale_at_the_lower_price(): void
    {
        $this->get(route('panel.shop_offers.create'))->assertOk()->assertSee('মসুর ডাল');
        $offer = $this->offer(['percent' => '১২.৫']);
        $this->assertSame([1250, 'running', [9625, 11000]], [$offer->percent_bp, $offer->stateNow(), $this->kept()]);
        $this->get(route('panel.shop_offers.index'))->assertOk()->assertSee('শীতের অফার')->assertSee('১২.৫% ছাড়');

        $this->visitor();
        $this->assertSame([9625, 11000], $this->price());
        $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertSee('৳৯৬.২৫')->assertSee('৳১১০')->assertSee('শীতের অফার');
        $this->get(route('shop.offers'))->assertOk()->assertSee('মসুর ডাল');
        $this->add('৪');
        $this->get(route('shop.cart'))->assertOk()->assertSee('৳৩৮৫')->assertSee('শীতের অফার');
        $this->get(route('shop.checkout'))->assertOk();
        $order = $this->place(385 + 50);
        $part = $order->parts()->sole();
        $line = $part->lines->sole();
        $this->assertSame([38500, 43500, 9625, 11000, (string) $offer->id, 0], [(int) $part->items_paisa, (int) $part->total_paisa, (int) $line->rate_paisa, $line->before_paisa, (string) $line->shop_offer_id, (int) $line->coupon_off_paisa]);
        $this->get(route('shop.order', $order->number))->assertOk()->assertSee(__('coupon.order.offer', ['amount' => '৳৫৫.০০']));

        // The offer is stopped: the order keeps its price, a new one doesn't get it.
        $this->asSeller();
        $this->post(route('panel.shop_offers.stop', $offer))->assertSessionHas('success');
        $this->assertSame([11000, null], $this->kept());
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);
        $part = SellerOrders::delivered($this->business, SellerOrders::handOver($this->business, $part, ['carrier_kind' => 'own'], $this->ownerId), $this->cash, $this->ownerId);
        $this->assertSame(38500, (int) $part->sale->total_paisa);
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee('অফারে');
        $this->get(route('panel.shop_offers.index', ['status' => 'stopped']))->assertOk()->assertSee('শীতের অফার');
        $this->visitor();
        $this->assertSame([11000, null], $this->price());
        $this->get(route('shop.offers'))->assertOk()->assertDontSee('মসুর ডাল')->assertSee(__('shop_offer.site.none'));
    }

    public function test_it_counts_only_on_its_days_and_the_lists_follow_by_themselves(): void
    {
        $offer = $this->offer(['starts_on' => $this->day(1), 'ends_on' => $this->day(2), 'kind' => 'amount', 'off' => '১০', 'percent' => '']);
        $this->assertSame(['waiting', [11000, null], [11000, null]], [$offer->stateNow(), $this->kept(), $this->price()]);
        $this->assertSame(['begun' => 0, 'over' => 0], ShopOffers::run());

        $this->travel(1)->days();
        // The price itself needs no job; the kept one, for order and filters, follows it.
        $this->assertSame([[10000, 11000], [11000, null]], [$this->price(), $this->kept()]);
        $this->assertSame(['begun' => 1, 'over' => 0], ShopOffers::run());
        $this->assertSame([10000, 11000], $this->kept());
        $this->assertSame(['begun' => 0, 'over' => 0], ShopOffers::run());

        $this->travel(2)->days();
        $this->assertSame([11000, null], $this->price());
        $this->assertSame(1, ShopOffers::run()['over']);
        $this->assertSame([11000, null], $this->kept());
    }

    public function test_the_lower_of_wholesale_price_and_offer_counts_never_both(): void
    {
        $listing = $this->makeListing($this->makeItem('মুগ ডাল'), [], ['tiers' => [['min_qty' => '10', 'price' => '90']]]);
        $this->offer(['listings' => [(string) $listing->id], 'percent' => '10']);
        $this->visitor();
        $this->add('5', $listing);
        $this->get(route('shop.cart'))->assertOk()->assertSee('৳৪৯৫');
        $this->post(route('shop.cart.update'), ['slug' => $this->bagKey($listing), 'qty' => '10']);
        // 10 kg: wholesale ৳90 beats ৳99.
        $this->get(route('shop.cart'))->assertOk()->assertSee('৳৯০০')->assertDontSee('৳৮১০');
    }

    public function test_two_offers_give_the_lower_price_once(): void
    {
        $this->offer();
        $this->offer(['name' => 'সব পণ্য', 'scope' => 'all', 'listings' => [], 'percent' => '20']);
        $this->assertSame([8800, 11000], $this->price());
        // A product added later is in the offer on everything.
        $new = $this->makeListing($this->makeItem('ছোলা'));
        $this->assertSame(8800, (int) ShopCatalog::find($new->slug)['price_paisa']);
    }

    public function test_a_wrong_offer_is_turned_away(): void
    {
        foreach ([
            [['percent' => '71'], 'percent'], [['percent' => '০'], 'percent'], [['percent' => ''], 'percent'], [['kind' => 'amount', 'off' => '110'], 'off'], [['kind' => 'amount', 'off' => '80'], 'off'],
            [['listings' => []], 'listings'], [['listings' => ['0190a000-0000-7000-8000-000000000000']], 'listings'], [['starts_on' => $this->day(-1)], 'starts_on'], [['ends_on' => $this->day(-1)], 'ends_on'],
            [['ends_on' => $this->day(90)], 'ends_on'], [['name' => ''], 'name'],
        ] as [$over, $field]) {
            $this->send($over)->assertSessionHasErrors($field);
        }

        $this->assertSame(0, ShopOffer::query()->count());
        PromotionSettings::fake(['max_offers' => 1]);
        $this->offer(['ends_on' => $this->day(89)]);
        $this->send()->assertSessionHasErrors();
        PromotionSettings::fake(['offers_on' => false]);
        $this->assertSame([11000, null], $this->price());
        $this->send()->assertSessionHasErrors();
    }

    public function test_a_running_offer_changes_only_its_name_and_last_day(): void
    {
        $offer = $this->offer();
        $this->put(route('panel.shop_offers.update', $offer), $this->fields(['name' => 'নতুন নাম', 'percent' => '50', 'ends_on' => $this->day(10)]))->assertSessionHasNoErrors();
        $offer->refresh();
        $this->assertSame(['নতুন নাম', 1000, $this->day(10)], [$offer->name, $offer->percent_bp, $offer->ends_on->format('Y-m-d')]);
        $this->assertSame([9900, 11000], $this->price());
    }

    public function test_a_member_gives_no_more_than_the_owner_allows_the_role(): void
    {
        $this->business->forceFill(['settings' => ['discount_limits' => ['manager' => 15, 'data_entry' => 0]] + ($this->business->settings ?? [])])->save();
        $this->signInStaff($this->business, 'manager');
        $this->send(['percent' => '20'])->assertSessionHasErrors('percent');
        $this->send(['kind' => 'amount', 'off' => '16.51'])->assertSessionHasErrors('off');
        $this->offer(['percent' => '15']);

        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.shop_offers.index'))->assertOk();
        $this->send()->assertForbidden();
        $this->signInStaff($this->business, 'viewer');
        $this->send()->assertForbidden();
    }

    public function test_another_shop_cannot_touch_it(): void
    {
        $offer = $this->offer();
        $this->seller();
        $this->get(route('panel.shop_offers.edit', $offer))->assertNotFound();
        $this->post(route('panel.shop_offers.stop', $offer))->assertNotFound();
        $this->send()->assertSessionHasErrors('listings');
        $this->assertSame('running', $offer->refresh()->stateNow());
    }

    public function test_a_fair_asks_its_least_and_its_days(): void
    {
        $fair = new ShopCampaign;
        $fair->forceFill(['title_bn' => 'বৈশাখী মেলা', 'title_en' => 'Boishakhi fair', 'starts_on' => $this->day(), 'ends_on' => $this->day(5), 'min_percent' => 10, 'is_active' => true])->save();
        $this->get(route('panel.shop_offers.index'))->assertOk()->assertSee('বৈশাখী মেলা');
        $in = ['shop_campaign_id' => (string) $fair->id, 'ends_on' => $this->day(5)];
        $this->send($in + ['percent' => '9.5'])->assertSessionHasErrors('percent');
        $this->send(['ends_on' => $this->day(6)] + $in)->assertSessionHasErrors('ends_on');
        $this->offer($in);

        $this->visitor();
        $this->get(route('shop.offers', ['fair' => (string) $fair->id]))->assertOk()->assertSee('বৈশাখী মেলা')->assertSee('মসুর ডাল');
        $this->withSession(['locale' => 'en'])->get(route('shop.offers'))->assertOk();
    }

    public function test_the_admin_stops_a_wrong_one_with_a_reason_and_sets_the_rules(): void
    {
        $offer = $this->offer();
        $this->signInAdmin();
        $this->get(route('admin.promotions.index'))->assertOk()->assertSee('শীতের অফার');
        $this->post(route('admin.promotions.offer.stop', $offer), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('admin.promotions.offer.stop', $offer), ['reason' => 'আগের দাম ঠিক নয়'])->assertSessionHasNoErrors();
        $this->assertSame([['stopped', 'admin'], [11000, null]], [[$offer->refresh()->stateNow(), $offer->stopped_side], $this->kept()]);
        $this->asSeller();
        $this->get(route('panel.shop_offers.index', ['status' => 'stopped']))->assertOk()->assertSee('আগের দাম ঠিক নয়');

        $this->signInAdmin();
        $this->get(route('admin.promotions.settings'))->assertOk();
        $this->put(route('admin.promotions.settings.save'), ['max_percent' => '৫০', 'max_days' => '৩০', 'max_offers' => '5', 'max_coupons' => '5', 'uses_per_buyer' => '2', 'offers_on' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([50, 30, true, false, false], [(int) PromotionSettings::get('max_percent'), (int) PromotionSettings::get('max_days'), (bool) PromotionSettings::get('offers_on'), (bool) PromotionSettings::get('coupons_on'), (bool) PromotionSettings::get('platform_coupons_on')]);
        $this->put(route('admin.promotions.settings.save'), ['max_percent' => '৯৬'])->assertSessionHasErrors('max_percent');
        $this->signInAdmin(['support']);
        $this->post(route('admin.promotions.offer.stop', $offer), ['reason' => 'কারণ আছে'])->assertForbidden();
    }

    public function test_the_shop_lists_go_by_the_lower_price(): void
    {
        $this->makeListing($this->makeItem('ছোলা'), [], ['price' => '100']);
        $this->offer(['percent' => '20']);
        $this->visitor();
        $this->get(route('shop.products', ['sort' => 'price_low']))->assertOk()->assertSeeInOrder(['মসুর ডাল', 'ছোলা'])->assertSee('২০%');
        $this->assertSame(1, OfferBook::narrow(OnlineListing::query()->withoutGlobalScope('business'))->count());
    }
}
