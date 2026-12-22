<?php

namespace App\Modules\Coupons\Tests;

use App\Models\User;
use App\Modules\Commission\Models\SellerLedgerEntry;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Commission\Tests\CommissionTestSetup;
use App\Modules\Coupons\Models\Coupon;
use App\Modules\Coupons\Models\CouponUse;
use App\Modules\Coupons\Support\CouponCount;
use App\Modules\Coupons\Support\Coupons;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopOffers\Support\PromotionSettings;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Modules\Stock\Support\Num;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M21.01 Coupons on lentils at ৳110 a kg, delivery in the district ৳50. Added by hand (batch 18). */
class CouponTest extends TestCase
{
    use CommissionTestSetup {
        setUp as setUpCommission;
        tearDown as tearDownCommission;
    }
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->setUpCommission();
        PromotionSettings::fake(['platform_coupons_on' => true]);
    }

    protected function tearDown(): void
    {
        PromotionSettings::fake(null);
        $this->tearDownCommission();
    }

    private function day(int $add = 0): string
    {
        return now('Asia/Dhaka')->addDays($add)->toDateString();
    }

    /** @param array<string, mixed> $over */
    private function fields(array $over = []): array
    {
        return array_replace(['code' => 'dal-১০', 'name' => 'ডালের কুপন', 'kind' => 'percent', 'percent' => '১০', 'off' => '', 'max_off' => '', 'min_items' => '', 'scope' => 'all', 'listings' => [], 'category_id' => '',
            'starts_on' => $this->day(), 'ends_on' => $this->day(6), 'max_uses' => '', 'per_buyer' => '১', 'is_public' => '1'], $over);
    }

    /** @param array<string, mixed> $over */
    private function coupon(array $over = []): Coupon
    {
        $this->post(route('panel.coupons.store'), $this->fields($over))->assertSessionHasNoErrors()->assertSessionHas('success');

        return Coupon::query()->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    /** @param array<string, mixed> $over */
    private function own(array $over = []): Coupon
    {
        return Coupons::save(null, null, $over + ['code' => 'HISAB20', 'name' => 'HisabDali', 'kind' => 'percent', 'percent_bp' => 2000, 'off_paisa' => null, 'max_off_paisa' => null, 'min_items_paisa' => 0, 'category_id' => null,
            'starts_on' => $this->day(), 'ends_on' => $this->day(6), 'max_uses' => null, 'per_buyer' => 1, 'first_order' => false, 'is_public' => true, 'scope' => 'all', 'budget_paisa' => 100000], null);
    }

    private function code(string $code): TestResponse
    {
        return $this->post(route('shop.coupon.add'), ['coupon_code' => $code]);
    }

    private function arrive(ShopOrder $order): SellerOrder
    {
        $part = $order->parts()->sole();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);

        return SellerOrders::delivered($this->business, SellerOrders::handOver($this->business, $part, ['carrier_kind' => 'own'], $this->ownerId), $this->cash, $this->ownerId);
    }

    public function test_the_whole_way_from_a_sellers_coupon_to_the_books(): void
    {
        $this->rule('10');
        $this->get(route('panel.coupons.create'))->assertOk();
        $coupon = $this->coupon();
        $this->assertSame(['DAL10', 1000, 1], [$coupon->code, $coupon->percent_bp, $coupon->per_buyer]);
        $this->get(route('panel.coupons.index'))->assertOk()->assertSee('DAL10');

        $this->visitor();
        $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertSee('DAL10');
        $this->add('5');
        $this->get(route('shop.cart'))->assertOk()->assertSee(__('coupon.bag.label'));
        $this->code(' Dal ১০ ')->assertSessionHasNoErrors()->assertRedirect(route('shop.cart'));
        $this->get(route('shop.cart'))->assertOk()->assertSee('৳৪৯৫')->assertSee('− ৳৫৫', false);
        $this->get(route('shop.checkout'))->assertOk()->assertSee('৳৪৯৫');
        $this->post(route('shop.checkout.quote'), ['district' => 'dhaka', 'thana' => 'ধামরাই'])->assertOk()->assertSee('value="54500"', false)->assertSee('DAL10');
        $order = $this->place(545);
        $part = $order->parts()->sole();
        $line = $part->lines->sole();
        $this->assertSame([49500, 54500, 9900, 1100, 'DAL10'], [(int) $part->items_paisa, (int) $order->total_paisa, (int) $line->rate_paisa, (int) $line->coupon_off_paisa, $part->coupon_code]);
        $this->assertSame([CouponUse::KEPT, 5500, []], [($use = CouponUse::query()->sole())->state, $use->off_paisa, CouponCount::codes()]);
        $this->get(route('shop.order', $order->number))->assertOk()->assertSee('DAL10');
        $this->get(route('shop.order.invoice', [$order->number, $part->number]))->assertOk()->assertSee('DAL10');

        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee('DAL10');
        $part = $this->arrive($order);
        // The sale and HisabDali's 10 % are of ৳495, and the seller's own coupon is nobody else's debt.
        $this->assertSame([49500, 4950, 0], [(int) $part->sale->total_paisa, $this->kinds()['commission'], $this->kinds()['coupon'] ?? 0]);
        $this->assertSame([CouponUse::GIVEN, 5500], [$use->refresh()->state, $use->given_paisa]);
        $this->get(route('panel.coupons.index'))->assertOk()->assertSee('৳৫৫');
    }

    public function test_hisabdalis_coupon_is_paid_to_the_seller_and_taken_back_for_a_return(): void
    {
        CommissionSettings::fake(['enabled' => true, 'due_limit' => 0]);
        $this->rule('10');
        $coupon = $this->own();
        $this->visitor();
        $this->add('5');
        $this->code('hisab20')->assertSessionHasNoErrors();
        $part = $this->arrive($this->place(440 + 50));
        $line = (string) $part->lines->sole()->id;
        // ৳440 of the buyer, ৳110 of HisabDali, less ৳44 commission: HisabDali owes ৳66.
        $this->assertSame([44000, -11000, 4400, -6600], [(int) $part->sale->total_paisa, $this->kinds()['coupon'], $this->kinds()['commission'], $this->balance()]);
        $this->asSeller();
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee('HISAB20');

        OrderReturns::receive($this->business, OrderReturns::ask($part, [$line => 2000], 'wrong', null, null), $this->cash, [], $this->ownerId);
        $this->assertSame([4400, CouponUse::query()->sole()->back_paisa], [$this->kinds()['coupon_back'], 4400]);
        OrderReturns::receive($this->business, OrderReturns::ask($part->refresh(), [$line => 3000], 'wrong', null, null), $this->cash, [], $this->ownerId);
        $this->assertSame([11000, 0], [$this->kinds()['coupon_back'], $this->balance()]);
        $this->signInAdmin();
        $this->get(route('admin.coupons.index'))->assertOk()->assertSee('HISAB20');
        $this->assertSame(1, $coupon->uses()->count());
    }

    public function test_fewer_goods_at_the_door_cost_hisabdali_less(): void
    {
        $this->own();
        $this->visitor();
        $this->add('5');
        $this->code('HISAB20');
        $part = $this->place(490)->parts()->sole();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);
        $part = SellerOrders::handOver($this->business, $part, ['carrier_kind' => 'own'], $this->ownerId);
        SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId, ['took' => [(string) $part->lines->sole()->id => 2000]]);
        $this->assertSame([-4400, 4400], [(int) SellerLedgerEntry::query()->where('kind', 'coupon')->sum('amount_paisa'), CouponUse::query()->sole()->given_paisa]);
    }

    public function test_limits_least_and_the_first_order(): void
    {
        $this->coupon(['code' => 'BIG50', 'percent' => '50', 'max_off' => '১০০', 'min_items' => '৫০০']);
        $this->coupon(['code' => 'FIX60', 'kind' => 'amount', 'percent' => '', 'off' => '৬০']);
        $this->coupon(['code' => 'FIRST', 'first_order' => '1', 'per_buyer' => '5']);
        $this->visitor();
        $this->add('4');
        $this->code('BIG50')->assertSessionHasErrors(['coupon_code' => __('coupon.errors.min', ['min' => '৳৫০০.০০', 'more' => '৳৬০.০০'])]);
        $this->code('FIX60')->assertSessionHasNoErrors();
        $this->get(route('shop.cart'))->assertOk()->assertSee('৳৩৮০');
        // One coupon for one shop: the one that takes more off stands, and it is said.
        $this->code('FIRST')->assertSessionHasErrors('coupon_code');
        $this->post(route('shop.coupon.remove'), ['remove_code' => 'FIX60'])->assertRedirect();
        $this->code('FIRST')->assertSessionHasNoErrors();
        $this->place(396 + 50);

        // The same mobile without an account: no first order any more; the checkout says so and asks the total again.
        $this->add('5');
        $this->code('FIRST')->assertSessionHasNoErrors();
        $this->post(route('shop.checkout.store'), $this->form(495 + 50))->assertSessionHasErrors();
        $this->assertSame([1, []], [ShopOrder::query()->count(), CouponCount::codes()]);
        // Capped at ৳100 off ৳550.
        $this->code('BIG50')->assertSessionHasNoErrors();
        $this->place(450 + 50);
    }

    public function test_uses_are_counted_and_a_cancelled_order_gives_its_use_back(): void
    {
        $coupon = $this->coupon(['max_uses' => '1']);
        $buyer = $this->asBuyer();
        $this->add('5');
        $this->code('DAL10')->assertSessionHasNoErrors();
        $part = $this->place(545)->parts()->sole();
        $this->add('5');
        $this->code('DAL10')->assertSessionHasErrors('coupon_code');
        $this->visitor();
        $this->add('5');
        $this->code('DAL10')->assertSessionHasErrors(['coupon_code' => __('coupon.errors.used_up')]);

        SellerOrders::refuse($this->business, $part, 'পণ্য নেই এখন', $this->ownerId);
        $this->assertSame(CouponUse::BACK, $coupon->uses()->sole()->state);
        $this->code('DAL10')->assertSessionHasNoErrors();
        $this->assertNotNull($buyer);
    }

    public function test_the_last_use_goes_to_one_buyer_and_the_other_is_told_before_paying(): void
    {
        $this->coupon(['max_uses' => '1']);
        $this->visitor();
        $this->add('5');
        $this->code('DAL10')->assertSessionHasNoErrors();
        // Another buyer is first.
        SellerOrders::place($this->business, $this->data(1));
        $other = SellerOrder::query()->withoutGlobalScopes()->firstOrFail();
        (new CouponUse)->forceFill(['coupon_id' => Coupon::query()->sole()->id, 'business_id' => $this->business->id, 'seller_order_id' => $other->id, 'mobile' => '+8801711111111', 'paid_by' => 'seller', 'off_paisa' => 1100])->save();
        $this->post(route('shop.checkout.store'), $this->form(545))->assertSessionHasErrors();
        $this->assertSame(0, ShopOrder::query()->count());
        $this->place(600);
    }

    public function test_hisabdalis_limit_of_money_is_never_passed(): void
    {
        $this->own(['budget_paisa' => 15000]);
        $this->visitor();
        $this->add('5');
        $this->code('HISAB20');
        $this->place(490);
        // ৳40 is left of ৳150.
        $this->add('5');
        $this->code('HISAB20')->assertSessionHasNoErrors();
        $this->get(route('shop.cart'))->assertOk()->assertSee('৳৫৬০');
        $this->place(560, ['mobile' => '01812345678']);
        $this->add('5');
        $this->code('HISAB20')->assertSessionHasErrors('coupon_code');
    }

    public function test_an_offer_and_a_coupon_count_after_each_other_and_an_agreed_price_takes_none(): void
    {
        $this->post(route('panel.shop_offers.store'), ['name' => 'অফার', 'kind' => 'percent', 'percent' => '10', 'scope' => 'all', 'starts_on' => $this->day(), 'ends_on' => $this->day()])->assertSessionHasNoErrors();
        $this->coupon();
        $this->visitor();
        $this->add('5');
        $this->code('DAL10');
        // ৳110 less 10 % is ৳99, less 10 % is ৳89.10.
        $line = $this->place(446 + 50, ['total' => 44550 + 5000])->parts()->sole()->lines->sole();
        $this->assertSame([8910, 11000, 990], [(int) $line->rate_paisa, $line->before_paisa, (int) $line->coupon_off_paisa]);
    }

    public function test_a_coupon_is_for_its_own_shop_and_its_own_goods(): void
    {
        $other = $this->makeListing($this->makeItem('মুগ ডাল'));
        $this->coupon(['scope' => 'listings', 'listings' => [(string) $other->id]]);
        $this->visitor();
        $this->add('5');
        $this->code('DAL10')->assertSessionHasErrors(['coupon_code' => __('coupon.errors.nothing_fits')]);
        $this->add('1', $other);
        $this->code('DAL10')->assertSessionHasNoErrors();
        $this->get(route('shop.cart'))->assertOk()->assertSee('৳৬৪৯');
        $this->code('NOTHING')->assertSessionHasErrors(['coupon_code' => __('coupon.errors.unknown')]);
        $this->code("<b>'")->assertSessionHasErrors('coupon_code');
        $this->code('')->assertSessionHasErrors(['coupon_code' => __('coupon.errors.empty')]);
    }

    public function test_a_wrong_coupon_is_turned_away_and_a_used_one_changes_little(): void
    {
        foreach ([[['code' => 'কম১০'], 'code'], [['code' => 'AB'], 'code'], [['percent' => '71'], 'percent'], [['percent' => ''], 'percent'], [['kind' => 'amount'], 'off'], [['scope' => 'listings'], 'listings'],
            [['starts_on' => $this->day(-1)], 'starts_on'], [['ends_on' => $this->day(91)], 'ends_on'], [['per_buyer' => '0'], 'per_buyer']] as [$over, $field]) {
            $this->post(route('panel.coupons.store'), $this->fields($over))->assertSessionHasErrors($field);
        }

        $coupon = $this->coupon();
        $this->post(route('panel.coupons.store'), $this->fields())->assertSessionHasErrors('code');
        $this->put(route('panel.coupons.update', $coupon), $this->fields(['code' => 'OTHER', 'percent' => '60', 'max_uses' => '৯', 'name' => 'নতুন']))->assertSessionHasNoErrors();
        $coupon->refresh();
        $this->assertSame(['DAL10', 1000, 9, 'নতুন'], [$coupon->code, $coupon->percent_bp, $coupon->max_uses, $coupon->name]);
        $this->post(route('panel.coupons.stop', $coupon))->assertSessionHas('success');
        $this->visitor();
        $this->add('5');
        $this->code('DAL10')->assertSessionHasErrors(['coupon_code' => __('coupon.errors.stopped')]);
    }

    public function test_roles_and_other_shops(): void
    {
        $coupon = $this->coupon();
        $this->business->forceFill(['settings' => ['discount_limits' => ['manager' => 15, 'data_entry' => 0]] + ($this->business->settings ?? [])])->save();
        $this->signInStaff($this->business, 'manager');
        $this->post(route('panel.coupons.store'), $this->fields(['code' => 'MORE', 'percent' => '20']))->assertSessionHasErrors('percent');
        $this->post(route('panel.coupons.store'), $this->fields(['code' => 'MORE', 'kind' => 'amount', 'off' => '50', 'min_items' => '100']))->assertSessionHasErrors('off');
        $this->post(route('panel.coupons.store'), $this->fields(['code' => 'MORE', 'kind' => 'amount', 'off' => '50', 'min_items' => '500']))->assertSessionHasNoErrors();
        $this->signInStaff($this->business, 'data_entry');
        $this->post(route('panel.coupons.store'), $this->fields(['code' => 'DATA']))->assertForbidden();
        $this->seller();
        $this->get(route('panel.coupons.edit', $coupon))->assertNotFound();
        $this->post(route('panel.coupons.stop', $coupon))->assertNotFound();
        // The same code in another shop is another coupon.
        $this->post(route('panel.coupons.store'), $this->fields())->assertSessionHasNoErrors();
    }

    public function test_the_admin_opens_hisabdalis_own_only_with_the_switch_and_the_right(): void
    {
        PromotionSettings::fake();
        $in = $this->fields(['code' => 'EID২৭', 'budget' => '৫০০০', 'first_order' => '1']);
        $this->signInAdmin(['finance']);
        $this->get(route('admin.coupons.index'))->assertOk()->assertSee(__('coupon.own_off'));
        $this->post(route('admin.coupons.store'), $in)->assertSessionHasErrors();
        PromotionSettings::fake(['platform_coupons_on' => true]);
        $this->get(route('admin.coupons.create'))->assertOk();
        $this->post(route('admin.coupons.store'), ['budget' => ''] + $in)->assertSessionHasErrors('budget');
        $this->post(route('admin.coupons.store'), $in)->assertSessionHasNoErrors();
        $coupon = Coupon::query()->sole();
        $this->assertSame(['EID27', null, 500000, true], [$coupon->code, $coupon->business_id, $coupon->budget_paisa, $coupon->first_order]);
        $this->withSession(['locale' => 'en'])->get(route('admin.coupons.index'))->assertOk()->assertSee('EID27');
        $this->signInAdmin(['content']);
        $this->post(route('admin.coupons.stop', $coupon))->assertForbidden();
    }

    public function test_two_shops_in_one_order_share_hisabdalis_and_each_keeps_its_own(): void
    {
        $this->own(['kind' => 'amount', 'percent_bp' => null, 'off_paisa' => 10000]);
        [$first, $listing, $firstId, $firstOwner] = [$this->business, $this->listing, $this->ownerId, $this->owner];
        $this->setUpSeller();
        $this->visitor();
        $this->add('5', $listing);
        $this->add('5');
        $this->code('HISAB20')->assertSessionHasNoErrors();
        $order = $this->place(1000 + 100);
        $uses = CouponUse::query()->get();
        $this->assertSame([5000, 5000, 1], [$uses[0]->off_paisa, $uses[1]->off_paisa, \App\Modules\Coupons\Support\CouponUses::count(Coupon::query()->sole())]);
        $this->assertSame([2, 110000], [$order->sellers, (int) $order->total_paisa]);
        $this->assertNotNull([$first, $firstId, $firstOwner]);
    }

    public function test_what_is_spread_never_passes_what_the_coupon_says(): void
    {
        mt_srand(18);

        for ($i = 0; $i < 400; $i++) {
            $lines = [];

            for ($n = mt_rand(1, 5); $n > 0; $n--) {
                [$rate, $qty] = [mt_rand(100, 500000), mt_rand(1, 40) * [1000, 500, 250][mt_rand(0, 2)]];
                $lines[] = ['rate' => $rate, 'qty' => $qty, 'amount' => Num::mulDiv($rate, $qty, 1000)];
            }

            $sum = array_sum(array_column($lines, 'amount'));
            $off = intdiv($sum * mt_rand(1, 70), 100);
            $got = 0;

            foreach (CouponCount::spread($lines, $sum, $off) as $k => $unit) {
                $this->assertTrue($unit >= 0 && $unit < $lines[$k]['rate']);
                $got += $lines[$k]['amount'] - Num::mulDiv($lines[$k]['rate'] - $unit, $lines[$k]['qty'], 1000);
            }

            $this->assertLessThanOrEqual($off, $got);
            // What is left over is under a paisa for one of the smallest line.
            $this->assertLessThanOrEqual((int) ceil(min(array_column($lines, 'qty')) / 1000), $off - $got);
        }
    }

    public function test_an_account_that_goes_leaves_its_use_without_the_person(): void
    {
        $this->coupon();
        $user = $this->asBuyer(User::factory()->create(['district' => null, 'upazila' => null, 'mobile' => '+8801755667788']));
        $this->add('5');
        $this->code('DAL10');
        $this->place(545, ['mobile' => '01755667788']);
        \App\Modules\Coupons\Support\CouponUses::forget((string) $user->getKey());
        $use = CouponUse::query()->sole();
        $this->assertSame([null, null, 5500], [$use->user_id, $use->mobile, $use->off_paisa]);
    }

    public function test_the_pages_in_english(): void
    {
        $coupon = $this->coupon();
        $offer = $this->post(route('panel.shop_offers.store'), ['name' => 'Winter', 'kind' => 'percent', 'percent' => '10', 'scope' => 'all', 'starts_on' => $this->day(), 'ends_on' => $this->day(3)])->assertSessionHasNoErrors();
        $id = \App\Modules\ShopOffers\Models\ShopOffer::query()->value('id');
        $en = fn (string $route, mixed $with = []) => $this->withSession(['locale' => 'en'])->get(route($route, $with))->assertOk();
        foreach (['panel.coupons.index', 'panel.coupons.create', 'panel.shop_offers.index', 'panel.shop_offers.create'] as $route) {
            $en($route)->assertDontSee('coupon.')->assertDontSee('shop_offer.');
        }
        $en('panel.coupons.edit', $coupon)->assertSee('DAL10');
        $en('panel.shop_offers.edit', $id)->assertSee('Winter');
        $this->own();
        $this->signInAdmin();
        foreach (['admin.promotions.index', 'admin.promotions.settings', 'admin.coupons.index', 'admin.coupons.create', 'admin.shop_campaigns.index', 'admin.shop_campaigns.create'] as $route) {
            $en($route)->assertDontSee('shop_offer.');
        }
        $this->visitor();
        $this->add('5');
        $en('shop.cart')->assertSee('Winter');
        $en('shop.checkout');
        $en('shop.offers')->assertSee('মসুর ডাল')->assertDontSee('shop_offer.');
        $this->assertNotNull($offer);
    }
}
