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
 * M32.10 admin pages (/admin/billing/subscriptions: list, filters, details,
 * trial extension with its rules and audit) and the owner's page
 * /panel/subscription. Written by hand in batch 6 (in place of the
 * generated CRUD test: there is no add, edit or delete); not run yet (no
 * vendor/ in the build box).
 */
class BusinessSubscriptionPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        FeeSettings::fake(['enabled' => true]);
        Subscriptions::flush();
    }

    protected function tearDown(): void
    {
        FeeSettings::flush();
        Subscriptions::flush();
        parent::tearDown();
    }

    private function row(string $name, array $fill): BusinessSubscription
    {
        $owner = User::factory()->create();
        // Made with the fee system off, so no row is started for it before this one.
        FeeSettings::fake(['enabled' => false]);
        $business = BusinessSetup::create($owner, ['name' => $name, 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        FeeSettings::fake(['enabled' => true]);
        CurrentBusiness::clear();

        $row = new BusinessSubscription;
        $row->forceFill($fill + ['business_id' => $business->getKey(), 'trial_used_at' => now()])->save();

        return $row;
    }

    public function test_the_list_filters_by_status_ending_date_and_name(): void
    {
        $today = BillingSettings::today();
        $this->row('রহিম ট্রেডার্স', ['status' => 'trial', 'trial_starts_on' => $today->subDays(25)->toDateString(), 'trial_ends_on' => $today->addDays(5)->toDateString()]);
        $this->row('রোকসানা ফিড হাউস', ['status' => 'trial', 'trial_starts_on' => $today->toDateString(), 'trial_ends_on' => $today->addDays(30)->toDateString()]);
        $this->row('শাহানা ডেইরি', ['status' => 'limited', 'trial_ends_on' => $today->subDays(20)->toDateString(), 'grace_ends_on' => $today->subDays(13)->toDateString()]);
        $this->signInAdmin(['super']);

        $this->get(route('admin.business_subscriptions.index'))
            ->assertOk()->assertSee('রহিম ট্রেডার্স')->assertSee('শাহানা ডেইরি');

        $this->get(route('admin.business_subscriptions.index', ['status' => 'limited']))
            ->assertOk()->assertSee('শাহানা ডেইরি')->assertDontSee('রহিম ট্রেডার্স');

        $this->get(route('admin.business_subscriptions.index', ['within' => 7]))
            ->assertOk()->assertSee('রহিম ট্রেডার্স')->assertDontSee('রোকসানা ফিড হাউস');

        $this->get(route('admin.business_subscriptions.index', ['q' => 'রোকসানা']))
            ->assertOk()->assertSee('রোকসানা ফিড হাউস')->assertDontSee('শাহানা ডেইরি');
    }

    public function test_extending_a_trial_moves_the_date_and_is_audited(): void
    {
        $today = BillingSettings::today();
        $row = $this->row('রহিম ট্রেডার্স', ['status' => 'grace', 'trial_starts_on' => $today->subDays(33)->toDateString(), 'trial_ends_on' => $today->subDays(3)->toDateString(), 'grace_ends_on' => $today->addDays(4)->toDateString()]);
        $this->signInAdmin(['super']);

        $this->get(route('admin.business_subscriptions.show', $row))->assertOk()->assertSee('name="new_trial_ends_on"', false);

        $new = $today->addDays(30)->toDateString();
        $this->patch(route('admin.business_subscriptions.extend', $row), ['new_trial_ends_on' => strtr($new, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']), 'reason' => 'মেলায় নতুন, আরও এক মাস'])
            ->assertRedirect(route('admin.business_subscriptions.show', $row))
            ->assertSessionHasNoErrors();

        $row->refresh();
        $this->assertSame(BusinessSubscription::TRIAL, $row->status);
        $this->assertSame($new, $row->trial_ends_on->toDateString());
        $this->assertNull($row->grace_ends_on);
        $this->assertSame($new, Business::query()->find($row->business_id)->trial_ends_on->toDateString());

        $log = AuditLog::query()->where('event', 'platform.billing.trial.extended')->firstOrFail();
        $this->assertSame('মেলায় নতুন, আরও এক মাস', $log->meta['reason']);
        $this->assertSame([BusinessSubscription::GRACE, BusinessSubscription::TRIAL], $log->changes['status']);
    }

    public function test_extension_rules(): void
    {
        $today = BillingSettings::today();
        $trial = $this->row('রহিম ট্রেডার্স', ['status' => 'trial', 'trial_starts_on' => $today->toDateString(), 'trial_ends_on' => $today->addDays(20)->toDateString()]);
        $active = $this->row('করিম পোল্ট্রি ফার্ম', ['status' => 'active', 'paid_until' => $today->addDays(20)->toDateString()]);
        $this->signInAdmin(['super']);

        // Not after the current end.
        $this->patch(route('admin.business_subscriptions.extend', $trial), ['new_trial_ends_on' => $today->addDays(20)->toDateString(), 'reason' => 'আরও সময়'])
            ->assertSessionHasErrors('new_trial_ends_on');
        // More than today + 365 days.
        $this->patch(route('admin.business_subscriptions.extend', $trial), ['new_trial_ends_on' => $today->addDays(366)->toDateString(), 'reason' => 'আরও সময়'])
            ->assertSessionHasErrors('new_trial_ends_on');
        // No reason.
        $this->patch(route('admin.business_subscriptions.extend', $trial), ['new_trial_ends_on' => $today->addDays(40)->toDateString(), 'reason' => ''])
            ->assertSessionHasErrors('reason');
        // Only in trial or grace.
        $this->patch(route('admin.business_subscriptions.extend', $active), ['new_trial_ends_on' => $today->addDays(40)->toDateString(), 'reason' => 'আরও সময়'])
            ->assertSessionHasErrors('new_trial_ends_on');

        $this->assertSame($today->addDays(20)->toDateString(), $trial->refresh()->trial_ends_on->toDateString());
        $this->assertSame(BusinessSubscription::ACTIVE, $active->refresh()->status);
        $this->assertSame(0, AuditLog::query()->where('event', 'platform.billing.trial.extended')->count());
    }

    public function test_finance_may_look_but_only_super_may_extend_until_the_billing_keys_exist(): void
    {
        $today = BillingSettings::today();
        $row = $this->row('রহিম ট্রেডার্স', ['status' => 'trial', 'trial_ends_on' => $today->addDays(5)->toDateString()]);

        $this->signInAdmin(['finance']);
        $this->get(route('admin.business_subscriptions.index'))->assertOk();
        $this->get(route('admin.business_subscriptions.show', $row))->assertOk()->assertDontSee('name="new_trial_ends_on"', false);
        $this->patch(route('admin.business_subscriptions.extend', $row), ['new_trial_ends_on' => $today->addDays(40)->toDateString(), 'reason' => 'আরও সময়'])
            ->assertForbidden();

        $this->signInAdmin(['support']);
        $this->get(route('admin.business_subscriptions.index'))->assertForbidden();
    }

    public function test_the_owner_page_says_free_in_the_pilot_and_shows_the_trial_when_on(): void
    {
        ['business' => $business] = $this->signInOwner();

        FeeSettings::fake(['enabled' => false]);
        $this->get(route('panel.subscription.show'))->assertOk()->assertSee(__('billing.pilot'));

        FeeSettings::fake(['enabled' => true]);
        $row = Subscriptions::createFor($business);
        $this->get(route('panel.subscription.show'))
            ->assertOk()
            ->assertSee(__('billing.trial_until', ['date' => \App\Support\Display::date($row->trial_ends_on)]))
            ->assertSee('৳১৯৯.০০');
    }

    public function test_staff_without_the_key_cannot_open_the_owner_page(): void
    {
        ['business' => $business] = $this->signInOwner();
        $this->signInStaff($business, 'data_entry');

        $this->get(route('panel.subscription.show'))->assertForbidden();
    }
}
