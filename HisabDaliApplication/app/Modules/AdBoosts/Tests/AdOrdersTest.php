<?php

namespace App\Modules\AdBoosts\Tests;

use App\Modules\AdBoosts\Models\AdOrder;
use App\Modules\AdBoosts\Models\AdOrderPayment;
use App\Modules\AdBoosts\Support\AdLife;
use App\Modules\AdBoosts\Support\AdPrices;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\SmsPurchases\Support\SmsOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M80.10, M80.11 The price that counts, orders of ads, paid by hand and online, the finance admin's part, and who may see what. Added by hand (batch 20). */
class AdOrdersTest extends TestCase
{
    use AdBoostTestSetup, RefreshDatabase;

    public function test_the_most_exact_price_counts(): void
    {
        $ad = $this->myAd();
        $this->assertSame(14000, AdPrices::price('top', $ad, 7));
        $main = $this->kind('fridges')->parent;
        $this->price('top', 7, 15000, ['district' => 'dhaka']);
        $this->assertSame(15000, AdPrices::price('top', $ad, 7));
        $this->price('top', 7, 16000, ['ad_category_id' => $main->getKey()]);
        $this->assertSame(16000, AdPrices::price('top', $ad, 7));
        $this->price('top', 7, 17000, ['ad_category_id' => $main->getKey(), 'district' => 'dhaka']);
        $this->assertSame(17000, AdPrices::price('top', $ad, 7));
        $this->price('top', 7, 18000, ['ad_category_id' => $this->kind('fridges')->getKey()]);
        $this->assertSame(18000, AdPrices::price('top', $ad, 7));
        $this->price('top', 7, 19000, ['ad_category_id' => $this->kind('fridges')->getKey(), 'district' => 'dhaka']);
        $this->price('top', 7, 99000, ['district' => 'khulna']);
        $this->assertSame(19000, AdPrices::price('top', $ad, 7));
        $this->price('top', 3, 9000);
        $this->assertSame([['days' => 3, 'paisa' => 9000], ['days' => 7, 'paisa' => 19000]], AdPrices::offered($ad)['top']);

        AdSettings::fake(['top_on' => 0] + self::ON);
        $this->assertNull(AdPrices::price('top', $ad, 7));
        $this->assertArrayNotHasKey('top', AdPrices::offered($ad));
    }

    public function test_the_last_general_price_stays_while_it_is_sold(): void
    {
        $this->signInAdmin(['super']);
        $general = AdPrices::row('top', $this->myAd(), 7);
        $this->from(route('admin.ad_prices.show', $general))->delete(route('admin.ad_prices.destroy', $general))->assertSessionHas('error');
        $this->assertModelExists($general);
        $this->put(route('admin.ad_prices.update', $general), ['days' => '7', 'price' => '140'])->assertSessionHasErrors('is_active');
        $this->put(route('admin.ad_prices.update', $general), ['days' => '7', 'price' => '140', 'is_active' => '1', 'district' => 'dhaka'])->assertSessionHasErrors('ad_category_id');
        $this->post(route('admin.ad_prices.store'), ['feature' => 'top', 'days' => '৭', 'price' => '১০০', 'is_active' => '1'])->assertSessionHasErrors('price');
        $this->post(route('admin.ad_prices.store'), ['feature' => 'bump', 'days' => '7', 'price' => '100', 'is_active' => '1'])->assertSessionHasErrors('days');
        $this->post(route('admin.ad_prices.store'), ['feature' => 'top', 'price' => '100', 'is_active' => '1'])->assertSessionHasErrors('days');
        $this->post(route('admin.ad_prices.store'), ['feature' => 'top', 'days' => '১৪', 'price' => '২০০', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->delete(route('admin.ad_prices.destroy', $general))->assertRedirect(route('admin.ad_prices.index'));
        $this->assertModelMissing($general);

        // Only a super admin changes prices; the finance admin reads them.
        $this->signInAdmin(['finance']);
        $this->get(route('admin.ad_prices.index'))->assertOk();
        $this->get(route('admin.ad_prices.create'))->assertForbidden();
        $this->post(route('admin.ad_prices.store'), ['feature' => 'urgent', 'days' => '3', 'price' => '10', 'is_active' => '1'])->assertForbidden();
        $this->signInAdmin(['content']);
        $this->get(route('admin.ad_prices.index'))->assertForbidden();
    }

    public function test_an_ad_is_put_on_top_paid_by_hand(): void
    {
        $ad = $this->myAd();
        $page = $this->asPerson()->get(route('account.ads.boost', $ad))->assertOk()->assertSee('top:7:14000')->assertSee('bump::2000')->assertDontSee('extra:');
        $page->assertHeader('Cache-Control', 'no-store, private');

        $order = $this->buy($ad, 'top:7:14000');
        $this->assertSame([14000, 7, AdOrder::OPEN, $this->person->getKey()], [$order->total_paisa, $order->days, $order->state, $order->user_id]);
        // A second press finds the same order.
        $this->assertSame($order->getKey(), $this->buy($ad, 'top:7:14000')->getKey());
        $this->get(route('account.ad_orders.show', $order))->assertOk()->assertSee('name="txn_id"', false);
        $this->get(route('account.ad_orders.receipt', $order))->assertNotFound();

        $this->send($order, 'x')->assertSessionHasErrors('txn_id');
        $this->send($order, 'bktxn12345')->assertSessionHasNoErrors();
        $this->send($order, 'BKTXN99999')->assertSessionHasErrors('txn_id');
        $this->asPerson()->post(route('account.ad_orders.cancel', $order))->assertSessionHasErrors();
        $this->get(route('account.ad_orders.show', $order))->assertOk()->assertDontSee('name="txn_id"', false);
        $this->assertNull($ad->refresh()->top_until);

        $this->signInAdmin(['finance']);
        $this->get(route('admin.ad_orders.index'))->assertOk()->assertSee($order->number);
        $this->get(route('admin.ad_orders.show', $order))->assertOk()->assertSee('BKTXN12345');
        $this->patch(route('admin.ad_orders.approve', $order), ['amount_received' => '১০০'])->assertSessionHasErrors('note');
        $this->patch(route('admin.ad_orders.approve', $order), ['amount_received' => '১৪০'])->assertSessionHasNoErrors();
        $this->patch(route('admin.ad_orders.approve', $order), ['amount_received' => '140'])->assertSessionHasErrors();

        $this->assertSame('2027-01-17 09:00', $ad->refresh()->top_until->timezone('Asia/Dhaka')->format('Y-m-d H:i'));
        $this->assertTrue($order->refresh()->isPaid());
        $this->assertStringContainsString($order->number, $this->told());
        $this->asPerson()->get(route('account.ad_orders.receipt', $order))->assertOk()->assertSee('BKTXN12345')->assertSee('১৪০');

        // Once more: the days are added, and never more than the ad has left.
        $second = $this->paid($ad, 'top:7:14000');
        $this->assertSame('2027-01-24', $ad->refresh()->top_until->toDateString());
        $this->assertTrue($second->starts_at->equalTo($order->ends_at));
    }

    public function test_days_that_the_ad_no_longer_has_are_not_sold(): void
    {
        $ad = $this->myAd(['expires_at' => now()->addDays(5)]);
        $this->price('top', 3, 9000);
        $this->asPerson()->get(route('account.ads.boost', $ad))->assertOk()->assertSee('top:3:9000')->assertDontSee('top:7:14000');
        $this->pick($ad, 'top:7:14000')->assertSessionHasErrors('boost');
        $this->assertDatabaseCount('ad_orders', 0);
    }

    public function test_what_the_form_says_is_never_the_price(): void
    {
        $ad = $this->myAd();
        foreach (['top:7:1', 'top:8:14000', 'nothing:1:1', 'top', '', 'top:7:', "top:7:14000'"] as $bad) {
            $this->pick($ad, $bad)->assertSessionHasErrors();
        }
        $this->post(route('account.ads.boost.store', $ad), ['pick' => ['a']])->assertSessionHasErrors();
        $this->assertDatabaseCount('ad_orders', 0);

        AdSettings::fake([]);
        $this->pick($ad, 'top:7:14000')->assertSessionHasErrors('boost');
        $this->get(route('account.ads.boost', $ad))->assertOk()->assertDontSee('name="pick"', false);
        $this->get(route('account.ads'))->assertOk()->assertDontSee(route('account.ads.boost', $ad));
    }

    public function test_an_ad_that_is_not_seen_cannot_be_lifted(): void
    {
        foreach ([['state' => Ad::SOLD], ['state' => Ad::CLOSED], ['state' => Ad::REJECTED], ['expires_at' => now()->subDay()], ['held_at' => now()], ['low_until' => now()->addDay()]] as $over) {
            $this->pick($this->myAd($over), 'top:7:14000')->assertSessionHasErrors('boost');
        }
        $review = $this->myAd(['state' => Ad::REVIEW, 'live_at' => null, 'listed_at' => null, 'expires_at' => null]);
        $this->pick($review, 'bump::2000')->assertSessionHasErrors('boost');
        $this->pick($review, 'top:7:14000')->assertSessionHasNoErrors();
    }

    public function test_a_refused_payment_leaves_the_order_open(): void
    {
        $order = $this->buy($this->myAd(), 'urgent:7:7000');
        $this->send($order, 'BKTXN12345')->assertSessionHasNoErrors();
        $this->signInAdmin(['finance']);
        $this->patch(route('admin.ad_orders.reject', $order), ['reject_reason' => ''])->assertSessionHasErrors('reject_reason');
        $this->patch(route('admin.ad_orders.reject', $order), ['reject_reason' => 'এই লেনদেন পাওয়া যায়নি'])->assertSessionHasNoErrors();
        $this->assertSame(AdOrder::OPEN, $order->refresh()->state);
        $this->assertStringContainsString('এই লেনদেন পাওয়া যায়নি', $this->told());
        $this->asPerson()->get(route('account.ad_orders.show', $order))->assertOk()->assertSee('এই লেনদেন পাওয়া যায়নি')->assertSee('name="txn_id"', false);

        // The same transaction ID pays for nothing else, here or elsewhere.
        $this->send($order, 'BKTXN12345')->assertSessionHasErrors('txn_id');
        $this->assertTrue(SmsOrders::txnUsed('bkash', 'BKTXN12345'));
        $this->send($order, 'BKTXN54321')->assertSessionHasNoErrors();
        $this->approve($order, ['txn_id_corrected' => 'bktxn54322'])->assertSessionHasNoErrors();
        $this->assertSame(['BKTXN54322', 'BKTXN54321'], [$order->refresh()->approved()->txn_id, $order->approved()->txn_id_claimed]);
    }

    public function test_cancelled_by_the_poster_and_after_some_days(): void
    {
        $ad = $this->myAd();
        $order = $this->buy($ad, 'top:7:14000');
        $this->post(route('account.ad_orders.cancel', $order))->assertSessionHasNoErrors();
        $this->assertSame([AdOrder::CANCELLED, 'owner'], [$order->refresh()->state, $order->cancel_reason]);
        $this->send($order, 'BKTXN12345')->assertSessionHasErrors('txn_id');

        $stale = $this->buy($ad, 'top:7:14000');
        $checking = $this->buy($ad, 'urgent:7:7000');
        $this->send($checking, 'BKTXN12345')->assertSessionHasNoErrors();
        $this->travel(2)->days();
        $this->assertSame(0, AdLife::run()['stale']);
        $this->travel(2)->days();
        $this->assertSame(1, AdLife::run()['stale']);
        $this->assertSame([AdOrder::CANCELLED, 'expired', AdOrder::OPEN], [$stale->refresh()->state, $stale->cancel_reason, $checking->refresh()->state]);
    }

    public function test_a_price_that_moved_is_said_not_charged(): void
    {
        $ad = $this->myAd();
        $row = AdPrices::row('top', $ad, 7);
        $row->update(['price_paisa' => 20000]);
        $this->pick($ad, 'top:7:14000')->assertSessionHasErrors(['boost' => __('ad_boosts.errors.price_changed', ['amount' => '৳২০০.০০'])]);
        $order = $this->buy($ad, 'top:7:20000');
        $row->update(['price_paisa' => 30000]);
        $this->assertSame(20000, $order->refresh()->total_paisa);
        // A new order replaces the unpaid one with the old price.
        $new = $this->buy($ad, 'top:7:30000');
        $this->assertSame([AdOrder::CANCELLED, 30000], [$order->refresh()->state, $new->total_paisa]);
    }

    public function test_another_person_sees_nothing_of_it(): void
    {
        $ad = $this->myAd();
        $order = $this->buy($ad, 'top:7:14000');
        $this->asPerson($this->newPerson());
        $this->get(route('account.ads.boost', $ad))->assertNotFound();
        $this->post(route('account.ads.boost.store', $ad), ['pick' => 'top:7:14000'])->assertNotFound();
        foreach (['show', 'receipt'] as $page) {
            $this->get(route('account.ad_orders.'.$page, $order))->assertNotFound();
        }
        $this->post(route('account.ad_orders.pay', $order), $this->hand('BKTXN12345'))->assertNotFound();
        $this->post(route('account.ad_orders.cancel', $order))->assertNotFound();
        $this->post(route('account.ad_orders.online', $order), ['gateway' => 'test'])->assertNotFound();
        $this->get(route('account.ad_orders.index'))->assertOk()->assertDontSee($order->number);

        $this->signedOut();
        $this->get(route('account.ad_orders.show', $order))->assertRedirect(route('login'));
        $this->get(route('account.ads.boost', $ad))->assertRedirect(route('login'));
    }

    public function test_only_finance_decides_and_never_on_an_own_order(): void
    {
        $order = $this->buy($this->myAd(), 'top:7:14000');
        $this->send($order, 'BKTXN12345')->assertSessionHasNoErrors();
        $this->signInAdmin(['operations']);
        $this->get(route('admin.ad_orders.show', $order))->assertOk()->assertDontSee('name="amount_received"', false);
        $this->patch(route('admin.ad_orders.approve', $order), ['amount_received' => '140'])->assertForbidden();
        $this->signInAdmin(['content']);
        $this->get(route('admin.ad_orders.index'))->assertForbidden();

        $admin = $this->signInAdmin(['finance']);
        $order->forceFill(['user_id' => auth('admin')->id()])->save();
        $this->patch(route('admin.ad_orders.approve', $order), ['amount_received' => '140'])->assertSessionHasErrors();
        $this->assertTrue($order->refresh()->isOpen());
    }

    public function test_paid_online_by_a_person_without_a_business(): void
    {
        $this->gateway();
        $ad = $this->myAd();
        $order = $this->buy($ad, 'highlight:7:3500');
        $this->get(route('account.ad_orders.show', $order))->assertOk()->assertSee('name="gateway"', false);
        $payment = $this->press($order);
        $this->assertSame(['ad', $order->id, 3500, OnlinePayment::WAITING, null, $this->person->id], [$payment->purpose, $payment->about_id, (int) $payment->amount_paisa, $payment->state, $payment->business_id, $payment->user_id]);
        $this->asPerson()->post(route('account.ad_orders.cancel', $order))->assertSessionHasNoErrors();
        $this->assertSame(AdOrder::CANCELLED, $order->refresh()->state);

        // It was paid all the same: the money goes back.
        $this->comesBack($payment);
        $this->assertSame(['late', 3500], [PaymentRefund::query()->sole()->reason, (int) PaymentRefund::query()->sole()->amount_paisa]);
        $this->assertNull($ad->refresh()->highlight_until);

        $this->travel(1)->minutes();
        $order = $this->buy($ad, 'highlight:7:3500');
        $failed = $this->comesBack($this->press($order), Outcome::FAILED);
        $this->assertTrue($order->refresh()->isOpen());
        $this->travel(1)->minutes();
        $payment = $this->comesBack($this->press($order));
        $this->assertTrue($order->refresh()->isPaid());
        $this->assertSame('2027-01-17', $ad->refresh()->highlight_until->timezone('Asia/Dhaka')->toDateString());
        $this->comesBack($payment);
        $this->assertSame([1, 1], [AdOrderPayment::query()->count(), PaymentRefund::query()->count()]);
        $this->asPerson()->get(route('account.ad_orders.receipt', $order))->assertOk()->assertSee($payment->txn_id);

        // The admin finds the payment by the number of the order.
        $this->signInAdmin(['finance']);
        $this->get(route('admin.online_payments.index', ['q' => $order->number]))->assertOk()->assertSee($payment->number);
        $this->get(route('admin.ad_orders.show', $order))->assertOk()->assertSee($payment->number);
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        $this->gateway();
        $ad = $this->myAd();
        $open = $this->buy($ad, 'top:7:14000');
        $checking = $this->buy($ad, 'urgent:7:7000');
        $this->send($checking, 'BKTXN12345');
        $paid = $this->paid($ad, 'highlight:7:3500');
        $this->paid($ad, 'spotlight:7:70000');
        $this->paid($ad, 'bump::2000');
        $draft = $this->finished();
        $this->asPerson();

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            foreach ([route('account.ads'), route('account.ads.show', $ad), route('account.ads.boost', $ad), route('account.ads.boost', $draft), route('account.ad_orders.index'), route('account.ad_orders.show', $open), route('account.ad_orders.show', $checking),
                route('account.ad_orders.show', $paid), route('account.ad_orders.receipt', $paid), route('home'), route('ads.index'), route('ads.look', $draft)] as $url) {
                $this->assertWordsThere($this->get($url), $locale.' '.$url);
            }
        }

        $this->signInAdmin(['super', 'finance']);
        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            $urls = [route('admin.ad_orders.show', $open), route('admin.ad_orders.show', $checking), route('admin.ad_orders.show', $paid), route('admin.ad_prices.index'), route('admin.ad_prices.create'), route('admin.ad_prices.show', AdPrices::row('top', $ad, 7)),
                route('admin.ad_prices.edit', AdPrices::row('top', $ad, 7)), route('admin.ads.settings'), route('admin.ads.settings', ['reset' => 'sell']), route('admin.billing_overview.index'), route('admin.home_content.index')];
            foreach (['check', 'back', 'paid', 'open', 'cancelled', 'all'] as $tab) {
                $urls[] = route('admin.ad_orders.index', ['show' => $tab]);
            }
            foreach ($urls as $url) {
                $this->assertWordsThere($this->get($url), $locale.' '.$url);
            }
        }
        $this->get(route('admin.ad_orders.index', ['q' => $paid->number]))->assertOk()->assertSee($paid->number)->assertDontSee($open->number);
        $this->get(route('admin.ad_orders.index', ['q' => '%']))->assertOk();
    }
}
