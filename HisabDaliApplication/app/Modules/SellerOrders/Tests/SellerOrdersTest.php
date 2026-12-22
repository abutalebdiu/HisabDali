<?php

namespace App\Modules\SellerOrders\Tests;

use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Notifications\Models\Notification;
use App\Modules\OnlineStock\Models\StockOnWay;
use App\Modules\OnlineStock\Models\StockReservation;
use App\Modules\OnlineStock\Support\OnlineStock;
use App\Modules\OnlineStock\Support\Reservations;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\DeliveryRules;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Stock\Support\StockService;
use App\Modules\Vat\Models\VatRate;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M15.08 An order from placing to the buyer's hands: 100 kg of lentils at ৳110, delivery in the district ৳50. Added by hand (batch 12). */
class SellerOrdersTest extends TestCase
{
    use RefreshDatabase;
    use SellerOrderTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSeller();
        DeliveryRules::save($this->business, ['sends' => true, 'widest_scope' => 'country', 'ready_hours' => 12, 'pickup' => true, 'pickup_place' => 'কলেজ রোড, সাভার'], $this->ownerId);
    }

    /** @return array{0: int, 1: int} on hand and reserved, kg */
    private function stock(): array
    {
        $n = OnlineStock::of($this->business, (string) $this->item->id, (string) $this->store->id);

        return [intdiv($n['on_hand'], 1000), intdiv($n['reserved'], 1000)];
    }

    private function refused(callable $do): SellerOrderException
    {
        try {
            $do();
        } catch (SellerOrderException $e) {
            // Every reason has its words.
            $this->assertStringNotContainsString('seller_order.', $e->userMessage());

            return $e;
        }

        $this->fail('Nothing was refused.');
    }

    private function step(SellerOrder $order, string $route, array $data = []): TestResponse
    {
        return $this->post(route('panel.seller_orders.'.$route, $order), $data);
    }

    // ------------------------------------------------------------- placing

    public function test_an_order_copies_the_prices_and_keeps_the_goods(): void
    {
        $order = $this->order(5);

        $this->assertMatchesRegularExpression('/^SO-\d{2}-000001$/', $order->number);
        $this->assertSame(['new', 55000, 5000, 60000, 'district', '+8801712345678'], [$order->state, $order->items_paisa, $order->delivery_paisa, $order->total_paisa, $order->tier, $order->buyer_mobile]);
        $line = $order->lines->sole();
        $this->assertSame(['মসুর ডাল', '5.000', '5.000', 11000, 55000], [$line->name, $line->qty, $line->qty_base, $line->rate_paisa, $line->amount_paisa]);
        $this->assertSame([100, 5], $this->stock());
        $kept = StockReservation::query()->sole();
        $this->assertSame([StockReservation::CONFIRMED, null, $order->number], [$kept->status, $kept->expires_at, $kept->source_label]);
        $this->assertSame(['placed'], $order->steps->pluck('action')->all());

        // A new price does not touch the order; the next number follows.
        $this->listing->variants()->update(['price_paisa' => 20000]);
        $this->assertSame(55000, $order->refresh()->items_paisa);
        $this->assertStringEndsWith('-000002', $this->order(1)->number);
    }

    public function test_it_works_with_no_business_open_as_for_a_buyer(): void
    {
        auth()->logout();
        session()->forget(CurrentBusiness::SESSION_KEY);
        $this->freshAccess();

        $order = $this->order(2);
        $this->assertSame($order->id, SellerOrders::track($order->number, '+8801712345678')->first()?->id);
    }

    public function test_the_same_checkout_sent_twice_is_one_order(): void
    {
        $data = $this->data(5);
        $first = SellerOrders::place($this->business, $data);
        $this->assertSame($first->id, SellerOrders::place($this->business, $data)->id);
        $this->assertSame([100, 5], $this->stock());
    }

    public function test_a_wanted_order_is_checked_line_by_line(): void
    {
        $this->listing->variants()->update(['min_order' => 2, 'order_step' => 2, 'max_order' => 20]);
        foreach ([[1, 'qty_min'], [5, 'qty_step'], [22, 'qty_max']] as [$kg, $reason]) {
            $e = $this->refused(fn () => $this->order($kg));
            $this->assertSame([$reason, 'lines.0'], [$e->reason, $e->field]);
        }

        $this->listing->variants()->update(['min_order' => 1, 'order_step' => 1, 'max_order' => null]);
        $this->assertSame(SellerOrderException::STOCK, $this->refused(fn () => $this->order(101))->reason);
        $this->assertSame(SellerOrderException::STOCK, $this->refused(fn () => $this->order(1, ['lines' => [$this->line(60), $this->line(60)]]))->reason);
        $this->assertSame(SellerOrderException::TOTAL_CHANGED, $this->refused(fn () => $this->order(1, ['expected_total_paisa' => 1]))->reason);
        $this->assertSame('payment_method', $this->refused(fn () => $this->order(1, ['payment_method' => 'gold']))->reason);
        $this->assertSame('buyer_mobile', $this->refused(fn () => $this->order(1, ['buyer' => ['name' => 'ক', 'mobile' => '12']]))->reason);
        $this->assertSame('buyer_place', $this->refused(fn () => $this->order(1, ['buyer' => ['name' => 'করিম', 'mobile' => '01712345678']]))->reason);
        $this->assertSame('not_on_sale', $this->refused(fn () => $this->order(1, ['lines' => [['variant_id' => 'x', 'qty' => 1000]]]))->reason);

        $this->listing->forceFill(['status' => OnlineListing::PAUSED])->save();
        $this->assertSame('not_on_sale', $this->refused(fn () => $this->order(1))->reason);
        $this->assertSame(0, SellerOrder::query()->count());
        $this->assertSame([100, 0], $this->stock());
    }

    public function test_a_place_the_seller_does_not_reach_is_refused_but_pickup_works(): void
    {
        $this->listing->forceFill(['sale_scope' => 'district'])->save();
        $far = ['buyer' => ['name' => 'করিম', 'mobile' => '01712345678', 'district' => 'sylhet', 'address' => 'আম্বরখানা']];
        $e = $this->refused(fn () => $this->order(1, $far));
        $this->assertSame(['no_delivery', 'method'], [$e->reason, $e->field]);

        $order = $this->order(1, $far + ['method' => 'pickup']);
        $this->assertSame([0, 11000, 'কলেজ রোড, সাভার'], [$order->delivery_paisa, $order->total_paisa, $order->pickup_info['place']]);
    }

    public function test_the_people_who_see_orders_are_told_at_once(): void
    {
        $this->order(1);
        $this->assertSame(1, Notification::query()->withoutGlobalScopes()->where('user_id', $this->ownerId)->where('type', 'order.new')->where('channel', 'in_app')->count());
    }

    // --------------------------------------------------------------- steps

    public function test_delivery_from_accepting_to_the_courier(): void
    {
        $order = $this->order(5);
        $this->get(route('panel.seller_orders.index'))->assertOk()->assertSee($order->number)->assertDontSee('01712345678')->assertDontSee('০১৭১২৩৪৫৬৭৮');
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee(__('seller_order.accept'))->assertSee('০১৭১২৩৪৫৬৭৮');
        $this->get(route('panel.seller_orders.slip', $order))->assertNotFound();

        $this->step($order, 'accept')->assertSessionHas('success');
        $this->assertEqualsWithDelta(now()->addHours(12)->timestamp, $order->refresh()->ready_by->timestamp, 5);
        $this->step($order, 'pack')->assertSessionHas('success');
        $this->get(route('panel.seller_orders.slip', $order))->assertOk()->assertSee('বাসা ৫, কলেজ রোড');

        $this->step($order, 'hand_over', ['carrier_kind' => 'courier'])->assertSessionHasErrors('carrier_name');
        $this->step($order, 'picked_up', ['account_id' => (string) array_key_first(MoneyAccounts::options())])->assertSessionHas('error');
        $this->step($order, 'hand_over', ['carrier_kind' => 'courier', 'carrier_name' => 'সুন্দরবন', 'carrier_mobile' => '০১৮১২৩৪৫৬৭৮', 'tracking_no' => 'SB-99'])->assertSessionHas('success');

        $order->refresh();
        $this->assertSame([SellerOrder::HANDED_OVER, '+8801812345678', 'SB-99', null], [$order->state, $order->carrier_mobile, $order->tracking_no, $order->sale_voucher_id]);
        $this->assertSame([95, 0], $this->stock());
        $this->assertSame(1, StockOnWay::query()->where('source_id', $order->id)->where('status', StockOnWay::ON_WAY)->count());
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'sale')->count());
        // Sold only once the buyer has it (batch 13).
        $this->assertSame(0, $this->listing->refresh()->sold_count);
        $this->assertSame(['placed', 'accepted', 'packed', 'handed_over'], $order->steps->pluck('action')->all());
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee('SB-99');
    }

    public function test_pickup_writes_an_ordinary_sale(): void
    {
        $order = $this->order(5, ['method' => 'pickup']);
        SellerOrders::accept($this->business, $order, $this->ownerId);
        SellerOrders::pack($this->business, $order, $this->ownerId);
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee(__('seller_order.picked_up'));

        $this->step($order, 'picked_up', ['account_id' => 'x'])->assertSessionHasErrors('account_id');
        $account = (string) array_key_first(MoneyAccounts::options());
        $this->step($order, 'picked_up', ['account_id' => $account])->assertSessionHasNoErrors()->assertSessionHas('success');

        $order->refresh();
        $sale = $order->sale;
        $this->assertSame([SellerOrder::PICKED_UP, 55000, $order->number], [$order->state, (int) $sale->total_paisa, $sale->meta['seller_order']['number']]);
        $this->assertSame([95, 0], $this->stock());
        $this->assertSame(StockReservation::FULFILLED, StockReservation::query()->sole()->status);
        $this->assertSame(1, $this->listing->refresh()->sold_count);
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee($sale->number);

        // Once more: nothing happens twice.
        $this->step($order, 'picked_up', ['account_id' => $account])->assertSessionHas('error');
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'sale')->count());
    }

    public function test_refusing_and_cancelling_give_the_goods_back_with_a_reason(): void
    {
        $order = $this->order(5);
        $this->step($order, 'refuse', ['reason' => ''])->assertSessionHasErrors('reason');
        $this->step($order, 'cancel', ['reason' => 'পণ্য নেই'])->assertSessionHas('error');
        $this->step($order, 'refuse', ['reason' => 'পণ্য নেই'])->assertSessionHas('success');
        $this->assertSame([SellerOrder::REFUSED, 'পণ্য নেই', 'seller'], [$order->refresh()->state, $order->close_reason, $order->closed_by]);
        $this->assertSame([100, 0], $this->stock());
        $this->step($order, 'accept')->assertSessionHas('error');
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertDontSee('০১৭১২৩৪৫৬৭৮');

        $second = $this->order(3);
        SellerOrders::accept($this->business, $second, $this->ownerId);
        SellerOrders::pack($this->business, $second, $this->ownerId);
        $this->step($second, 'cancel', ['reason' => 'প্যাকেট ভিজে গেছে'])->assertSessionHas('success');
        $this->assertSame([SellerOrder::CANCELLED, [100, 0]], [$second->refresh()->state, $this->stock()]);

        // The buyer changes their mind: M17 calls this.
        $third = SellerOrders::cancel($this->business, $this->order(1), 'আর লাগবে না', null, 'buyer');
        $this->assertSame([SellerOrder::CANCELLED, 'buyer'], [$third->state, $third->closed_by]);
        $this->assertSame(1, Notification::query()->withoutGlobalScopes()->where('user_id', $this->ownerId)->where('type', 'order.buyer_cancelled')->where('channel', 'in_app')->count());
    }

    public function test_goods_let_go_by_hand_stop_the_order_until_they_are_kept_again(): void
    {
        $order = $this->order(5);
        Reservations::releaseOne($this->business, StockReservation::query()->sole(), 'ভুল করে', $this->ownerId);
        $this->assertSame([100, 0], $this->stock());

        $this->assertSame(SellerOrderException::LET_GO, $this->refused(fn () => SellerOrders::accept($this->business, $order, $this->ownerId))->reason);
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee(__('seller_order.let_go_title'));

        $this->step($order, 'keep_again')->assertSessionHas('success');
        $this->assertSame([100, 5], $this->stock());
        $this->assertSame(SellerOrder::ACCEPTED, SellerOrders::accept($this->business, $order, $this->ownerId)->state);
    }

    public function test_a_short_shop_is_shown_on_the_order(): void
    {
        $order = $this->order(50);
        // The shop sold 70 kg without internet: such a bill always goes through.
        StockService::move($this->business, [['item' => $this->item, 'store' => $this->store, 'type' => 'sale_out', 'qty_base' => 70000]],
            ['type' => 'test', 'id' => (string) Str::uuid()], now('Asia/Dhaka')->toDateString(), channel: Posting::SYNC, userId: $this->ownerId);
        $this->assertTrue(StockReservation::query()->sole()->isShort());
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee(__('seller_order.short_title'));
    }

    public function test_two_products_with_wholesale_steps_and_search(): void
    {
        $rice = $this->makeListing($this->makeItem('চিনিগুঁড়া চাল'), [], ['tiers' => [['min_qty' => '10', 'price' => '100']]]);
        $order = $this->order(1, ['lines' => [$this->line(2), $this->line(10, $rice)]]);
        $this->assertSame([22000 + 100000, 2], [$order->items_paisa, $order->lines->count()]);

        foreach (['চিনিগুঁড়া', $order->number, 'করিম', '০১৭১২৩৪৫৬৭৮'] as $term) {
            $this->assertSame(1, SellerOrder::query()->search($term)->count(), $term);
        }
        $this->assertSame(0, SellerOrder::query()->search('নেই এমন')->count());

        // The seller takes a size row off later: the order keeps its line.
        $rice->variants()->first()->delete();
        $this->assertSame('চিনিগুঁড়া চাল', $order->refresh()->lines->last()->title());
        ListingRefresh::listing($this->business, $rice->refresh());
    }

    /** 15% VAT, inside the prices or on top of them. */
    private function vat(bool $inside): void
    {
        $rate = VatRate::query()->first() ?? VatRate::create(['name' => 'সাধারণ ১৫%', 'kind' => 'standard', 'percent' => 15, 'active' => true]);
        $this->business->forceFill(['settings' => array_replace((array) $this->business->settings, ['vat' => [
            'enabled' => true, 'registration' => 'registered', 'prices_include_vat' => $inside, 'purchase_vat' => true, 'default_rate_id' => (string) $rate->id,
        ]])])->save();
    }

    public function test_vat_on_top_is_in_the_order_and_a_vat_changed_later_stops_the_pickup(): void
    {
        $this->vat(false);
        $order = $this->order(5, ['method' => 'pickup']);
        $this->assertSame([55000, 8250, 63250], [$order->items_paisa, $order->vat_paisa, $order->total_paisa]);
        SellerOrders::accept($this->business, $order, $this->ownerId);
        SellerOrders::pack($this->business, $order, $this->ownerId);
        $account = (string) array_key_first(MoneyAccounts::options());

        VatRate::query()->update(['percent' => 5]);
        $this->assertSame('sale_differs', $this->refused(fn () => SellerOrders::pickedUp($this->business, $order, $account, $this->ownerId))->reason);
        $this->assertSame([100, 5], $this->stock());

        VatRate::query()->update(['percent' => 15]);
        $this->assertSame(63250, (int) SellerOrders::pickedUp($this->business, $order, $account, $this->ownerId)->sale->total_paisa);

        $this->vat(true);
        $this->assertSame([0, 55000], array_values(array_intersect_key($this->order(5, ['method' => 'pickup'])->getAttributes(), ['vat_paisa' => 1, 'total_paisa' => 1])));
    }

    public function test_the_pages_open_in_english_too(): void
    {
        $order = $this->order(1);
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $this->get(route('panel.seller_orders.show', $order))->assertOk();
        $this->get(route('panel.seller_orders.index', ['status' => 'all', 'q' => 'করিম']))->assertOk()->assertSee($order->number);
        $this->get(route('panel.seller_delivery.edit'))->assertOk();
    }

    // ------------------------------------------------------ who sees what

    public function test_keys_and_another_business(): void
    {
        $order = $this->order(1);
        $this->signInStaff($this->business, 'data_entry');
        $this->step($order, 'accept')->assertSessionHas('success');
        $this->step($order, 'cancel', ['reason' => 'ইচ্ছা নেই'])->assertForbidden();

        $this->seller();
        $this->get(route('panel.seller_orders.show', $order))->assertNotFound();
        $this->get(route('panel.seller_orders.index'))->assertOk()->assertDontSee($order->number);
        $this->step($order, 'pack')->assertNotFound();
        $this->assertSame(SellerOrder::ACCEPTED, SellerOrder::query()->withoutGlobalScope('business')->find($order->id)->state);
    }

    public function test_a_buyer_finds_the_order_only_with_number_and_mobile(): void
    {
        $order = $this->order(1);
        $this->get(route('shop.order_status'))->assertOk();
        $ask = fn (string $number, string $mobile) => $this->post(route('shop.order_status.show'), ['number' => $number, 'mobile' => $mobile]);

        $bangla = strtr(strtolower($order->number), ['0' => '০', '1' => '১', '2' => '২', '6' => '৬']);
        $ask($bangla, '০১৭১২-৩৪৫৬৭৮')->assertOk()->assertSee($order->number)->assertSee(__('seller_order.public.state.new'))->assertDontSee('বাসা ৫, কলেজ রোড');
        $ask($order->number, '01812345678')->assertNotFound()->assertSee(__('seller_order.public.not_found'));
        $ask('SO-26-999999', '01712345678')->assertNotFound()->assertSee(__('seller_order.public.not_found'));
        $ask($order->number, '123')->assertSessionHasErrors('mobile');

        for ($i = 0; $i < 10; $i++) {
            $last = $ask($order->number, '01812345678');
        }
        $last->assertTooManyRequests();
    }
}
