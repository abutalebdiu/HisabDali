<?php

namespace App\Modules\ServiceMembers\Tests;

use App\Models\User;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceMembers\Models\ServiceMembership;
use App\Modules\ServiceMembers\Support\MemberException;
use App\Modules\ServiceMembers\Support\MemberOrders;
use App\Modules\ServiceMembers\Support\Members;
use App\Modules\ServiceMembers\Support\MemberSettings;
use App\Modules\SmsPurchases\Support\SmsOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M81.16 The rules of the admin, buying a membership by hand, its days, the reminder, and money back. Added by hand (batch 48). */
class MemberOrdersTest extends TestCase
{
    use MemberTestSetup, RefreshDatabase;

    public function test_it_starts_off_and_cannot_be_on_without_a_price_and_something_real(): void
    {
        MemberSettings::fake(null);
        $this->assertSame([0, null, 0, 0, false], [MemberSettings::get('open'), MemberSettings::get('price_paisa'), MemberSettings::get('no_fee'), MemberSettings::get('provider_off'), MemberSettings::selling()]);
        $this->asBuyer()->get(route('account.service_membership'))->assertOk()->assertSee('এখন নেওয়া যায় না')->assertDontSee('name="seen"', false);
        $this->takes()->assertSessionHasErrors('buy');

        $this->signInAdmin(['finance']);
        $this->rules([]);
        $url = route('admin.service_members.settings.save');
        $this->put($url, ['open' => '1', 'months' => '12', 'no_fee' => '1'])->assertSessionHasErrors(['price', 'open']);
        // There is no fee of the buyer, so "no fee" is nothing.
        $this->put($url, ['open' => '1', 'price' => '৬০০', 'months' => '১২', 'no_fee' => '1'])->assertSessionHasErrors('open')->assertSessionDoesntHaveErrors('price');
        // Nobody has typed a discount yet.
        $this->put($url, ['open' => '1', 'price' => '600', 'months' => '12', 'provider_off' => '1'])->assertSessionHasErrors('open');
        $this->put($url, ['price' => '600', 'months' => '0'])->assertSessionHasErrors('months');
        $this->rules(['buyer_fee_on' => 1, 'buyer_fee_paisa' => 2000]);
        $this->put($url, ['open' => '1', 'price' => '৬০০', 'months' => '১২', 'no_fee' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([1, 60000, 12, true], [MemberSettings::get('open'), MemberSettings::get('price_paisa'), MemberSettings::get('months'), MemberSettings::selling()]);

        // The fee of the buyer ends elsewhere: the membership is not sold by itself.
        $this->rules([]);
        $this->assertFalse(MemberSettings::selling());
        $this->takes()->assertSessionHasErrors('buy');
        $this->signInAdmin(['support']);
        $this->get(route('admin.service_members.index'))->assertOk();
        $this->put($url, ['months' => '1'])->assertForbidden();
        $this->signInAdmin(['content']);
        $this->get(route('admin.service_members.index'))->assertForbidden();
    }

    public function test_a_person_takes_it_pays_by_hand_and_an_admin_matches_the_money(): void
    {
        $this->asBuyer()->get(route('account.service_membership'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('৳৬০০')->assertSee('HisabDali-র ফি লাগবে না')->assertDontSee('কিছু সেবাদাতার');
        $this->takes(seen: 50000)->assertSessionHasErrors('buy');
        $this->takes()->assertSessionHasNoErrors()->assertRedirect();
        $this->takes()->assertSessionHasNoErrors();
        $row = ServiceMembership::query()->sole();
        $this->assertSame([60000, 12, true, false, 'SM-26-000001', 'open'], [$row->total_paisa, $row->months, $row->no_fee, $row->provider_off, $row->number, $row->stage()]);
        $this->get(route('account.service_membership.receipt', $row))->assertNotFound();
        $this->assertNull(Members::of($this->buyer));

        $this->post(route('account.service_membership.pay', $row), $this->hand('bkmem55555'))->assertSessionHasNoErrors();
        $this->post(route('account.service_membership.pay', $row), $this->hand('BKMEM66666'))->assertSessionHasErrors('txn_id');
        $this->post(route('account.service_membership.cancel', $row))->assertSessionHasErrors();
        $this->assertTrue(SmsOrders::txnUsed('bkash', 'BKMEM55555'));

        $admin = $this->signInAdmin(['finance']);
        $this->get(route('admin.service_members.index'))->assertOk()->assertSee($row->number)->assertSee('BKMEM55555');
        $this->get(route('admin.service_members.show', $row))->assertOk()->assertSee('BKMEM55555');
        $this->patch(route('admin.service_members.approve', $row), ['amount_received' => '৫০০'])->assertSessionHasErrors('note');
        $this->patch(route('admin.service_members.approve', $row), ['amount_received' => '৬০০'])->assertSessionHasNoErrors();
        $this->patch(route('admin.service_members.approve', $row), ['amount_received' => '600'])->assertSessionHasErrors('state');
        $row->refresh();
        // Twelve months from today, today is the first day of them.
        $this->assertSame(['paid', '2026-12-27', '2027-12-26', 'running'], [$row->state, $row->starts_on->toDateString(), $row->ends_on->toDateString(), $row->stage()]);
        $this->assertStringContainsString('আপনি এখন সেবার সদস্য', $this->told());
        $this->assertTrue(Members::of($this->buyer)->is($row));
        $this->assertTrue(Members::of($this->buyer, null, '2027-12-26')->is($row));
        $this->assertNull(Members::of($this->buyer, null, '2027-12-27'));
        $this->assertNull(Members::of($this->buyer, null, '2026-12-26'));
        $this->asBuyer()->get(route('account.service_membership.receipt', $row))->assertOk()->assertSee('BKMEM55555')->assertSee('৬০০');
        $this->get(route('account.home'))->assertOk()->assertSee(route('account.service_membership'));

        // Somebody else finds nothing of it.
        $other = User::factory()->create();
        foreach (['show', 'receipt'] as $page) {
            $this->asBuyer($other)->get(route('account.service_membership.'.$page, $row))->assertNotFound();
        }
        $this->post(route('account.service_membership.pay', $row), $this->hand('BKMEM77777'))->assertNotFound();
    }

    public function test_the_next_one_starts_after_the_one_that_runs_and_only_one_waits(): void
    {
        $first = $this->member();
        $second = $this->member();
        $this->assertSame(['2027-12-27', '2028-12-26', 'ahead'], [$second->starts_on->toDateString(), $second->ends_on->toDateString(), $second->stage()]);
        $this->assertTrue(Members::of($this->buyer)->is($first));
        $this->takes()->assertSessionHasErrors('buy');
        $this->get(route('account.service_membership'))->assertOk()->assertSee('পরের মেয়াদও আপনার নেওয়া আছে')->assertDontSee('name="seen"', false);

        // The last day of a short month.
        MemberSettings::fake(['months' => 1] + self::ON);
        $this->travelTo(Carbon::parse('2027-01-31 10:00', 'Asia/Dhaka'));
        $this->assertSame(['2027-01-31', '2027-02-27'], [($row = $this->member(User::factory()->create()))->starts_on->toDateString(), $row->ends_on->toDateString()]);
    }

    public function test_who_may_not_buy(): void
    {
        $this->buyer->forceFill(['is_minor' => true])->save();
        $this->takes()->assertSessionHasErrors(['buy' => __('service_members.errors.minor')]);
        $this->get(route('account.service_membership'))->assertOk()->assertDontSee('name="seen"', false);
        $this->takes(User::factory()->create(['mobile_verified_at' => null]))->assertSessionHasErrors('buy');
        $this->assertDatabaseCount('service_memberships', 0);
        $this->freshAccess();
        auth('web')->logout();
        $this->get(route('account.service_membership'))->assertRedirect();
    }

    public function test_another_price_ends_an_order_that_is_not_paid_and_old_ones_end_by_themselves(): void
    {
        $this->takes();
        $old = ServiceMembership::query()->sole();
        MemberSettings::fake(['price_paisa' => 70000] + self::ON);
        $this->takes(seen: 60000)->assertSessionHasErrors('buy');
        $this->assertSame('open', $old->refresh()->state);
        $this->takes(seen: 70000)->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 2], [$old->refresh()->state, ServiceMembership::query()->count()]);

        $this->travelTo(now()->addDays(8));
        $this->assertSame(['stale' => 1, 'told' => 0], MemberOrders::run());
        $this->assertSame(0, ServiceMembership::query()->where('state', 'open')->count());
    }

    public function test_the_reminder_goes_once_and_not_to_somebody_who_has_the_next_one(): void
    {
        $row = $this->member();
        $other = User::factory()->create();
        $this->member($other);
        $this->member($other);
        $this->travelTo(Carbon::parse('2027-12-18 09:10', 'Asia/Dhaka'));
        $this->assertSame(0, MemberOrders::run()['told']);
        $this->travelTo(Carbon::parse('2027-12-19 09:10', 'Asia/Dhaka'));
        $this->assertSame([1, 0], [MemberOrders::run()['told'], MemberOrders::run()['told']]);
        $this->assertStringContainsString('সেবার সদস্যপদ শেষ হচ্ছে', $this->told());
        $this->assertStringNotContainsString('সেবার সদস্যপদ শেষ হচ্ছে', $this->told($other));
        $this->assertNotNull($row->refresh()->told_end_at);
        // Nothing starts again by itself.
        $this->travelTo(Carbon::parse('2027-12-27 09:10', 'Asia/Dhaka'));
        MemberOrders::run();
        $this->assertNull(Members::of($this->buyer));
        $this->assertSame(1, ServiceMembership::query()->where('user_id', $this->buyer->getKey())->count());
    }

    public function test_whole_months_that_have_not_begun_go_back_by_hand(): void
    {
        $row = $this->member();
        // The third month has begun: 9 of 12 are left, 600 / 12 * 9 = 450 taka; the last day is the end of the third month.
        $this->travelTo(Carbon::parse('2027-02-27 10:00', 'Asia/Dhaka'));
        $back = MemberOrders::unused($row);
        $this->assertSame([9, 45000, '2027-03-26'], [$back['months'], $back['paisa'], $back['until']->toDateString()]);
        $this->signInAdmin(['finance']);
        $this->get(route('admin.service_members.show', $row))->assertOk()->assertSee('৳৪৫০');
        $this->patch(route('admin.service_members.end', $row), ['seen' => '45000'])->assertSessionHasErrors('end_reason');
        $this->patch(route('admin.service_members.end', $row), ['end_reason' => 'তিনি আর চান না', 'seen' => '50000'])->assertSessionHasErrors('state');
        $this->patch(route('admin.service_members.give_back', $row), ['reference' => 'TRX-9911'])->assertSessionHasErrors('state');
        $this->patch(route('admin.service_members.end', $row), ['end_reason' => 'তিনি আর চান না', 'seen' => '45000'])->assertSessionHasNoErrors();
        $this->patch(route('admin.service_members.end', $row), ['end_reason' => 'তিনি আর চান না', 'seen' => '45000'])->assertSessionHasErrors('state');
        $row->refresh();
        $this->assertSame(['due', 45000, 9, '2027-03-26'], [$row->back_state, $row->back_paisa, $row->back_months, $row->ended_on->toDateString()]);
        $this->assertNotNull(Members::of($this->buyer, null, '2027-03-26'));
        $this->assertNull(Members::of($this->buyer, null, '2027-03-27'));
        $this->get(route('admin.service_members.index', ['show' => 'back']))->assertOk()->assertSee($row->number);
        $this->patch(route('admin.service_members.give_back', $row), ['reference' => 'TRX-9911'])->assertSessionHasNoErrors();
        $this->assertSame('done', $row->refresh()->back_state);
        $this->assertStringContainsString('TRX-9911', $this->told());
        $this->assertSame(['paisa' => 60000, 'back_paisa' => 45000, 'count' => 1, 'waiting' => 0, 'back' => 0], MemberOrders::overview(now()->subYear()));
        // A new one starts after the month that stays.
        $this->assertSame('2027-03-27', $this->member()->starts_on->toDateString());
    }

    public function test_the_newer_one_ends_first_and_nobody_decides_on_their_own(): void
    {
        [$first, $second] = [$this->member(), $this->member()];
        $admin = (string) User::factory()->create()->getKey();
        try {
            MemberOrders::end($first, 'কারণ আছে', 55000, $admin);
            $this->fail();
        } catch (MemberException $e) {
            $this->assertSame('newer_first', $e->reason);
        }
        // It never began: all of it goes back.
        $this->assertSame([12, 60000], [($b = MemberOrders::unused($second))['months'], $b['paisa']]);
        MemberOrders::end($second, 'কারণ আছে', 60000, $admin);
        $this->assertSame('over', $second->refresh()->stage());
        $this->assertNull(Members::of($this->buyer, null, '2027-12-27'));
        $this->assertTrue(MemberOrders::last((string) $this->buyer->getKey(), null)->is($first));

        try {
            MemberOrders::end($first, 'কারণ আছে', 55000, (string) $this->buyer->getKey());
            $this->fail();
        } catch (MemberException $e) {
            $this->assertSame('own_order', $e->reason);
        }
        $this->travelTo(Carbon::parse('2027-12-01 10:00', 'Asia/Dhaka'));
        $this->assertSame(0, MemberOrders::unused($first)['paisa']);
    }

    public function test_money_that_did_not_match_can_be_sent_again(): void
    {
        $this->takes();
        $row = ServiceMembership::query()->sole();
        $this->post(route('account.service_membership.pay', $row), $this->hand('BKMEM55555'));
        $this->signInAdmin(['finance']);
        $this->patch(route('admin.service_members.reject', $row), ['reject_reason' => 'এই নম্বরে টাকা আসেনি'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('এই নম্বরে টাকা আসেনি', $this->told());
        $this->asBuyer()->get(route('account.service_membership.show', $row))->assertOk()->assertSee('name="txn_id"', false);
        $this->post(route('account.service_membership.pay', $row), $this->hand('BKMEM55555'))->assertSessionHasErrors('txn_id');
        $this->post(route('account.service_membership.pay', $row), $this->hand('BKMEM55556'))->assertSessionHasNoErrors();
        // The settings themselves are untouched by all this.
        $this->assertTrue((bool) ServiceSettings::get('buyer_fee_on'));
        $this->assertTrue(Schema::hasTable('service_memberships'));
    }

    /** M26.04 (batch 49). */
    public function test_somebody_whose_age_nobody_asked_is_asked_first(): void
    {
        $this->buyer->forceFill(['age_asked_at' => null])->save();
        $this->takes()->assertSessionHasErrors(['buy' => __('service_members.errors.age')]);
        $this->assertDatabaseCount('service_memberships', 0);
        $this->flushSession();
        $this->actingAs($this->buyer->refresh(), 'web')->get(route('account.service_membership'))->assertRedirect(route('account.ask.show'));
    }
}
