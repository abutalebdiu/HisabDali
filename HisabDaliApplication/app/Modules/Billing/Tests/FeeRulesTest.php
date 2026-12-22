<?php

namespace App\Modules\Billing\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\Billing\Models\BillingPriceRule;
use App\Modules\Billing\Models\BillingReminder;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Models\PlatformInvoice;
use App\Modules\Billing\Support\BillingException;
use App\Modules\Billing\Support\FeeReminders;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Billing\Support\InvoicePayments;
use App\Modules\Billing\Support\PlatformInvoices;
use App\Modules\Billing\Support\Plans;
use App\Modules\Billing\Support\Prices;
use App\Modules\Billing\Support\Subscriptions;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * M32.06, M32.11 to M32.13 with the database: price rules on a bill, months
 * at once, the reminders, a limited business and more time, and the discount
 * page. The rules themselves are in PriceRuleMathTest. Written by hand in
 * batch 11; not run yet (no vendor/ in the build box).
 */
class FeeRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->at('2027-01-10');
        FeeSettings::fake(['enabled' => true]);
        $this->forget();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        FeeSettings::flush();
        $this->forget();
        parent::tearDown();
    }

    private function at(string $day): void
    {
        Carbon::setTestNow(Carbon::parse($day.' 09:10', 'Asia/Dhaka'));
    }

    private function forget(): void
    {
        Plans::flush();
        Prices::flush();
        Subscriptions::flush();
    }

    private function shop(array $fill, ?User $owner = null, string $type = 'retail'): Business
    {
        FeeSettings::fake(['enabled' => false]);
        $business = BusinessSetup::create($owner ?? User::factory()->create(), ['name' => 'রহিম ট্রেডার্স', 'type' => $type, 'district' => 'dhaka', 'upazila' => 'সাভার']);
        FeeSettings::fake(['enabled' => true]);
        CurrentBusiness::clear();
        $row = BusinessSubscription::query()->where('business_id', $business->getKey())->first() ?? new BusinessSubscription;
        $row->forceFill($fill + ['business_id' => $business->getKey(), 'trial_used_at' => now()])->save();
        $this->forget();

        return $business;
    }

    private function limitedShop(?User $owner = null): Business
    {
        return $this->shop(['status' => 'limited', 'plan' => 'basic', 'trial_ends_on' => '2026-12-26', 'grace_ends_on' => '2027-01-02'], $owner);
    }

    private function pay(PlatformInvoice $invoice, string $day): void
    {
        InvoicePayments::record($invoice, ['method' => 'cash', 'txn_id' => $invoice->number, 'amount_paid_paisa' => $invoice->total_paisa, 'paid_on' => $day], null, null);
        $this->forget();
    }

    public function test_the_bill_uses_the_rule_of_the_first_day_of_the_period(): void
    {
        BillingPriceRule::create(['kind' => 'fee', 'business_type' => 'retail', 'plan_key' => 'basic', 'price_paisa' => 14900, 'starts_on' => '2027-02-01', 'note' => 'দোকানের দাম']);
        $shop = $this->shop(['status' => 'active', 'plan' => 'basic', 'trial_ends_on' => '2026-12-01', 'paid_until' => '2027-01-31']);

        $this->assertSame(19900, Prices::fee(Plans::find('basic'), 'retail', '2027-01-31'));
        $invoice = PlatformInvoices::forBusiness($shop, 'owner', null);
        $this->assertSame(['2027-02-01', 14900, 14900], [$invoice->lines[0]->period_start->toDateString(), $invoice->lines[0]->unit_price_paisa, $invoice->lines[0]->amount_paisa]);
    }

    public function test_a_module_with_a_price_has_its_own_line_only_when_it_is_on_and_not_free(): void
    {
        BillingPriceRule::create(['kind' => 'module', 'module_key' => 'commerce.pos', 'price_paisa' => 10000, 'starts_on' => '2027-01-01', 'note' => 'POS আলাদা']);
        $shop = $this->shop(['status' => 'active', 'plan' => 'basic', 'trial_ends_on' => '2026-12-01', 'paid_until' => '2027-01-31']);
        $on = \App\Modules\Reports\Support\ModuleSwitch::on($shop, 'commerce.pos');

        $lines = PlatformInvoices::feeLines($shop, Plans::find('basic'), \Carbon\CarbonImmutable::parse('2027-02-01'));
        $this->assertSame($on ? ['plan', 'module'] : ['plan'], array_column($lines, 'kind'));

        FeeSettings::fake(['enabled' => true, 'free_module_keys' => ['commerce.pos']]);
        $this->assertCount(1, PlatformInvoices::feeLines($shop, Plans::find('basic'), \Carbon\CarbonImmutable::parse('2027-02-01')));
    }

    public function test_twelve_months_at_once_give_two_free_and_an_unknown_period_is_refused(): void
    {
        $shop = $this->shop(['status' => 'active', 'plan' => 'basic', 'trial_ends_on' => '2026-12-01', 'paid_until' => '2027-01-31']);

        try {
            PlatformInvoices::forBusiness($shop, 'owner', null, null, 5);
            $this->fail('Five months are not offered.');
        } catch (BillingException $e) {
            $this->assertSame('term_not_offered', $e->reason);
        }

        $invoice = PlatformInvoices::forBusiness($shop, 'owner', null, null, 12);
        $this->assertSame('2028-01-31', $invoice->lines[0]->period_end->toDateString());
        $this->assertSame(199000, $invoice->lines[0]->amount_paisa);

        $this->pay($invoice, '2027-01-10');
        $this->assertSame('2028-01-31', Subscriptions::for($shop)->paid_until->toDateString());
    }

    public function test_the_owner_is_reminded_once_per_step_and_a_missed_day_is_made_up(): void
    {
        $owner = User::factory()->create();
        $shop = $this->shop(['status' => 'trial', 'trial_starts_on' => '2026-12-18', 'trial_ends_on' => '2027-01-17'], $owner);

        $this->assertSame(['sent' => 1, 'sms' => 1, 'failed' => 0], FeeReminders::run());
        $this->assertSame(0, FeeReminders::run()['sent']);
        // Nothing ran on the 14th; two days left still means the step of three.
        $this->at('2027-01-15');
        $this->assertSame(1, FeeReminders::run()['sent']);
        $this->at('2027-01-16');
        FeeReminders::run();

        $this->assertSame([7, 3, 1], BillingReminder::query()->where('business_id', $shop->getKey())->orderBy('sent_at')->orderByDesc('step')->pluck('step')->all());
        $this->assertDatabaseHas('notifications', ['user_id' => $owner->getKey(), 'type' => 'billing.trial_ending']);
        // HisabDali pays: nothing in the business's own SMS book.
        $this->assertDatabaseMissing('sms_messages', ['business_id' => $shop->getKey()]);
    }

    public function test_nobody_is_reminded_while_fees_are_off_or_a_payment_waits(): void
    {
        $owner = User::factory()->create();
        $shop = $this->shop(['status' => 'trial', 'trial_ends_on' => '2027-01-11'], $owner);
        FeeSettings::fake(['enabled' => false]);
        $this->assertSame(0, FeeReminders::run()['sent']);

        FeeSettings::fake(['enabled' => true, 'remind_sms' => false]);
        $invoice = PlatformInvoices::forBusiness($shop, 'owner', $owner->getKey());
        InvoicePayments::submit($invoice, ['method' => 'bkash', 'sender_account' => '+8801711000111', 'txn_id' => 'BKA1B2C3D4', 'amount_paid_paisa' => $invoice->total_paisa, 'paid_on' => '2027-01-10'], null, $owner->getKey());
        $this->assertSame(0, FeeReminders::run()['sent']);
    }

    public function test_a_limited_business_views_but_gets_the_pay_page_in_place_of_a_form(): void
    {
        ['business' => $shop] = $this->signInOwner();
        $row = Subscriptions::for($shop) ?? Subscriptions::createFor($shop);
        $row->forceFill(['status' => 'limited', 'plan' => 'basic', 'trial_starts_on' => '2026-11-26', 'trial_ends_on' => '2026-12-26', 'grace_ends_on' => '2027-01-02'])->save();
        $this->forget();

        $this->get(route('panel.expenses.index'))->assertOk();
        $this->get(route('panel.expenses.create'))->assertRedirect(route('panel.subscription.limited'));
        $this->get(route('panel.subscription.limited'))->assertOk()->assertSee(__('billing.limited_page.title'))->assertSee(__('billing.pay_now'));
        $this->post(route('panel.expenses.store'), [])->assertSessionHas('error');
        $this->post(route('panel.subscription.invoice'), [])->assertSessionHasNoErrors();
        $this->assertSame(1, PlatformInvoice::query()->count());

        $this->signInStaff($shop, 'data_entry');
        $this->get(route('panel.subscription.limited'))->assertOk()->assertSee(__('billing.limited_page.staff'))->assertDontSee(__('billing.pay_now'));
    }

    public function test_more_time_opens_the_business_and_gives_back_the_lost_days_when_it_pays(): void
    {
        $shop = $this->limitedShop();
        $row = Subscriptions::for($shop);
        $this->signInAdmin(['finance']);

        $this->patch(route('admin.business_subscriptions.more_time', $row), ['more_until' => '2027-03-15', 'more_reason' => 'টাকা আসছে'])->assertSessionHasErrors('more_until');
        $this->patch(route('admin.business_subscriptions.more_time', $row), ['more_until' => '২০২৭-০১-২০', 'more_reason' => 'টাকা আসছে'])->assertSessionHasNoErrors();
        $this->forget();

        $row = Subscriptions::for($shop);
        // Limited from 3 to 9 January.
        $this->assertSame(['grace', '2027-01-20', '2026-12-27', 7], [$row->status, $row->grace_ends_on->toDateString(), $row->grace_starts_on->toDateString(), (int) $row->lost_days]);
        $this->assertFalse(Subscriptions::limited($shop));

        $invoice = PlatformInvoices::forBusiness($shop, 'owner', null);
        $end = $invoice->lines[0]->period_end;
        $this->pay($invoice, '2027-01-10');
        $this->assertSame($end->copy()->addDays(7)->toDateString(), Subscriptions::for($shop)->paid_until->toDateString());
        $this->assertSame(0, (int) Subscriptions::for($shop)->lost_days);
    }

    public function test_a_business_is_not_limited_while_its_payment_waits(): void
    {
        $owner = User::factory()->create();
        $shop = $this->shop(['status' => 'grace', 'plan' => 'basic', 'trial_ends_on' => '2027-01-02', 'grace_starts_on' => '2027-01-03', 'grace_ends_on' => '2027-01-09'], $owner);
        $invoice = PlatformInvoices::forBusiness($shop, 'owner', $owner->getKey());
        InvoicePayments::submit($invoice, ['method' => 'bkash', 'sender_account' => '+8801711000111', 'txn_id' => 'BKA1B2C3D4', 'amount_paid_paisa' => $invoice->total_paisa, 'paid_on' => '2027-01-09'], null, $owner->getKey());

        $this->assertSame(0, Subscriptions::advance()['limited']);
        $this->forget();
        $this->assertSame('grace', Subscriptions::for($shop)->status);
    }

    public function test_a_limited_business_does_not_raise_the_discount_of_the_next_one(): void
    {
        $owner = User::factory()->create();
        $this->limitedShop($owner);
        Carbon::setTestNow(now()->addMinute());
        $second = $this->shop(['status' => 'active', 'plan' => 'basic', 'trial_ends_on' => '2026-12-01', 'paid_until' => '2027-01-31'], $owner);
        Carbon::setTestNow(now()->addMinute());
        $third = $this->shop(['status' => 'active', 'plan' => 'basic', 'trial_ends_on' => '2026-12-01', 'paid_until' => '2027-01-31'], $owner);

        $this->assertSame([1, 2], [PlatformInvoices::position($second), PlatformInvoices::position($third)]);
    }

    public function test_the_discount_page_saves_steps_and_terms_in_bangla_digits(): void
    {
        FeeSettings::flush();
        $this->signInAdmin(['super']);
        $this->get(route('admin.billing_discounts.edit'))->assertOk()->assertSee('name="steps[0][from]"', false);
        $form = ['multi_discount_enabled' => '1', 'steps' => [['from' => '৫', 'percent' => '৩০'], ['from' => '২', 'percent' => '১৫'], ['from' => '', 'percent' => '']],
            'terms' => [['months' => '৩', 'percent' => '৫', 'free_months' => '']], 'change_reason' => 'নতুন ছাড়'];

        $this->put(route('admin.billing_discounts.update'), ['terms' => [['months' => '3', 'percent' => '5', 'free_months' => '1']]] + $form)->assertSessionHasErrors('terms.0.percent');
        $this->put(route('admin.billing_discounts.update'), ['steps' => [['from' => '1', 'percent' => '10']]] + $form)->assertSessionHasErrors('steps.0.from');
        $this->put(route('admin.billing_discounts.update'), $form)->assertSessionHasNoErrors();
        FeeSettings::flush();

        $this->assertSame([0, 15, 15, 30], array_map(fn ($n) => FeeSettings::discountFor($n), [1, 2, 4, 5]));
        $this->assertSame(['months' => 3, 'percent' => 5.0, 'free_months' => 0], FeeSettings::term(3));
        $this->assertNull(FeeSettings::term(12));
        $this->put(route('admin.billing_discounts.update'), $form)->assertSessionHasErrors('change_reason');
    }
}
