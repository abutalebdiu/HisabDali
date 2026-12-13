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
 * plan prices in paisa, the audit with old and new values and the reason,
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
            'plans' => [
                'free' => ['name_bn' => 'ফ্রি', 'name_en' => 'Free', 'price' => '০'],
                'basic' => ['name_bn' => 'বেসিক', 'name_en' => 'Basic', 'price' => '১৯৯'],
                'standard' => ['name_bn' => 'স্ট্যান্ডার্ড', 'name_en' => 'Standard', 'price' => '৩৯৯'],
                'pro' => ['name_bn' => 'প্রো', 'name_en' => 'Pro', 'price' => '৭৯৯'],
            ],
            'multi_discount_enabled' => '1', 'second_business_discount' => '১০', 'third_business_discount' => '২০',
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
            ->assertSee('name="plans[basic][price]"', false);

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

    public function test_prices_are_saved_in_paisa_and_each_change_is_audited(): void
    {
        $this->signInAdmin(['super']);

        $this->put(route('admin.billing_settings.update'), $this->form([
            'plans' => ['basic' => ['price' => '২৪৯.৫০'], 'pro' => ['name_bn' => 'প্রো প্লাস']],
            'grace_days' => '১০',
            'free_module_keys' => ['agri.harvest'],
        ]))->assertSessionHasNoErrors();

        FeeSettings::flush();
        $this->assertSame(24950, FeeSettings::plan('basic')['price_paisa']);
        $this->assertSame('প্রো প্লাস', FeeSettings::plan('pro')['name_bn']);
        $this->assertSame(10, FeeSettings::graceDays());
        $this->assertTrue(FeeSettings::isFree('agri.harvest'));
        $this->assertTrue(FeeSettings::isFree('core.ledger'));
        $this->assertFalse(FeeSettings::isFree('core.sales'));

        $changes = AuditLog::query()->where('event', 'platform.billing.settings.updated')->firstOrFail()->changes;
        $this->assertSame([19900, 24950], $changes['plans.basic.price_paisa']);
        $this->assertSame([7, 10], $changes['grace_days']);
        $this->assertArrayNotHasKey('trial_days', $changes);
    }

    public function test_bad_values_a_missing_reason_and_no_change_are_refused(): void
    {
        $this->signInAdmin(['super']);

        $this->put(route('admin.billing_settings.update'), $this->form([
            'trial_days' => '৪০০', 'grace_days' => '61', 'invoice_mode' => 'weekly',
            'free_module_keys' => ['core.ledger'], 'plans' => ['basic' => ['price' => '-5']],
            'second_business_discount' => '101', 'change_reason' => 'ক',
        ]))->assertSessionHasErrors([
            'trial_days', 'grace_days', 'invoice_mode', 'free_module_keys.0', 'plans.basic.price',
            'second_business_discount', 'change_reason',
        ]);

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

    public function test_finance_and_operations_may_look_but_only_super_may_change_until_the_billing_keys_exist(): void
    {
        $this->signInAdmin(['finance']);
        $this->get(route('admin.billing_settings.edit'))->assertOk()->assertDontSee(__('billing_settings.save'));
        $this->put(route('admin.billing_settings.update'), $this->form(['grace_days' => '১০']))->assertForbidden();

        $this->signInAdmin(['support']);
        $this->get(route('admin.billing_settings.edit'))->assertForbidden();
    }
}
