<?php

namespace App\Modules\Billing\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Billing\Support\Subscriptions;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M32.10 Trial and subscription per business (SRS R1 Part 7 §7.14):
 * BR-M32.10-01 one trial per business, BR-M32.10-02 the status flow by
 * dates, the fee switch (off = nothing moves, nothing limited), payment,
 * closing, and no second trial for the same owner and type. Days are
 * passed in, so the tests do not depend on the clock. Written by hand in
 * batch 6; not run yet (no vendor/ in the build box).
 */
class SubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        FeeSettings::fake(['enabled' => true, 'trial_days' => 30, 'grace_days' => 7]);
        Subscriptions::flush();
    }

    protected function tearDown(): void
    {
        FeeSettings::flush();
        Subscriptions::flush();
        parent::tearDown();
    }

    private function business(string $name = 'করিম পোল্ট্রি ফার্ম', ?User $owner = null, string $type = 'poultry'): Business
    {
        $owner ??= User::factory()->create();
        // Made with the fee system off, so the test starts each row itself on the day it picks.
        $settings = FeeSettings::all();
        FeeSettings::fake(['enabled' => false] + $settings);
        $business = BusinessSetup::create($owner, ['name' => $name, 'type' => $type, 'district' => 'bogura', 'upazila' => 'শিবগঞ্জ']);
        FeeSettings::fake($settings);
        CurrentBusiness::clear();
        Subscriptions::flush();

        return $business;
    }

    public function test_nothing_happens_while_the_fee_system_is_off(): void
    {
        FeeSettings::fake(['enabled' => false]);
        $business = $this->business();

        $this->assertNull(Subscriptions::createFor($business));
        $this->assertSame(0, Subscriptions::turnOnForAll());
        $this->assertSame(['closed' => 0, 'grace' => 0, 'limited' => 0], Subscriptions::advance());
        $this->assertFalse(Subscriptions::limited($business));
        $this->assertNull(Subscriptions::notice($business));
    }

    public function test_a_new_business_gets_one_trial_and_the_business_date_follows(): void
    {
        $business = $this->business();
        $day = BillingSettings::today()->setDate(2027, 1, 1);

        $row = Subscriptions::createFor($business, $day);

        $this->assertSame(BusinessSubscription::TRIAL, $row->status);
        $this->assertSame('2027-01-01', $row->trial_starts_on->toDateString());
        $this->assertSame('2027-01-31', $row->trial_ends_on->toDateString());
        $this->assertNotNull($row->trial_used_at);
        $this->assertSame('2027-01-31', $business->refresh()->trial_ends_on->toDateString());

        // Asking again changes nothing: one row, one trial.
        $again = Subscriptions::createFor($business, $day->addDays(90));
        $this->assertSame($row->id, $again->id);
        $this->assertSame('2027-01-31', $again->trial_ends_on->toDateString());
        $this->assertSame(1, BusinessSubscription::query()->count());
        $this->assertTrue(AuditLog::query()->where('event', 'platform.billing.subscription.created')->exists());
    }

    public function test_status_moves_by_date_trial_grace_limited_and_payment_turns_it_back_on(): void
    {
        $business = $this->business();
        Subscriptions::createFor($business, BillingSettings::today()->setDate(2027, 1, 1)); // trial to 31 Jan

        // Last trial day: still trial.
        Subscriptions::advance(BillingSettings::today()->setDate(2027, 1, 31));
        $this->assertSame(BusinessSubscription::TRIAL, Subscriptions::for($business)->refresh()->status);

        // Next day: grace to 7 Feb.
        $this->assertSame(1, Subscriptions::advance(BillingSettings::today()->setDate(2027, 2, 1))['grace']);
        $row = BusinessSubscription::query()->firstOrFail();
        $this->assertSame(BusinessSubscription::GRACE, $row->status);
        $this->assertSame('2027-02-07', $row->grace_ends_on->toDateString());
        $this->assertFalse(Subscriptions::limited($business));

        // After grace: limited.
        Subscriptions::flush();
        $this->assertSame(1, Subscriptions::advance(BillingSettings::today()->setDate(2027, 2, 8))['limited']);
        Subscriptions::flush();
        $this->assertTrue(Subscriptions::limited($business));

        // Fee switched off: nothing is limited, the row stays as it is.
        FeeSettings::fake(['enabled' => false]);
        $this->assertFalse(Subscriptions::limited($business));
        FeeSettings::fake(['enabled' => true]);

        // Payment: active at once.
        $row = Subscriptions::activate($business, BillingSettings::today()->setDate(2027, 3, 10), 'basic', ['claim' => 'demo']);
        $this->assertSame(BusinessSubscription::ACTIVE, $row->status);
        $this->assertSame('basic', $row->plan);
        $this->assertNull($row->grace_ends_on);
        $this->assertFalse(Subscriptions::limited($business));

        // Paid period over: grace again.
        Subscriptions::advance(BillingSettings::today()->setDate(2027, 3, 11));
        $this->assertSame(BusinessSubscription::GRACE, $row->refresh()->status);
        $this->assertSame('2027-03-17', $row->grace_ends_on->toDateString());

        $this->assertSame(3, AuditLog::query()->where('event', 'platform.billing.subscription.status_changed')->count());
    }

    public function test_a_late_job_moves_through_every_step_it_missed(): void
    {
        $business = $this->business();
        Subscriptions::createFor($business, BillingSettings::today()->setDate(2027, 1, 1));

        $counts = Subscriptions::advance(BillingSettings::today()->setDate(2027, 3, 1));

        $this->assertSame(['closed' => 0, 'grace' => 1, 'limited' => 1], $counts);
        $this->assertSame(BusinessSubscription::LIMITED, BusinessSubscription::query()->firstOrFail()->status);
    }

    public function test_a_closed_business_closes_its_row_and_cannot_be_activated(): void
    {
        $business = $this->business();
        Subscriptions::createFor($business, BillingSettings::today()->setDate(2027, 1, 1));
        $business->forceFill(['status' => 'closed'])->save();

        $this->assertSame(1, Subscriptions::advance(BillingSettings::today()->setDate(2027, 1, 5))['closed']);
        $this->assertSame(BusinessSubscription::CLOSED, BusinessSubscription::query()->firstOrFail()->status);

        $this->expectException(\DomainException::class);
        Subscriptions::activate($business->refresh(), BillingSettings::today()->setDate(2027, 2, 5));
    }

    public function test_the_same_owner_reopening_the_same_type_gets_no_second_trial(): void
    {
        $owner = User::factory()->create();
        $old = $this->business('করিম পোল্ট্রি ফার্ম', $owner);
        Subscriptions::createFor($old, BillingSettings::today()->setDate(2027, 1, 1));
        $old->forceFill(['status' => 'closed'])->save();

        $new = $this->business('করিম পোল্ট্রি ফার্ম ২', $owner);
        $row = Subscriptions::createFor($new, BillingSettings::today()->setDate(2027, 2, 1));

        $this->assertSame(BusinessSubscription::GRACE, $row->status);
        $this->assertNull($row->trial_ends_on);
        $this->assertNull($row->trial_used_at);
        $this->assertSame('2027-02-08', $row->grace_ends_on->toDateString());

        // Another type of business of the same owner still gets its trial.
        $feed = $this->business('করিম ফিড হাউস', $owner, 'feed');
        $this->assertSame(BusinessSubscription::TRIAL, Subscriptions::createFor($feed, BillingSettings::today()->setDate(2027, 2, 1))->status);
    }

    public function test_the_owners_notice_follows_the_status(): void
    {
        $business = $this->business();
        $row = Subscriptions::createFor($business);

        $notice = Subscriptions::notice($business);
        $this->assertSame('info', $notice['tone']);
        $this->assertStringContainsString(\App\Support\Display::date($row->trial_ends_on), $notice['text']);

        $row->forceFill(['status' => BusinessSubscription::LIMITED])->save();
        Subscriptions::flush();
        $this->assertSame('stop', Subscriptions::notice($business)['tone']);
    }
}
