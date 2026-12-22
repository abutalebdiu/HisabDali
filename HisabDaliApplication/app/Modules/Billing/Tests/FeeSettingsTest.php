<?php

namespace App\Modules\Billing\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Setting;
use App\Models\User;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Billing\Support\Subscriptions;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M32.09 Fee system settings at /admin/billing/settings (SRS R1 Part 7
 * §7.13): starting values, the confirm words to switch on, limits, the
 * VAT and invoice sender, the audit with old and new values and the reason,
 * the trials that start when the fee system is switched on, and who may
 * change it. Written by hand in batch 6; not run yet (no vendor/ in the
 * build box).
 */
class FeeSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        FeeSettings::flush();
        Subscriptions::flush();
    }

    protected function tearDown(): void
    {
        FeeSettings::flush();
        Subscriptions::flush();
        parent::tearDown();
    }

    /** A full valid form with the starting values, Bangla digits in the numbers. */
    private function form(array $changes = []): array
    {
        return array_replace_recursive([
            'trial_days' => '৩০', 'grace_days' => '৭', 'invoice_mode' => 'per_owner', 'free_module_keys' => [],
            // Batch 10: plan names and prices are on the plans page (M32.01).
            'vat_percent' => '০', 'issuer_name' => FeeSettings::defaults()['issuer_name'], 'issuer_address' => '', 'issuer_bin' => '',
            // Batch 11: reminder days in one line; the discounts have their own page.
            'trial_remind_days' => '৭, ৩, ১', 'grace_remind_days' => '১', 'remind_sms' => '1',
            'change_reason' => 'মালিকের সাথে কথা বলে ঠিক করা',
        ], $changes);
    }

    private function business(string $name, string $mobile): Business
    {
        $owner = User::factory()->create(['mobile' => $mobile]);
        $business = BusinessSetup::create($owner, ['name' => $name, 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        CurrentBusiness::clear();

        return $business;
    }

    public function test_page_shows_the_starting_values_and_the_pilot_note(): void
    {
        $this->signInAdmin(['super']);

        $this->get(route('admin.billing_settings.edit'))
            ->assertOk()
            ->assertSee(__('billing_settings.title'))
            ->assertSee(__('billing_settings.pilot_note'))
            ->assertSee('name="confirm_text"', false)
            ->assertSee('name="vat_percent"', false)
            ->assertSee(route('admin.billing_plans.index'), false);

        $this->assertFalse(FeeSettings::enabled());
        $this->assertSame(30, FeeSettings::trialDays());
        $this->assertSame(7, FeeSettings::graceDays());
        $this->assertSame([0, 19900, 39900, 79900], array_column(FeeSettings::plans(), 'price_paisa'));
        $this->assertSame(17910, FeeSettings::priceFor('basic', 2));
        $this->assertSame(15920, FeeSettings::priceFor('basic', 3));
    }

    public function test_switching_on_needs_the_confirm_words_and_starts_every_trial(): void
    {
        $shop = $this->business('রহিম ট্রেডার্স', '+8801711000101');
        $closed = $this->business('পুরোনো দোকান', '+8801711000102');
        $closed->forceFill(['status' => 'closed'])->save();
        $this->signInAdmin(['super']);

        $this->put(route('admin.billing_settings.update'), $this->form(['enabled' => '1', 'confirm_text' => 'চালু']))
            ->assertSessionHasErrors('confirm_text');
        FeeSettings::flush();
        $this->assertFalse(FeeSettings::enabled());

        $this->put(route('admin.billing_settings.update'), $this->form(['enabled' => '1', 'confirm_text' => 'Turn On']))
            ->assertRedirect(route('admin.billing_settings.edit'))
            ->assertSessionHasNoErrors();

        FeeSettings::flush();
        $this->assertTrue(FeeSettings::enabled());
        $this->assertTrue(Setting::query()->find(FeeSettings::KEY)->value['enabled']);

        $row = BusinessSubscription::query()->where('business_id', $shop->id)->firstOrFail();
        $today = now('Asia/Dhaka')->toDateString();
        $this->assertSame(BusinessSubscription::TRIAL, $row->status);
        $this->assertSame($today, $row->trial_starts_on->toDateString());
        $this->assertSame(now('Asia/Dhaka')->addDays(30)->toDateString(), $row->trial_ends_on->toDateString());
        $this->assertNotNull($row->trial_used_at);
        $this->assertSame($row->trial_ends_on->toDateString(), $shop->refresh()->trial_ends_on->toDateString());
        // A closed business gets no row.
        $this->assertFalse(BusinessSubscription::query()->where('business_id', $closed->id)->exists());

        $log = AuditLog::query()->where('event', 'platform.billing.settings.updated')->latest('created_at')->firstOrFail();
        $this->assertSame([false, true], $log->changes['enabled']);
        $this->assertSame('মালিকের সাথে কথা বলে ঠিক করা', $log->meta['reason']);
        $this->assertNull($log->business_id);

        // Switching off needs no confirm words.
        $this->put(route('admin.billing_settings.update'), $this->form(['change_reason' => 'পাইলট আবার চালু']))
            ->assertSessionHasNoErrors();
        FeeSettings::flush();
        $this->assertFalse(FeeSettings::enabled());
    }

    public function test_values_are_saved_and_each_change_is_audited(): void
    {
        $this->signInAdmin(['super']);

        $this->put(route('admin.billing_settings.update'), $this->form([
            'vat_percent' => '১৫', 'issuer_bin' => '০০১২৩৪৫৬৭-০১০১',
            'grace_days' => '১০', 'trial_remind_days' => '৩ ১৪,৩',
            'free_module_keys' => ['agri.harvest'],
        ]))->assertSessionHasNoErrors();

        FeeSettings::flush();
        $this->assertSame(15.0, (float) FeeSettings::get('vat_percent'));
        $this->assertSame('001234567-0101', FeeSettings::get('issuer_bin'));
        $this->assertSame(10, FeeSettings::graceDays());
        $this->assertTrue(FeeSettings::isFree('agri.harvest'));
        $this->assertTrue(FeeSettings::isFree('core.ledger'));
        $this->assertFalse(FeeSettings::isFree('core.sales'));

        $changes = AuditLog::query()->where('event', 'platform.billing.settings.updated')->firstOrFail()->changes;
        $this->assertArrayHasKey('vat_percent', $changes);
        $this->assertSame([7, 10], $changes['grace_days']);
        $this->assertSame([14, 3], FeeSettings::get('trial_remind_days'));
        $this->assertSame(['7, 3, 1', '14, 3'], $changes['trial_remind_days']);
        // The discounts stay as they were.
        $this->assertSame(10, FeeSettings::discountFor(2));
        $this->assertArrayNotHasKey('trial_days', $changes);
    }

    public function test_bad_values_a_missing_reason_and_no_change_are_refused(): void
    {
        $this->signInAdmin(['super']);

        $this->put(route('admin.billing_settings.update'), $this->form([
            'trial_days' => '৪০০', 'grace_days' => '61', 'invoice_mode' => 'weekly',
            'free_module_keys' => ['core.ledger'], 'vat_percent' => '120', 'issuer_bin' => '12',
            'trial_remind_days' => '৭ দিন', 'change_reason' => 'ক',
        ]))->assertSessionHasErrors([
            'trial_days', 'grace_days', 'invoice_mode', 'free_module_keys.0', 'vat_percent', 'issuer_bin',
            'trial_remind_days', 'change_reason',
        ]);

        // At most five days, each up to 30.
        $this->put(route('admin.billing_settings.update'), $this->form(['trial_remind_days' => '৪৫']))->assertSessionHasErrors('trial_remind_days');

        // VAT needs the BIN.
        $this->put(route('admin.billing_settings.update'), $this->form(['vat_percent' => '১৫']))->assertSessionHasErrors('issuer_bin');

        $this->put(route('admin.billing_settings.update'), $this->form())
            ->assertSessionHasErrors(['change_reason' => __('billing_settings.errors.no_change')]);

        $this->assertNull(Setting::query()->find(FeeSettings::KEY));
    }

    public function test_a_new_trial_length_leaves_running_trials_alone(): void
    {
        $shop = $this->business('রহিম ট্রেডার্স', '+8801711000103');
        FeeSettings::fake(['enabled' => true]);
        $row = Subscriptions::createFor($shop);
        $end = $row->trial_ends_on->toDateString();

        FeeSettings::save(['enabled' => true, 'trial_days' => 60] + FeeSettings::all(), 'ঈদের অফার');

        $this->assertSame($end, $row->refresh()->trial_ends_on->toDateString());
        $this->assertSame(60, FeeSettings::trialDays());
    }

    public function test_finance_may_change_operations_may_only_look(): void
    {
        $this->signInAdmin(['operations']);
        $this->get(route('admin.billing_settings.edit'))->assertOk()->assertDontSee(__('billing_settings.save'));
        $this->put(route('admin.billing_settings.update'), $this->form(['grace_days' => '১০']))->assertForbidden();

        $this->signInAdmin(['finance']);
        $this->put(route('admin.billing_settings.update'), $this->form(['grace_days' => '১০']))->assertSessionHasNoErrors();

        $this->signInAdmin(['support']);
        $this->get(route('admin.billing_settings.edit'))->assertForbidden();
    }
}
