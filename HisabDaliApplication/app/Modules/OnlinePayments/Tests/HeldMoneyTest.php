<?php

namespace App\Modules\OnlinePayments\Tests;

use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Notifications\Models\Notification;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M18.04 The money at the provider: when it may go to the seller, less commission, into their books, and what goes back to the buyer. Added by hand (batch 15). */
class HeldMoneyTest extends TestCase
{
    use OnlinePaymentTestSetup, RefreshDatabase;

    private function sentOn(PaymentHold $hold, array $over = [])
    {
        return $this->post(route('admin.online_payments.release', $hold->id), $over + ['reference' => 'BK-৭৭১', 'sent_on' => now('Asia/Dhaka')->toDateString()]);
    }

    public function test_the_money_goes_to_the_seller_after_the_days_less_commission(): void
    {
        $this->rule('10');
        $this->gateway('test', ['fee_bp' => 150, 'seller_pays_fee' => true]);
        $order = $this->got();
        $hold = $this->hold($order);
        // Goods ৳550: commission ৳55; the company takes 1.5% of ৳600.
        $this->assertSame(['left' => 60000, 'withheld' => 5500, 'fee' => 900, 'net' => 53600], Holds::figures($hold));
        $this->assertSame(['days', 5500], [Holds::whyNot($hold), Holds::covers((string) $this->business->id)]);
        $this->get(route('panel.online_money.index'))->assertOk()->assertSee($order->number)->assertSee('৳৫৩৬')->assertSee(__('online_payment.not_yet.days'));

        $this->asAdmin();
        $this->sentOn($hold)->assertSessionHas('error');
        $this->get(route('admin.online_payments.holds', ['show' => 'held']))->assertOk()->assertSee($order->number);
        $this->travel(3)->days();
        $this->travel(1)->minutes();
        $this->asAdmin();
        $this->get(route('admin.online_payments.holds'))->assertOk()->assertSee($order->number)->assertSee('৳৫৩৬')->assertSee($this->business->name);
        $this->sentOn($hold, ['reference' => ''])->assertSessionHasErrors('reference');
        $this->sentOn($hold, ['sent_on' => now()->addDays(3)->toDateString()])->assertSessionHasErrors('sent_on');
        $this->sentOn($hold)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->sentOn($hold)->assertSessionHas('error');
        $hold = $this->hold($order);
        $this->assertSame([PaymentHold::RELEASED, 53600, 5500, 900], [$hold->state, $hold->released_paisa, $hold->withheld_paisa, $hold->fee_paisa]);
        // The commission is paid with it: the seller owes nothing.
        $this->assertSame([0, -5500], [$this->balance(), $this->kinds()['withheld']]);
        $this->assertSame(1, Notification::query()->withoutGlobalScopes()->where('user_id', $this->ownerId)->where('type', 'order.money_sent')->where('channel', 'in_app')->count());
        $this->get(route('admin.online_payments.holds', ['show' => 'released']))->assertOk()->assertSee($order->number)->assertSee($hold->reference);
        $this->get(route('admin.shop_orders.show', $order->number))->assertOk()->assertSee(__('online_payment.hold_states.released'));

        // Into the seller's own books.
        $this->asSeller();
        $category = (string) array_key_first(CategoryVouchers::pickers('expense')['categories']);
        $this->get(route('panel.online_money.index'))->assertOk()->assertSee(__('online_payment.books.button'));
        $to = route('panel.online_money.write', $hold->id);
        $this->post($to, ['account_id' => 'x'])->assertSessionHasErrors('account_id');
        $this->post($to, ['account_id' => $this->cash])->assertSessionHas('error');
        $this->post($to, ['account_id' => $this->cash, 'category_id' => $category])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([0, 53600, 6400], [$this->inBooks(Holds::ownAccount($this->business)), $this->inBooks($this->cash), $this->inBooks($category)]);
        $this->post($to, ['account_id' => $this->cash, 'category_id' => $category])->assertSessionHas('error');
        $this->get(route('panel.online_money.index'))->assertOk()->assertSee(__('online_payment.books.written'));
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee(__('seller_dues.kinds.withheld'));
    }

    public function test_commission_that_will_be_kept_out_of_held_money_is_no_debt(): void
    {
        $this->rule('10');
        \App\Modules\Commission\Support\CommissionSettings::fake(['enabled' => true, 'due_limit' => 50, 'limit_days' => 0]);
        $this->got();
        $this->assertSame([5500, null], [$this->balance(), $this->account()->over_since]);
        SellerLedger::adjust($this->business, 5100, 'আলাদা বাকি', null);
        $this->assertNotNull($this->account()->over_since);
    }

    public function test_a_return_or_a_complaint_stops_it(): void
    {
        $order = $this->got();
        $line = (string) $order->lines()->sole()->id;
        $this->visitor();
        $this->withSession(['shop_orders' => [$order->shopOrder->number]]);
        $this->post(route('shop.order.return', [$order->shopOrder->number, $order->number]), ['reason' => 'damaged', 'lines' => [$line => '২']])->assertSessionHasNoErrors();
        $this->travel(4)->days();
        $this->assertSame('return', Holds::whyNot($this->hold($order)));

        // The goods come back: the company pays the buyer, the seller's cash is not touched.
        $this->asSeller();
        $return = OrderReturn::query()->sole();
        $this->post(route('panel.order_returns.agree', $return))->assertSessionHas('success');
        $this->get(route('panel.order_returns.show', $return))->assertOk()->assertSee(__('online_payment.seller.return'))->assertDontSee('name="account_id"', false);
        $this->post(route('panel.order_returns.receive', $return), [])->assertSessionHasNoErrors()->assertSessionHas('success');
        $refund = PaymentRefund::query()->sole();
        $this->assertSame(['returned', 22000, 38000, 0, 38000], [$refund->reason, $refund->amount_paisa, $this->hold($order)->left(), $this->inBooks($this->cash), $this->inBooks(Holds::ownAccount($this->business))]);
        $this->assertNull(Holds::whyNot($this->hold($order)));

        $complaint = Complaints::openForOrder($order->fresh(), 'less', 'ওজনে আধা কেজি কম', [], null);
        $this->assertSame('complaint', Holds::whyNot($this->hold($order)));
        $this->asAdmin();
        $this->sentOn($this->hold($order))->assertSessionHas('error');
        $this->assertTrue($complaint->isOpen());
    }

    public function test_goods_that_came_back_and_an_order_the_seller_refused_are_paid_back_in_full(): void
    {
        $order = $this->paidOrder();
        $this->asSeller();
        $this->post(route('panel.seller_orders.refuse', $order), ['reason' => 'পণ্য শেষ হয়ে গেছে'])->assertSessionHas('success');
        $this->assertSame([SellerOrder::REFUSED, 'called_off', PaymentHold::CLOSED], [$order->refresh()->state, PaymentRefund::query()->sole()->reason, $this->hold($order)->state]);
        PaymentRefund::query()->delete();

        $order = $this->paidOrder();
        SellerOrders::accept($this->business, $order, $this->ownerId);
        SellerOrders::pack($this->business, $order, $this->ownerId);
        SellerOrders::handOver($this->business, $order, ['carrier_kind' => 'own'], $this->ownerId);
        $this->asSeller();
        $this->post(route('panel.seller_orders.came_back', $order), ['kind' => array_key_first(__('seller_order.came_back_kinds')), 'reason' => 'বাসায় কেউ ছিল না'])->assertSessionHasNoErrors();
        $refund = PaymentRefund::query()->sole();
        $this->assertSame(['came_back', 60000, [100, 0]], [$refund->reason, $refund->amount_paisa, $this->stock()]);

        // An admin writes that it was paid back; the buyer's page says so.
        $this->asAdmin();
        $this->get(route('admin.online_payments.refunds'))->assertOk()->assertSee($refund->payment->number)->assertSee('৳৬০০');
        $to = route('admin.online_payments.refunded', $refund->id);
        $this->post($to, ['reference' => 'RF-১২', 'sent_on' => now('Asia/Dhaka')->toDateString()])->assertSessionHas('success');
        $this->post($to, ['reference' => 'RF-১৩', 'sent_on' => now('Asia/Dhaka')->toDateString()])->assertSessionHas('error');
        $this->assertSame(PaymentRefund::DONE, $refund->refresh()->state);
        $this->get(route('admin.online_payments.refunds', ['show' => 'done']))->assertOk()->assertSee($refund->reference);
        $this->visitor();
        $this->withSession(['shop_orders' => [$order->shopOrder->number]]);
        $this->get(route('shop.order', $order->shopOrder->number))->assertOk()->assertSee($refund->reference);
        $this->asAdmin(['operations']);
        $this->post($to, ['reference' => 'RF-১৪', 'sent_on' => now('Asia/Dhaka')->toDateString()])->assertForbidden();
    }

    public function test_less_at_the_door_pays_the_rest_back_and_more_is_refused(): void
    {
        $order = $this->paidOrder();
        $line = (string) $order->lines()->sole()->id;
        SellerOrders::accept($this->business, $order, $this->ownerId);
        SellerOrders::pack($this->business, $order, $this->ownerId);
        SellerOrders::handOver($this->business, $order, ['carrier_kind' => 'own'], $this->ownerId);
        $this->asSeller();
        $to = route('panel.seller_orders.delivered', $order);
        $this->post($to, ['took' => [$line => '৪'], 'no_code' => '1', 'why' => 'ক্রেতা চেনা লোক'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(SellerOrder::DELIVERED, $order->state);
        $refund = PaymentRefund::query()->sole();
        $this->assertSame(['less', 11000, 49000], [$refund->reason, $refund->amount_paisa, $this->hold($order)->left()]);
    }

    public function test_one_seller_never_sees_anothers_money(): void
    {
        $order = $this->got();
        $hold = $this->hold($order);
        $other = \App\Support\Business\BusinessSetup::create(\App\Models\User::factory()->create(), ['name' => 'অন্য দোকান', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->asSeller();
        PaymentHold::query()->withoutGlobalScopes()->whereKey($hold->id)->toBase()->update(['business_id' => $other->id]);
        // The bell still names the order, so look at the list itself.
        $this->assertCount(0, $this->get(route('panel.online_money.index'))->assertOk()->viewData('holds'));
        $this->post(route('panel.online_money.write', $hold->id), ['account_id' => $this->cash])->assertNotFound();
    }

    public function test_every_page_opens_in_english_and_every_word_is_there(): void
    {
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $this->rule('10');
        $order = $this->got();
        $this->paidOrder(1);
        $payment = $this->last();
        $lost = $this->paidOrder(1);
        SellerOrders::cancel($this->business, $lost, 'আর লাগবে না', null, 'buyer');
        $this->travel(4)->days();
        $clean = function (string $url): void {
            $page = $this->get($url)->assertOk();
            foreach (['online_payment.', 'seller_order.', 'shop_order.', 'site.checkout.', 'admin.menu.'] as $key) {
                $page->assertDontSee($key.'e')->assertDontSee('>'.$key, false);
            }
        };
        $this->asSeller();
        $this->withSession(['locale' => 'en']);
        foreach ([route('panel.online_money.index'), route('panel.seller_orders.show', $order), route('panel.seller_orders.slip', $order)] as $url) {
            $clean($url);
        }
        $this->asAdmin();
        $this->withSession(['locale' => 'en']);
        foreach (['due', 'held', 'released'] as $tab) {
            $clean(route('admin.online_payments.holds', ['show' => $tab]));
        }
        foreach ([route('admin.online_payments.index', ['show' => 'all']), route('admin.online_payments.show', $payment->number), route('admin.online_payments.refunds'), route('admin.payment_gateways.index'),
            route('admin.payment_gateways.edit', 'nagad'), route('admin.payment_gateways.edit', 'card'), route('admin.payment_gateways.edit', 'test'), route('admin.shop_orders.show', $order->number), route('admin.settings.shop')] as $url) {
            $clean($url);
        }

        // Words that are chosen by what is in the database.
        $words = ['states' => \App\Modules\OnlinePayments\Models\OnlinePayment::STATES, 'problems' => ['amount', 'risk', 'txn_used', 'gateway_down', 'gateway_refused', 'gateway_keys', 'gateway_off'],
            'reasons' => ['called_off', 'came_back', 'less', 'returned', 'late', 'double', 'refused'], 'not_yet' => ['not_delivered', 'days', 'return', 'complaint', 'released', 'closed'],
            'sources' => ['start', 'back', 'notify', 'check', 'decided'], 'outcomes' => ['paid', 'risky', 'failed', 'cancelled', 'waiting'], 'hold_states' => ['held', 'released', 'closed'],
            'missing' => ['keys', 'agreement', 'holds', 'sandbox', 'test'], 'gateways.about' => ['bkash', 'nagad', 'card', 'test']];
        foreach (['bn', 'en'] as $locale) {
            foreach ($words as $group => $keys) {
                foreach ($keys as $key) {
                    $this->assertTrue(app('translator')->has('online_payment.'.$group.'.'.$key, $locale, false), $locale.' '.$group.'.'.$key);
                }
            }
        }
    }
}
