<?php

namespace App\Modules\AdPackages\Tests;

use App\Modules\AdPackages\Models\AdPackageOrder;
use App\Modules\AdPackages\Models\AdPackagePayment;
use App\Modules\AdPackages\Models\AdShop;
use App\Modules\AdPackages\Support\AdPackageOrders;
use App\Modules\AdPackages\Support\AdPackages;
use App\Modules\AdPackages\Support\AdShops;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\SmsPurchases\Support\SmsOrders;
use Tests\TestCase;

/** M80.12 Buying a package of ads: the switch, by hand and online, more months, taking it away, money back, and who may see what. Added by hand (batch 22). */
class AdPackageOrdersTest extends TestCase
{
    use AdPackageTestSetup;

    public function test_nothing_is_sold_without_a_package_with_a_price(): void
    {
        AdSettings::fake([]);
        $this->signInAdmin(['super']);
        $save = fn (array $over = []) => $this->put(route('admin.ads.settings.save'), $over + ['group' => 'packages', 'packages_on' => '1', 'package_warn_days' => '৭', 'package_lift_from' => '৮', 'package_lift_to' => '22']);
        $save()->assertSessionHasErrors('packages_on');
        $package = $this->package(['is_active' => false]);
        $save()->assertSessionHasErrors('packages_on');
        $this->assertSame(0, (int) AdSettings::get('packages_on'));
        $package->update(['is_active' => true]);
        $save(['package_lift_to' => '8'])->assertSessionHasErrors('package_lift_to');
        $save()->assertSessionHasNoErrors();
        $this->assertSame([1, 7, 8, 22], array_map(fn (string $k) => (int) AdSettings::get($k), ['packages_on', 'package_warn_days', 'package_lift_from', 'package_lift_to']));

        // The last active one stays while packages are sold.
        $form = ['name_bn' => 'ছোট দোকান', 'name_en' => 'Small shop', 'price' => '500', 'ads_more' => '3', 'top_count' => '0'];
        $this->put(route('admin.ad_packages.update', $package), $form)->assertSessionHasErrors(['is_active' => __('ad_package.admin_errors.last')]);
        $this->delete(route('admin.ad_packages.destroy', $package))->assertSessionHas('error');
        $this->post(route('admin.ad_packages.store'), ['ads_more' => '0', 'is_active' => '1'] + $form)->assertSessionHasErrors('ads_more');
        $this->post(route('admin.ad_packages.store'), ['price' => '0', 'is_active' => '1'] + $form)->assertSessionHasErrors('price');
        $this->post(route('admin.ad_packages.store'), ['district' => 'nowhere', 'is_active' => '1'] + $form)->assertSessionHasErrors('district');
        $this->post(route('admin.ad_packages.store'), ['price' => '৭৫০.৫০', 'lift_hours' => '৪৮', 'district' => 'dhaka', 'is_active' => '1'] + $form)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('ad_packages', ['price_paisa' => 75050, 'lift_hours' => 48, 'district' => 'dhaka', 'ad_category_id' => null]);
        $this->delete(route('admin.ad_packages.destroy', $package))->assertRedirect(route('admin.ad_packages.index'));
        $this->assertModelMissing($package);

        // The finance admin reads packages and never changes them.
        $this->signInAdmin(['finance']);
        $this->get(route('admin.ad_packages.index'))->assertOk();
        $this->post(route('admin.ad_packages.store'), $form)->assertForbidden();
        $this->signInAdmin(['content']);
        $this->get(route('admin.ad_packages.index'))->assertForbidden();
        $this->get(route('admin.ad_package_orders.index'))->assertForbidden();
    }

    public function test_bought_for_three_months_and_paid_by_hand(): void
    {
        $package = $this->package();
        $this->get(route('panel.ad_package.index'))->assertOk()->assertSee('ছোট দোকান')->assertSee($package->id.':12:600000')->assertSee('৳৬,০০০');
        $order = $this->buy($package, 3);
        $this->assertSame([150000, 50000, 3, AdPackageOrder::OPEN, $this->person->getKey()], [$order->total_paisa, $order->month_paisa, $order->months, $order->state, $order->user_id]);
        $this->assertMatchesRegularExpression('/^PA-27-\d{6}$/', $order->number);
        // A second press finds the same order; another choice takes its place.
        $this->assertSame($order->getKey(), $this->buy($package, 3)->getKey());
        $six = $this->buy($package, 6);
        $this->assertSame([AdPackageOrder::CANCELLED, AdPackageOrder::OPEN], [$order->refresh()->state, $six->state]);

        $this->get(route('panel.ad_package.order', $six))->assertOk()->assertSee('name="txn_id"', false);
        $this->get(route('panel.ad_package.receipt', $six))->assertNotFound();
        $this->sendMoney($six, 'x')->assertSessionHasErrors('txn_id');
        $this->sendMoney($six, 'bkpkg12345')->assertSessionHasNoErrors();
        $this->sendMoney($six, 'BKPKG99999')->assertSessionHasErrors('txn_id');
        $this->post(route('panel.ad_package.cancel', $six))->assertSessionHasErrors('package');
        $this->pick($package, 1)->assertSessionHasErrors('package');
        $this->assertNull(AdPackages::running($this->shop->id));
        $this->assertTrue(SmsOrders::txnUsed('bkash', 'BKPKG12345'));

        $this->signInAdmin(['finance']);
        $this->get(route('admin.ad_package_orders.index'))->assertOk()->assertSee($six->number);
        $this->get(route('admin.ad_package_orders.show', $six))->assertOk()->assertSee('BKPKG12345')->assertSee('রহিম ইলেকট্রনিক্স');
        $this->patch(route('admin.ad_package_orders.approve', $six), ['amount_received' => '১০০'])->assertSessionHasErrors('note');
        $this->patch(route('admin.ad_package_orders.approve', $six), ['amount_received' => '৩০০০'])->assertSessionHasNoErrors();
        $this->patch(route('admin.ad_package_orders.approve', $six), ['amount_received' => '3000'])->assertSessionHasErrors();

        $six->refresh();
        $this->assertSame(['2027-01-10 11:00', '2027-07-10 11:00'], array_map(fn ($d) => $d->timezone('Asia/Dhaka')->format('Y-m-d H:i'), [$six->starts_at, $six->ends_at]));
        $this->assertStringContainsString($six->number, $this->told());
        $this->asOwner()->get(route('panel.ad_package.receipt', $six))->assertOk()->assertSee('BKPKG12345')->assertSee('৩,০০০');
        $this->assertSame($six->id, AdPackages::running($this->shop->id)?->id);
        $this->assertDatabaseHas('audit_logs', ['business_id' => $this->shop->id, 'event' => 'platform.ad_package.paid']);
    }

    public function test_more_months_begin_after_the_ones_that_run_and_keep_their_price(): void
    {
        $package = $this->package();
        $first = $this->paid($package);
        $package->update(['price_paisa' => 90000, 'ads_more' => 1, 'top_count' => 0]);
        $this->assertSame([50000, 3, 2], [$first->refresh()->month_paisa, $first->ads_more, $first->top_count]);
        // The old price is not taken any more, and the new one is said.
        $this->pick($package, 1, 50000)->assertSessionHasErrors(['package' => __('ad_package.errors.price_changed', ['amount' => '৳৯০০.০০'])]);
        $second = $this->paid($package, 3);
        $this->assertTrue($second->starts_at->equalTo($first->ends_at));
        $this->assertSame('2027-05-10', $second->ends_at->timezone('Asia/Dhaka')->toDateString());
        $this->assertSame([$first->id, 'later'], [AdPackages::running($this->shop->id)->id, $second->stage()]);
        $this->get(route('panel.ad_package.index'))->assertOk()->assertSee('১০-০৫-২০২৭');
    }

    public function test_the_last_day_of_a_short_month(): void
    {
        $this->travelTo(now('Asia/Dhaka')->setDate(2027, 1, 31)->setTime(12, 0));
        $order = $this->paid($this->package());
        $this->assertSame('2027-02-28', $order->ends_at->timezone('Asia/Dhaka')->toDateString());
    }

    public function test_what_the_form_says_is_never_the_price(): void
    {
        $package = $this->package();
        foreach ([$package->id.':1:1', $package->id.':2:100000', $package->id.':1', 'x:1:50000', '', $this->shop->id.':1:50000'] as $bad) {
            $this->post(route('panel.ad_package.store'), ['pick' => $bad])->assertSessionHasErrors();
        }
        $this->post(route('panel.ad_package.store'), ['pick' => ['a']])->assertSessionHasErrors();
        $package->update(['is_active' => false]);
        $this->pick($package)->assertSessionHasErrors('package');
        $package->update(['is_active' => true]);
        AdSettings::fake([]);
        $this->pick($package)->assertSessionHasErrors('package');
        $this->get(route('panel.ad_package.index'))->assertOk()->assertDontSee('name="pick"', false);
        $this->assertDatabaseCount('ad_package_orders', 0);
    }

    public function test_an_unpaid_order_ends_and_a_refused_payment_can_be_sent_again(): void
    {
        $order = $this->buy($this->package());
        $this->sendMoney($order, 'BKPKG12345')->assertSessionHasNoErrors();
        $this->travel(5)->days();
        $this->assertSame(0, AdPackages::run()['stale']);
        $this->signInAdmin(['finance']);
        $this->patch(route('admin.ad_package_orders.reject', $order), ['reject_reason' => ''])->assertSessionHasErrors('reject_reason');
        $this->patch(route('admin.ad_package_orders.reject', $order), ['reject_reason' => 'এই লেনদেন পাওয়া যায়নি'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('এই লেনদেন পাওয়া যায়নি', $this->told());
        $this->sendMoney($order, 'BKPKG12345')->assertSessionHasErrors('txn_id');
        $this->assertSame(1, AdPackages::run()['stale']);
        $this->assertSame([AdPackageOrder::CANCELLED, 'expired'], [$order->refresh()->state, $order->cancel_reason]);
        $this->sendMoney($order, 'BKPKG55555')->assertSessionHasErrors('txn_id');
    }

    public function test_only_people_of_the_shop_and_only_who_may(): void
    {
        $package = $this->package();
        $order = $this->buy($package);

        // Another shop sees nothing of it.
        $other = $this->newPerson();
        $theirs = $this->newShop($other, 'অন্য দোকান');
        $this->asOwner($other, $theirs);
        foreach (['order', 'receipt'] as $page) {
            $this->get(route('panel.ad_package.'.$page, $order))->assertNotFound();
        }
        $this->post(route('panel.ad_package.pay', $order), $this->hand('BKPKG12345'))->assertNotFound();
        $this->post(route('panel.ad_package.cancel', $order))->assertNotFound();
        $this->post(route('panel.ad_package.online', $order), ['gateway' => 'test'])->assertNotFound();
        $this->get(route('panel.ad_package.index'))->assertOk()->assertDontSee($order->number);

        // The manager may, somebody who only writes entries may not even look.
        $this->signInStaff($this->shop, 'manager');
        $this->get(route('panel.ad_package.order', $order))->assertOk()->assertSee('name="txn_id"', false);
        $this->signInStaff($this->shop, 'data_entry');
        $this->get(route('panel.ad_package.index'))->assertForbidden();
        $this->post(route('panel.ad_package.store'), ['pick' => $package->id.':1:50000'])->assertForbidden();
    }

    public function test_nobody_decides_on_an_order_of_their_own_business(): void
    {
        $order = $this->buy($this->package());
        $this->sendMoney($order, 'BKPKG12345')->assertSessionHasNoErrors();
        $this->signInAdmin(['operations']);
        $this->get(route('admin.ad_package_orders.show', $order))->assertOk()->assertDontSee('name="amount_received"', false);
        $this->patch(route('admin.ad_package_orders.approve', $order), ['amount_received' => '500'])->assertForbidden();

        $admin = $this->signInAdmin(['finance']);
        $this->shop->forceFill(['owner_id' => $admin->getKey()])->save();
        $this->patch(route('admin.ad_package_orders.approve', $order), ['amount_received' => '500'])->assertSessionHasErrors(['state' => __('ad_package.errors.own_order')]);
        $this->assertTrue($order->refresh()->isOpen());
    }

    public function test_taken_away_the_days_left_go_back_and_later_months_move_up(): void
    {
        $package = $this->package();
        $first = $this->paid($package);
        $second = $this->paid($package, 3);
        $ad = $this->shopAd();
        $this->post(route('panel.ad_package.top', $ad))->assertSessionHasNoErrors();
        // 31 days, 10 and a half are over: 20 whole days are left.
        $this->travel(252)->hours();
        $this->signInAdmin(['finance']);
        $this->patch(route('admin.ad_package_orders.revoke', $first), ['revoke_reason' => ''])->assertSessionHasErrors('revoke_reason');
        $this->patch(route('admin.ad_package_orders.revoke', $first), ['revoke_reason' => 'নকল জিনিস বিক্রি করছেন'])->assertSessionHasNoErrors();
        $this->assertSame([AdPackageOrder::DUE, intdiv(50000 * 20, 31)], [$first->refresh()->back_state, $first->back_paisa]);
        $this->assertNull($ad->refresh()->package_top_until);
        $this->assertTrue($ad->isShown());
        $this->assertSame([now()->toDateTimeString(), '2027-04-20'], [$second->refresh()->starts_at->toDateTimeString(), $second->ends_at->timezone('Asia/Dhaka')->toDateString()]);
        $this->assertStringContainsString('নকল জিনিস বিক্রি করছেন', $this->told());
        $this->patch(route('admin.ad_package_orders.revoke', $first), ['revoke_reason' => 'আরেকবার'])->assertSessionHasErrors('state');

        $this->patch(route('admin.ad_package_orders.give_back', $first), ['reference' => 'BKBACK777'])->assertSessionHasNoErrors();
        $this->assertSame(AdPackageOrder::DONE, $first->refresh()->back_state);
        $this->patch(route('admin.ad_package_orders.waive', $first), ['waive_reason' => 'দরকার নেই'])->assertSessionHasErrors('state');
        // One that has not begun goes back whole.
        $third = $this->paid($package);
        $this->signInAdmin(['finance']);
        $this->patch(route('admin.ad_package_orders.revoke', $third), ['revoke_reason' => 'দোকান চায়নি'])->assertSessionHasNoErrors();
        $this->assertSame(50000, $third->refresh()->back_paisa);
        $this->assertSame($second->id, AdPackages::running($this->shop->id)->id);
        $this->asOwner()->get(route('panel.ad_package.order', $first))->assertOk()->assertSee('BKBACK777');
    }

    public function test_paid_online_and_given_back_online(): void
    {
        config(['hisabdali.online_payments.test_gateway' => true]);
        (new PaymentGateway)->forceFill(['key' => 'test', 'enabled' => false, 'fees_enabled' => true, 'sandbox' => true, 'agreement_no' => 'HD-2026/7', 'agreement_on' => '2026-12-01'])->save();
        $order = $this->buy($this->package());
        $this->get(route('panel.ad_package.order', $order))->assertOk()->assertSee('name="gateway"', false);
        $this->post(route('panel.ad_package.online', $order), ['gateway' => 'test'])->assertSessionHasNoErrors()->assertRedirect();
        $payment = OnlinePayment::query()->sole();
        $this->assertSame(['ad_package', $order->id, 50000, $this->shop->id], [$payment->purpose, $payment->about_id, (int) $payment->amount_paisa, $payment->business_id]);
        TestGateway::say($payment, Outcome::PAID);
        $this->get(route('shop.pay.back', $payment->id))->assertStatus(303);
        $this->assertSame('running', $order->refresh()->stage());
        $this->get(route('shop.pay.back', $payment->id));
        $this->assertSame(1, AdPackagePayment::query()->count());

        $this->signInAdmin(['finance']);
        $this->get(route('admin.online_payments.index', ['q' => $order->number]))->assertOk()->assertSee($payment->number);
        $this->patch(route('admin.ad_package_orders.revoke', $order), ['revoke_reason' => 'নিয়ম মানেননি'])->assertSessionHasNoErrors();
        $this->assertSame([AdPackageOrder::REFUND, 'called_off', (int) $order->refresh()->back_paisa], [$order->back_state, PaymentRefund::query()->sole()->reason, (int) PaymentRefund::query()->sole()->amount_paisa]);
        $this->asOwner()->get(route('panel.ad_package.order', $order))->assertOk();
    }

    public function test_reminded_before_the_end_and_never_charged(): void
    {
        $order = $this->paid($this->package());
        $this->travel(20)->days();
        $this->assertSame(0, AdPackages::run()['warned']);
        $this->travel(5)->days();
        $this->assertSame(1, AdPackages::run()['warned']);
        $this->assertSame(0, AdPackages::run()['warned']);
        $this->assertStringContainsString(__('ad_package.notice.ending.title', [], 'bn'), $this->told());
        $this->travelTo($order->ends_at->copy()->subHours(5));
        $this->assertSame(1, AdPackages::run()['warned']);
        $this->travelTo($order->ends_at->copy()->addMinute());
        $done = AdPackages::run();
        $this->assertSame([0, 1], [$done['warned'], $done['over']]);
        $this->assertStringContainsString(__('ad_package.notice.over.title', [], 'bn'), $this->told());
        $this->assertNull(AdPackages::running($this->shop->id));
        $this->assertDatabaseCount('ad_package_orders', 1);
    }

    public function test_no_reminder_while_more_months_are_paid(): void
    {
        $package = $this->package();
        $first = $this->paid($package);
        $this->paid($package);
        $this->travelTo($first->ends_at->copy()->subHours(5));
        $this->assertSame(0, AdPackages::run()['warned']);
        $this->travelTo($first->ends_at->copy()->addMinute());
        AdPackages::run();
        $this->assertStringNotContainsString(__('ad_package.notice.over.title', [], 'bn'), $this->told());
        $this->assertNotNull(AdPackages::running($this->shop->id));
    }

    public function test_the_account_goes(): void
    {
        $package = $this->package();
        $paid = $this->paid($package);
        AdShops::write($this->shop, 'বিশ বছর ধরে ফ্রিজ বিক্রি করি।');
        $open = $this->buy($package);
        AdPackageOrders::forget((string) $this->person->getKey());
        $this->assertSame([AdPackageOrder::CANCELLED, AdPackageOrder::PAID], [$open->refresh()->state, $paid->refresh()->state]);
        $this->assertSame(0, AdShop::query()->count());
    }

    public function test_every_page_in_both_languages_has_its_words(): void
    {
        $package = $this->package(['words_bn' => 'ছোট দোকানের জন্য', 'words_en' => 'For a small shop', 'district' => 'dhaka', 'ad_category_id' => $this->kind('fridges')->parent_id]);
        $this->asOwner();
        foreach (['index', 'ads', 'stats', 'shop'] as $page) {
            $this->assertWordsThere($this->get(route('panel.ad_package.'.$page)), $page.' before');
        }
        $gone = $this->paid($package);
        $this->signInAdmin(['finance']);
        $this->patch(route('admin.ad_package_orders.revoke', $gone), ['revoke_reason' => 'নিয়ম মানেননি'])->assertSessionHasNoErrors();
        $running = $this->paid($package);
        $later = $this->paid($package, 12);
        $open = $this->buy($package);
        $this->shopAd();
        $urls = [...array_map(fn (string $p) => route('panel.ad_package.'.$p), ['index', 'ads', 'stats', 'shop']), route('panel.ad_package.ads', ['show' => 'all']), route('panel.ad_package.stats', ['days' => 7]),
            ...array_map(fn (AdPackageOrder $o) => route('panel.ad_package.order', $o), [$gone, $running, $later, $open]), route('panel.ad_package.receipt', $running), route('panel.home')];
        foreach (['bn', 'en'] as $locale) {
            foreach ($urls as $url) {
                $this->assertWordsThere($this->asOwner()->withSession(['locale' => $locale])->get($url), $locale.' '.$url);
            }
        }

        AdShops::write($this->shop, 'বিশ বছর ধরে ফ্রিজ বিক্রি করি।');
        $this->sendMoney($open, 'BKPKG77777')->assertSessionHasNoErrors();
        $this->signInAdmin(['super', 'finance']);
        $urls = [route('admin.ad_packages.index'), route('admin.ad_packages.create'), route('admin.ad_packages.show', $package), route('admin.ad_packages.edit', $package), route('admin.ads.settings'), route('admin.billing_overview.index'),
            ...array_map(fn (AdPackageOrder $o) => route('admin.ad_package_orders.show', $o), [$gone, $running, $later, $open]), ...array_map(fn (string $t) => route('admin.ad_package_orders.index', ['show' => $t]), ['check', 'back', 'running', 'paid', 'open', 'cancelled', 'all'])];
        foreach (['bn', 'en'] as $locale) {
            foreach ($urls as $url) {
                $this->assertWordsThere($this->withSession(['locale' => $locale])->get($url), $locale.' '.$url);
            }
        }
        $this->get(route('admin.ad_package_orders.index', ['q' => 'রহিম ইলে']))->assertOk()->assertSee($running->number);
        $this->get(route('admin.ad_package_orders.index', ['q' => 'BKPKG77777']))->assertOk()->assertSee($open->number)->assertDontSee($running->number);
    }
}
