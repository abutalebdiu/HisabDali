<?php

namespace App\Modules\ShopOrders\Tests;

use App\Models\Voucher;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\Notifications\Models\Notification;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\Receivables\Support\DuesBook;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\OrderDeadlines;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Modules\Vat\Models\VatRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M17.03, M17.04, M17.07 What happens after an order is placed: called off, not taken, paid later, sent back, late. Added by hand (batch 13). */
class ShopOrderAfterTest extends TestCase
{
    use RefreshDatabase;
    use ShopOrderTestSetup;

    private function told(string $userId, string $type): int
    {
        return Notification::query()->withoutGlobalScopes()->where('user_id', $userId)->where('type', $type)->where('channel', 'in_app')->count();
    }

    /** What the seller's cash account holds now, paisa. */
    private function inCash(): int
    {
        return (int) DB::table('ledger_lines')->where('account_id', $this->cash)->selectRaw('coalesce(sum(debit) - sum(credit), 0) as s')->value('s');
    }

    /** What everybody still owes the seller, paisa. */
    private function due(): int
    {
        return (int) array_sum(array_column(DuesBook::rows((string) $this->business->id, now('Asia/Dhaka')->toDateString()), 'net'));
    }

    // --------------------------------------------------------- the buyer

    public function test_the_buyer_calls_an_order_off_until_it_is_sent(): void
    {
        $buyer = $this->asBuyer();
        $this->add('5');
        $order = $this->place(600);
        $part = $order->parts()->sole();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        $this->assertSame(1, $this->told((string) $buyer->id, 'order.for_buyer'));

        $this->post(route('shop.order.cancel', [$order->number, $part->number]), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post(route('shop.order.cancel', [$order->number, $part->number]), ['reason' => 'mind'])->assertSessionHas('status');
        $this->assertSame([SellerOrder::CANCELLED, 'buyer', 'আর লাগবে না', [100, 0]], [$part->refresh()->state, $part->closed_by, $part->close_reason, $this->stock()]);
        $this->assertSame(1, $this->told($this->ownerId, 'order.buyer_cancelled'));
        $this->assertSame('cancelled', $order->refresh()->status());

        $part = $this->sent();
        $number = $part->shopOrder->number;
        $this->post(route('shop.order.cancel', [$number, $part->number]), ['reason' => 'mind'])->assertSessionHasErrors('order');
        $this->post(route('shop.order.got', [$number, $part->number]))->assertSessionHas('status');
        $this->post(route('shop.order.got', [$number, $part->number]))->assertSessionHas('status');
        $this->assertSame(1, $this->told($this->ownerId, 'order.buyer_got'));
        $this->assertSame(SellerOrder::HANDED_OVER, $part->refresh()->state);
    }

    // -------------------------------------------------------- at the door

    public function test_goods_that_came_back_go_into_stock_and_the_spoiled_part_is_a_loss(): void
    {
        $this->visitor();
        $part = $this->sent();
        $line = (string) $part->lines->sole()->id;
        $this->asSeller();
        $this->post(route('panel.seller_orders.came_back', $part), ['kind' => 'away', 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.seller_orders.came_back', $part), ['kind' => 'away', 'reason' => 'ক্রেতা বাসায় ছিলেন না', 'spoiled' => [$line => '২']])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([SellerOrder::CAME_BACK, [98, 0]], [$part->refresh()->state, $this->stock()]);
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'sale')->count());
        $this->post(route('panel.seller_orders.delivered', $part), ['account_id' => 'later'])->assertSessionHas('error');
        $this->get(route('panel.seller_orders.index', ['status' => 'over']))->assertOk()->assertSee($part->number);
    }

    public function test_money_that_comes_later_is_due_on_the_buyers_name_until_then(): void
    {
        $this->visitor();
        $part = $this->sent();
        $this->asSeller();
        $this->post(route('panel.seller_orders.delivered', $part), ['account_id' => 'later'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $part->refresh();
        $this->assertSame([SellerOrder::DELIVERED, SellerOrder::DUE, 60000], [$part->state, $part->payment_state, SellerOrders::leftToPay($this->business, $part)]);
        $this->assertSame('+8801712345678', $part->sale->party->mobile);
        $this->assertSame([0, 60000], [$this->inCash(), $this->due()]);
        $this->get(route('panel.seller_orders.index', ['status' => 'unpaid']))->assertOk()->assertSee($part->number);
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('seller_order.paid_title'));

        $this->post(route('panel.seller_orders.paid', $part), ['account_id' => $this->cash])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([SellerOrder::PAID, 60000, 0], [$part->refresh()->payment_state, (int) $part->payment->total_paisa, SellerOrders::leftToPay($this->business, $part)]);
        $this->assertSame([60000, 0], [$this->inCash(), $this->due()]);
        $this->post(route('panel.seller_orders.paid', $part), ['account_id' => $this->cash])->assertSessionHas('error');
        $this->get(route('panel.seller_orders.index', ['status' => 'unpaid']))->assertOk()->assertViewHas('orders', fn ($orders) => $orders->total() === 0);
    }

    public function test_vat_on_top_is_paid_at_the_door_and_the_delivery_charge_is_income_of_its_own(): void
    {
        $rate = VatRate::query()->first() ?? VatRate::create(['name' => 'সাধারণ ১৫%', 'kind' => 'standard', 'percent' => 15, 'active' => true]);
        $this->business->forceFill(['settings' => array_replace((array) $this->business->settings, ['vat' => [
            'enabled' => true, 'registration' => 'registered', 'prices_include_vat' => false, 'purchase_vat' => true, 'default_rate_id' => (string) $rate->id,
        ]])])->save();
        PublicListings::forget();
        $this->visitor();
        $this->add('5');
        $this->get(route('shop.cart'))->assertOk()->assertSee('৳৮২.৫০');
        $order = $this->place(0, ['total' => 68250]);
        $this->assertSame([55000, 8250, 5000, 68250], [$order->items_paisa, $order->vat_paisa, $order->delivery_paisa, $order->total_paisa]);
        $part = $order->parts()->sole();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);
        SellerOrders::handOver($this->business, $part, ['carrier_kind' => 'own'], $this->ownerId);
        $part = SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId);
        $this->assertSame([63250, 5000], [(int) $part->sale->total_paisa, (int) $part->deliverySale->total_paisa]);

        // All of it is in the cash account now: 550 + 82.50 + 50.
        $this->assertSame(68250, $this->inCash());
    }

    // ------------------------------------------------------------ returns

    public function test_a_return_puts_stock_books_and_money_right(): void
    {
        $this->visitor();
        $part = $this->sent();
        SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId);
        $line = (string) $part->lines->sole()->id;
        $to = route('shop.order.return', [$part->shopOrder->number, $part->number]);

        $this->post($to, ['reason' => 'damaged', 'lines' => [$line => '']])->assertSessionHasErrors('order');
        $this->post($to, ['reason' => 'damaged', 'lines' => [$line => '৬']])->assertSessionHasErrors('order');
        $this->post($to, ['reason' => 'changed', 'lines' => [$line => '1']])->assertSessionHasErrors('order');
        $this->post($to, ['reason' => 'damaged', 'lines' => [$line => '৩'], 'note' => 'বস্তা ছেঁড়া'])->assertSessionHasNoErrors()->assertSessionHas('status');
        $return = OrderReturn::query()->withoutGlobalScope('business')->sole();
        $this->assertSame(1, $this->told($this->ownerId, 'order.return_asked'));
        $this->post($to, ['reason' => 'damaged', 'lines' => [$line => '1']])->assertSessionHasErrors('order');

        $this->asSeller();
        $this->get(route('panel.order_returns.index'))->assertOk()->assertSee($return->number);
        $this->get(route('panel.order_returns.show', $return))->assertOk()->assertSee('বস্তা ছেঁড়া')->assertSee(__('order_return.receive'));
        $this->post(route('panel.order_returns.agree', $return), ['note' => 'আমাদের লোক কাল আসবে'])->assertSessionHas('success');
        $this->post(route('panel.order_returns.receive', $return), ['spoiled' => [$line => '1']])->assertSessionHas('error');
        $this->post(route('panel.order_returns.receive', $return), ['account_id' => $this->cash, 'spoiled' => [$line => '1']])->assertSessionHasNoErrors()->assertSessionHas('success');

        // 3 of 5 kg back, 1 of them spoiled: 95 + 3 - 1. The price goes back, the delivery charge does not.
        $return->refresh();
        $this->assertSame([OrderReturn::DONE, 33000, [97, 0]], [$return->state, $return->refund_paisa, $this->stock()]);
        $this->assertSame([33000, 60000 - 33000, 0], [(int) $return->voucher->total_paisa, $this->inCash(), $this->due()]);
        $this->assertSame('1.000', $return->lines->sole()->spoiled_qty);
        $this->get(route('panel.order_returns.show', $return))->assertOk()->assertSee($return->voucher->number);
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee($return->number);

        // Two kilos can still go back; the buyer sees how it went.
        $this->visitor();
        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertSee(__('shop_order.return_state.done'))->assertSee('আমাদের লোক কাল আসবে');
        $this->post($to, ['reason' => 'wrong', 'lines' => [$line => '3']])->assertSessionHasErrors('order');
        $this->post($to, ['reason' => 'wrong', 'lines' => [$line => '2']])->assertSessionHasNoErrors();
        $this->post(route('shop.order.return.withdraw', [$part->shopOrder->number, $part->number]))->assertSessionHas('status');
        $this->assertSame(OrderReturn::WITHDRAWN, OrderReturns::of($part)->first()->state);
    }

    public function test_a_return_of_an_order_not_paid_yet_is_taken_off_what_is_due(): void
    {
        $this->visitor();
        $part = $this->sent();
        SellerOrders::delivered($this->business, $part, null, $this->ownerId);
        $line = (string) $part->lines->sole()->id;
        $return = OrderReturns::ask($part, [$line => 2000], 'wrong', null, null);
        $done = OrderReturns::receive($this->business, $return, null, [], $this->ownerId);
        $this->assertSame([0, [97, 0], 38000], [$done->refund_paisa, $this->stock(), SellerOrders::leftToPay($this->business, $part->refresh())]);
        $this->assertSame(38000, (int) SellerOrders::paid($this->business, $part, $this->cash, $this->ownerId)->payment->total_paisa);
        $this->assertSame([38000, 0], [$this->inCash(), $this->due()]);
    }

    public function test_a_refused_return_and_who_may_answer(): void
    {
        $buyer = $this->asBuyer();
        $part = $this->sent();
        SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId);
        $return = OrderReturns::ask($part, [(string) $part->lines->sole()->id => 1000], 'wrong', null, (string) $buyer->id);

        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.order_returns.show', $return))->assertOk();
        $this->post(route('panel.order_returns.refuse', $return), ['reason' => 'ঠিক পণ্যই গেছে'])->assertForbidden();
        $this->seller();
        $this->get(route('panel.order_returns.show', $return))->assertNotFound();

        $this->asSeller();
        $before = $this->told((string) $buyer->id, 'order.for_buyer');
        $this->post(route('panel.order_returns.refuse', $return), ['reason' => 'ঠিক পণ্যই গেছে'])->assertSessionHas('success');
        $this->assertSame($before + 1, $this->told((string) $buyer->id, 'order.for_buyer'));
        $this->post(route('panel.order_returns.receive', $return), ['account_id' => $this->cash])->assertSessionHas('error');
        $this->assertSame([95, 0], $this->stock());
    }

    public function test_the_time_to_send_back_ends(): void
    {
        $this->visitor();
        $part = $this->sent();
        SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId);
        $part->lines()->update(['return_rule' => 'days_3']);
        $open = fn () => array_map(fn ($r) => $r['reasons'], array_values(OrderReturns::open($part->refresh())));
        $this->assertSame([['wrong', 'damaged', 'changed']], $open());
        // The product's own rule is over after 3 days; wrong or damaged goods can go back for 7 (the owner, 30 December 2026).
        $this->travel(4)->days();
        $this->assertSame([['wrong', 'damaged']], $open());
        $this->travel(71)->hours();
        $this->assertSame([['wrong', 'damaged']], $open());
        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertSee(__('order_return.buyer.title'));
        $this->travel(2)->hours();
        $this->assertSame([], $open());
        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertDontSee(__('order_return.buyer.title'));
    }

    // ------------------------------------------------------- time limits

    public function test_an_order_nobody_answers_is_late_and_then_called_off(): void
    {
        $buyer = $this->asBuyer();
        $this->add('5');
        $part = $this->place(600)->parts()->sole();
        $this->assertSame(['late' => 0, 'cancelled' => 0, 'overdue' => 0], OrderDeadlines::run());

        $this->travel(25)->hours();
        $this->assertSame(['late' => 1, 'cancelled' => 0, 'overdue' => 0], OrderDeadlines::run());
        $this->assertSame(['late' => 0, 'cancelled' => 0, 'overdue' => 0], OrderDeadlines::run());
        $this->assertTrue($part->refresh()->isLate());
        $this->assertSame(1, $this->told($this->ownerId, 'order.late'));

        $this->travel(24)->hours();
        $this->assertSame(1, OrderDeadlines::run()['cancelled']);
        $this->assertSame([SellerOrder::CANCELLED, 'system', [100, 0]], [$part->refresh()->state, $part->closed_by, $this->stock()]);
        $this->assertSame([1, 1], [$this->told($this->ownerId, 'order.timed_out'), $this->told((string) $buyer->id, 'order.for_buyer')]);
    }

    public function test_an_order_not_sent_in_time_and_one_that_never_arrives(): void
    {
        $this->visitor();
        $this->add('1');
        $slow = $this->place(160)->parts()->sole();
        SellerOrders::accept($this->business, $slow, $this->ownerId);
        $gone = $this->sent();

        $this->travel(6)->days();
        $done = OrderDeadlines::run();
        $this->assertSame([1, 1], [$done['cancelled'], $done['overdue']]);
        $this->assertSame([SellerOrder::CANCELLED, SellerOrder::HANDED_OVER], [$slow->refresh()->state, $gone->refresh()->state]);
        $this->assertNotNull($gone->overdue_at);
        $this->assertSame(0, OrderDeadlines::run()['overdue']);

        // HisabDali's admins see it, without the buyer's whole mobile or the address.
        $this->signInAdmin(['operations']);
        $this->get(route('admin.shop_orders.index'))->assertOk()->assertSee($gone->number)->assertDontSee($slow->number)->assertDontSee('০১৭১২৩৪৫৬৭৮')->assertDontSee('কলেজ রোড');
        $this->get(route('admin.shop_orders.index', ['status' => 'all', 'q' => $slow->shopOrder->number]))->assertOk()->assertSee($slow->number)->assertDontSee($gone->number);
        $this->signInAdmin(['content']);
        $this->get(route('admin.shop_orders.index'))->assertForbidden();
    }

    public function test_the_admin_can_switch_calling_off_by_itself_off(): void
    {
        ShopRules::fake(['cancel_hours' => 0, 'cancel_unsent' => false]);
        $this->visitor();
        $this->add('1');
        $new = $this->place(160)->parts()->sole();
        $this->add('1');
        $taken = $this->place(160)->parts()->sole();
        SellerOrders::accept($this->business, $taken, $this->ownerId);
        $this->travel(30)->days();
        $this->assertSame(['late' => 2, 'cancelled' => 0, 'overdue' => 0], OrderDeadlines::run());
        $this->assertSame([SellerOrder::NEW, SellerOrder::ACCEPTED], [$new->refresh()->state, $taken->refresh()->state]);
    }

    public function test_the_status_page_knows_the_whole_order_by_its_number(): void
    {
        $this->visitor();
        $this->add('1');
        $order = $this->place(160);
        session()->flush();
        $ask = fn (string $mobile) => $this->post(route('shop.order_status.show'), ['number' => $order->number, 'mobile' => $mobile]);
        $ask('01712345678')->assertOk()->assertSee($order->parts()->value('number'))->assertDontSee('কলেজ রোড, ধামরাই')->assertDontSee('বাসা ৫');
        $ask('01812345678')->assertNotFound();
        $this->assertSame(1, ShopOrder::query()->count());
    }
}
