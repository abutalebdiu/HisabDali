<?php

namespace App\Modules\AdBoosts\Tests;

use App\Models\User;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AdBoosts\Models\AdOrder;
use App\Modules\AdBoosts\Support\AdBoosts;
use App\Modules\AdBoosts\Support\AdLife;
use App\Modules\AdReview\Support\AdReviews;
use App\Modules\AdReview\Support\AdSanctions;
use App\Modules\Billing\Support\BillingOverview;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Models\AdSms;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M80.10, M80.11 What a paid order does for its ad: at once, or with the approval; the front page; one more ad; and what of the money goes back when the ad ends. Added by hand (batch 20). */
class AdBoostsTest extends TestCase
{
    use AdBoostTestSetup, RefreshDatabase;

    private function admin(): string
    {
        return (string) User::factory()->create()->getKey();
    }

    /** A sent ad that waits for the admin, by the form. */
    private function waiting(int $picture = 1): Ad
    {
        return $this->asPerson()->sentAd($picture);
    }

    public function test_a_lift_puts_the_ad_on_top_once(): void
    {
        $ad = $this->myAd(['listed_at' => now()->subDays(5)]);
        $newer = $this->liveAd('অন্য ফ্রিজ', 'fridges', ['listed_at' => now()->subDay()]);
        $order = $this->paid($ad, 'bump::2000');
        $this->assertTrue($ad->refresh()->listed_at->gt($newer->listed_at));
        $this->assertSame('over', $order->stage());
        $this->get(route('ads.index'))->assertOk()->assertSeeInOrder([$ad->title, $newer->title]);
        // Bought again right away: each lift counts.
        $this->travel(1)->hours();
        $this->paid($ad, 'bump::2000');
        $this->assertTrue($ad->refresh()->listed_at->equalTo(now()));
    }

    public function test_bought_while_it_is_checked_it_starts_with_the_approval(): void
    {
        $ad = $this->waiting();
        $order = $this->paid($ad, 'top:7:14000');
        $this->assertSame([null, 'waiting', null], [$order->starts_at, $order->stage(), $ad->refresh()->top_until]);
        $this->travel(3)->days();
        AdReviews::approve((string) $ad->getKey(), $this->admin());
        $this->assertTrue($order->refresh()->starts_at->equalTo(now()));
        $this->assertTrue($ad->refresh()->top_until->equalTo(now()->addDays(7)));
        $this->assertStringContainsString($order->number, $this->told());

        // Over: told once, and the ad is an ordinary one again.
        $this->travel(8)->days();
        $this->assertSame(1, AdLife::run()['over']);
        $this->assertSame(0, AdLife::run()['over']);
        $this->assertSame('over', $order->refresh()->stage());
        $this->assertFalse($ad->refresh()->has('top'));
    }

    public function test_refused_before_it_ran_all_of_the_money_goes_back_by_hand(): void
    {
        $ad = $this->waiting();
        $order = $this->paid($ad, 'top:7:14000');
        $open = $this->buy($ad, 'urgent:7:7000');
        AdReviews::refuse((string) $ad->getKey(), Ad::REJECTED, 'forbidden', null, $this->admin());
        $this->assertSame([AdOrder::DUE, 14000, 'refused'], [$order->refresh()->back_state, $order->back_paisa, $order->back_why]);
        $this->assertSame([AdOrder::CANCELLED, 'ad_gone'], [$open->refresh()->state, $open->cancel_reason]);
        $this->get(route('account.ad_orders.show', $order))->assertOk()->assertSee('১৪০');

        $this->signInAdmin(['operations']);
        $this->patch(route('admin.ad_orders.give_back', $order), ['reference' => 'BKBACK123'])->assertForbidden();
        $this->signInAdmin(['finance']);
        $this->get(route('admin.ad_orders.index', ['show' => 'back']))->assertOk()->assertSee($order->number);
        $this->patch(route('admin.ad_orders.give_back', $order), ['reference' => ''])->assertSessionHasErrors('reference');
        $this->patch(route('admin.ad_orders.give_back', $order), ['reference' => 'বিকাশ BKBACK123'])->assertSessionHasNoErrors();
        $this->patch(route('admin.ad_orders.waive', $order), ['waive_reason' => 'আর একবার দেখলাম'])->assertSessionHasErrors();
        $this->assertSame([AdOrder::DONE, 'given_back'], [$order->refresh()->back_state, $order->stage()]);
        $this->asPerson()->get(route('account.ad_orders.show', $order))->assertOk()->assertSee('BKBACK123');
    }

    public function test_taken_down_while_it_runs_the_days_not_used_go_back(): void
    {
        $ad = $this->myAd();
        $order = $this->paid($ad, 'top:7:14000');
        $this->travel(2)->days();
        AdReviews::takeDown((string) $ad->getKey(), 'forbidden', null, $this->admin());
        $this->assertSame([AdOrder::DUE, 10000, 'refused'], [$order->refresh()->back_state, $order->back_paisa, $order->back_why]);
        $this->assertNull($ad->refresh()->top_until);
        $this->assertSame(0, AdLife::run()['back']);

        $this->signInAdmin(['finance']);
        $this->patch(route('admin.ad_orders.waive', $order), ['waive_reason' => 'অন্যের টাকা ছিল, তাঁকে ফেরত গেছে'])->assertSessionHasNoErrors();
        $this->asPerson()->get(route('account.ad_orders.show', $order))->assertOk()->assertSee('অন্যের টাকা ছিল, তাঁকে ফেরত গেছে');
    }

    public function test_shut_out_the_days_not_used_go_back_with_the_job(): void
    {
        $order = $this->paid($this->myAd(), 'urgent:7:7000');
        AdSanctions::give((string) $this->person->getKey(), AdSanction::BANNED, now()->addDays(30), 'একই বিজ্ঞাপন বারবার', null, $this->admin());
        $this->assertSame(1, AdLife::run()['back']);
        $this->assertSame([AdOrder::DUE, 7000, 'banned'], [$order->refresh()->back_state, $order->back_paisa, $order->back_why]);
        $this->assertSame(0, AdLife::run()['back']);
        $this->pick($this->myAd(), 'top:7:14000')->assertSessionHasErrors('boost');
    }

    public function test_sold_by_the_poster_nothing_goes_back_for_days_that_began(): void
    {
        $ad = $this->myAd();
        $order = $this->paid($ad, 'top:7:14000');
        $this->post(route('account.ads.sold', $ad))->assertSessionHasNoErrors();
        $this->assertNull($order->refresh()->back_state);

        // What never began goes back whole, also when it was the poster who ended it.
        $ad = $this->waiting();
        $order = $this->paid($ad, 'top:7:14000');
        $this->post(route('account.ads.close', $ad))->assertSessionHasNoErrors();
        $this->assertSame([AdOrder::DUE, 14000, 'never'], [$order->refresh()->back_state, $order->back_paisa, $order->back_why]);
    }

    public function test_the_ad_ended_while_the_money_was_on_its_way(): void
    {
        $ad = $this->myAd();
        $order = $this->buy($ad, 'top:7:14000');
        $this->send($order, 'BKTXN12345')->assertSessionHasNoErrors();
        $this->post(route('account.ads.sold', $ad))->assertSessionHasNoErrors();
        $this->assertTrue($order->refresh()->isOpen());
        $this->approve($order)->assertSessionHasNoErrors();
        $this->assertSame([AdOrder::PAID, AdOrder::DUE, 14000], [$order->refresh()->state, $order->back_state, $order->back_paisa]);
    }

    public function test_paid_online_it_goes_back_the_same_way(): void
    {
        $this->gateway();
        $ad = $this->myAd();
        $order = $this->buy($ad, 'spotlight:7:70000');
        $payment = $this->comesBack($this->press($order));
        $this->travel(1)->days();
        AdReviews::takeDown((string) $ad->getKey(), 'forbidden', null, $this->admin());
        $refund = PaymentRefund::query()->sole();
        $this->assertSame([$payment->id, 60000, 'called_off'], [$refund->online_payment_id, (int) $refund->amount_paisa, $refund->reason]);
        $this->assertSame(AdOrder::REFUND, $order->refresh()->back_state);
        $this->asPerson()->get(route('account.ad_orders.show', $order))->assertOk()->assertSee('৬০০');
        $this->withSession(['locale' => 'en'])->get(route('account.ad_orders.show', $order))->assertOk();
        $this->signInAdmin(['finance']);
        $this->get(route('admin.ad_orders.show', $order))->assertOk()->assertDontSee(route('admin.ad_orders.give_back', $order));
        $this->patch(route('admin.ad_orders.give_back', $order), ['reference' => 'BKBACK123'])->assertSessionHasErrors();
        $this->get(route('admin.online_payments.refunds'))->assertOk();
    }

    public function test_the_front_page_has_room_for_so_many(): void
    {
        AdSettings::fake(['spotlight_slots' => 1] + self::ON);
        $this->signedOut();
        $this->get(route('home'))->assertOk()->assertDontSee('id="spotlight"', false);
        $first = $this->myAd(title: 'প্রথম পাতার ফ্রিজ');
        $second = $this->myAd(title: 'দ্বিতীয় ফ্রিজ');
        $order = $this->buy($first, 'spotlight:7:70000');
        // Not sent yet: it keeps no place.
        $other = $this->buy($second, 'spotlight:7:70000');
        $this->post(route('account.ad_orders.cancel', $other));
        $this->send($order, 'BKTXN12345')->assertSessionHasNoErrors();
        $this->pick($second, 'spotlight:7:70000')->assertSessionHasErrors('boost');
        $this->approve($order)->assertSessionHasNoErrors();
        $this->signedOut();
        $page = $this->get(route('home'))->assertOk()->assertSee('id="spotlight"', false)->assertSee('প্রথম পাতার ফ্রিজ');
        $this->noNumber($page->getContent(), $first);

        $this->travel(8)->days();
        $this->get(route('home'))->assertOk()->assertDontSee('প্রথম পাতার ফ্রিজ');
        $this->pick($second, 'spotlight:7:70000')->assertSessionHasNoErrors();

        // Hidden ads leave it too.
        $first->forceFill(['spotlight_until' => now()->addDay(), 'held_at' => now()])->save();
        $this->assertCount(0, AdBoosts::spotlight());
    }

    public function test_one_more_ad_than_is_free(): void
    {
        AdSettings::fake(['free_electronics' => 1, 'free_other' => 1, 'free_mobile' => 1] + self::ON);
        $this->waiting();
        $draft = $this->finished(2);
        $this->pick($this->myAd(), 'extra::5000')->assertSessionHasErrors('boost');
        $this->sendIt($draft)->assertSessionHasErrors();
        $this->assertTrue($draft->refresh()->isDraft());
        $this->get(route('ads.look', $draft))->assertOk()->assertSee(route('account.ads.boost.store', $draft));

        $order = $this->paid($draft, 'extra::5000');
        $this->assertNull($order->starts_at);
        $this->assertTrue(AdBoosts::hasExtra($draft));
        $this->get(route('ads.look', $draft))->assertOk()->assertDontSee('extra::5000');
        $this->pick($draft, 'extra::5000')->assertSessionHasErrors('boost');
        $this->sendIt($draft)->assertSessionHasNoErrors();
        $this->assertSame(Ad::REVIEW, $draft->refresh()->state);
        $this->assertNotNull($order->refresh()->starts_at);

        // It took no free place, and belongs to this ad alone.
        $third = $this->finished(3);
        $this->sendIt($third)->assertSessionHasErrors();
        $this->travel(31)->days();
        $this->sendIt($third->refresh())->assertSessionHasNoErrors();

        // Refused before anybody saw it: the place was of no use.
        AdReviews::refuse((string) $draft->getKey(), Ad::REJECTED, 'forbidden', null, $this->admin());
        $this->assertSame([AdOrder::DUE, 5000], [$order->refresh()->back_state, $order->back_paisa]);
    }

    public function test_an_extra_place_whose_draft_was_deleted_goes_back(): void
    {
        AdSettings::fake(['free_electronics' => 0, 'free_other' => 0] + self::ON);
        $draft = $this->finished();
        $this->pick($draft, 'extra::5000');
        $order = AdOrder::query()->sole();
        $this->send($order, 'BKTXN12345')->assertSessionHasNoErrors();
        $this->approve($order)->assertSessionHasNoErrors();
        $this->asPerson()->delete(route('account.ads.destroy', $draft))->assertSessionHasNoErrors();
        $this->assertModelMissing($draft);
        AdLife::run();
        $this->assertSame([null, AdOrder::DUE, 5000], [$order->refresh()->ad_id, $order->back_state, $order->back_paisa]);
        $this->get(route('account.ad_orders.show', $order))->assertOk()->assertSee($order->ad_title);
        $this->signInAdmin(['finance']);
        $this->get(route('admin.ad_orders.show', $order))->assertOk();
    }

    public function test_the_money_shows_in_the_overview_the_export_and_stays_when_the_account_goes(): void
    {
        $order = $this->paid($this->myAd(), 'top:7:14000');
        $ads = BillingOverview::data()['ads'];
        $this->assertContains(14000, array_map(fn ($v) => is_numeric($v) ? (int) $v : null, $ads));
        $set = collect(ExportSets::personal($this->person))->firstWhere('key', 'ad_orders');
        $this->assertSame([$order->number], $set['query']->pluck('number')->all());
        $this->assertSame(1, collect(ExportSets::personal($this->person))->where('key', 'ad_orders')->count());

        AccountDeletion::request($this->person, 'web', null);
        $this->travel(AccountDeletion::graceDays() + 1)->days();
        $this->assertSame(1, AccountDeletion::runDue());
        // What was paid stays in the books of HisabDali (a money record), without the words of the ad.
        $this->assertSame(14000, $order->refresh()->total_paisa);
        $this->assertSame('', $order->ad_title);
        $this->signInAdmin(['finance']);
        $this->get(route('admin.ad_orders.show', $order))->assertOk();
        $this->get(route('admin.ad_orders.index', ['show' => 'all']))->assertOk();
    }

    public function test_the_receipt_by_sms_goes_only_while_it_is_switched_on(): void
    {
        $this->paid($this->myAd(), 'top:7:14000');
        $this->assertSame(0, AdSms::query()->count());
        AdSettings::fake(['sms_receipt' => 1] + self::ON);
        $order = $this->paid($this->myAd(), 'top:7:14000');
        $sms = AdSms::query()->sole();
        $this->assertStringContainsString($order->number, $sms->body);
        $this->assertSame((string) $this->person->getKey(), (string) $sms->user_id);
    }

    public function test_the_tables_go_and_come_with_rows_in_place(): void
    {
        $order = $this->paid($this->myAd(), 'top:7:14000');
        $this->assertSame(1, DB::table('ad_order_payments')->count());

        foreach ([['down', false], ['up', true]] as [$way, $there]) {
            foreach ($way === 'down' ? ['104300_open_online_payments_to_ads', '104200_create_ad_orders_tables', '104100_create_ad_prices_table'] : ['104100_create_ad_prices_table', '104200_create_ad_orders_tables', '104300_open_online_payments_to_ads'] as $file) {
                (require app_path('Modules/AdBoosts/Database/Migrations/2026_12_25_'.$file.'.php'))->$way();
            }
            $this->assertSame($there, DB::getSchemaBuilder()->hasTable('ad_orders'));
        }
        $this->assertDatabaseCount('ads', 1);
    }
}
