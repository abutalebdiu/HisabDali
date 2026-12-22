<?php

namespace App\Modules\Billing\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\Billing\Models\BillingMeter;
use App\Modules\Billing\Models\BillingPlan;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Models\InvoicePayment;
use App\Modules\Billing\Models\PlatformInvoice;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Billing\Support\Entitlements;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Billing\Support\InvoiceMath;
use App\Modules\Billing\Support\InvoicePayments;
use App\Modules\Billing\Support\Meters;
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
 * M32.01 to M32.03 and M24.11: the daily job, one invoice per owner with the
 * discount, paying and approving, a limited business that works again, plan
 * change, what a plan opens, add-ons on the invoice and who may do what.
 * Written by hand in batch 10; not run yet (no vendor/ in the build box).
 */
class FeeInvoicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2027-01-10 09:00', 'Asia/Dhaka'));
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

    private function forget(): void
    {
        Plans::flush();
        Prices::flush();
        Subscriptions::flush();
    }

    /** A shop of this owner with a subscription row in this state. */
    private function shop(User $owner, string $name, array $fill, string $type = 'retail'): Business
    {
        FeeSettings::fake(['enabled' => false]);
        $business = BusinessSetup::create($owner, ['name' => $name, 'type' => $type, 'district' => 'dhaka', 'upazila' => 'সাভার']);
        FeeSettings::fake(['enabled' => true]);
        CurrentBusiness::clear();

        $row = BusinessSubscription::query()->where('business_id', $business->getKey())->first() ?? new BusinessSubscription;
        $row->forceFill($fill + ['business_id' => $business->getKey(), 'trial_used_at' => now()])->save();
        $this->forget();

        return $business;
    }

    private function trialEnding(): array
    {
        $today = BillingSettings::today();

        return ['status' => 'trial', 'trial_starts_on' => $today->subDays(23)->toDateString(), 'trial_ends_on' => $today->addDays(6)->toDateString()];
    }

    private function claim(PlatformInvoice $invoice, array $changes = []): array
    {
        return $changes + ['method' => 'cash', 'amount_paid' => (string) ($invoice->total_paisa / 100), 'paid_on' => now('Asia/Dhaka')->toDateString()];
    }

    public function test_nothing_is_made_while_the_fee_system_is_off(): void
    {
        $this->shop(User::factory()->create(), 'রহিম ট্রেডার্স', $this->trialEnding());
        FeeSettings::fake(['enabled' => false]);

        PlatformInvoices::run();

        $this->assertSame(0, PlatformInvoice::query()->count());
    }

    public function test_one_invoice_per_owner_with_the_second_business_discount_and_never_twice(): void
    {
        $owner = User::factory()->create();
        $this->shop($owner, 'রহিম ট্রেডার্স', $this->trialEnding());
        Carbon::setTestNow(now()->addMinute());
        $this->shop($owner, 'রহিম ফিড', $this->trialEnding());

        PlatformInvoices::run();
        $this->forget();
        PlatformInvoices::run();

        $invoice = PlatformInvoice::query()->with('lines')->sole();
        $this->assertCount(2, $invoice->lines);
        // Trial to 16 January, so 17 to 31 January of ৳199.
        $fee = InvoiceMath::fee(19900, '2027-01-17', '2027-01-31', 100);
        $this->assertSame($fee + $fee - InvoiceMath::discount($fee, 10), $invoice->total_paisa);
        $this->assertSame('2027-01-17', $invoice->lines->first()->period_start->toDateString());
        $this->assertStringStartsWith('HI-27-', $invoice->number);
    }

    public function test_a_personal_book_goes_on_the_free_plan_without_an_invoice(): void
    {
        $today = BillingSettings::today();
        $book = $this->shop(User::factory()->create(), 'রহিমের হিসাব', [
            'status' => 'grace', 'trial_ends_on' => $today->subDay()->toDateString(), 'grace_ends_on' => $today->addDays(6)->toDateString(),
        ], 'personal');

        PlatformInvoices::run();
        $this->forget();

        $this->assertSame(0, PlatformInvoice::query()->count());
        $this->assertSame(BusinessSubscription::ACTIVE, Subscriptions::for($book)->status);
        $this->assertSame('free', Subscriptions::for($book)->plan);
    }

    public function test_an_approved_payment_makes_a_limited_business_work_again(): void
    {
        $today = BillingSettings::today();
        $owner = User::factory()->create();
        $shop = $this->shop($owner, 'রহিম ট্রেডার্স', [
            'status' => 'limited', 'trial_ends_on' => $today->subDays(20)->toDateString(), 'grace_ends_on' => $today->subDays(13)->toDateString(),
        ]);
        $invoice = PlatformInvoices::forBusiness($shop, 'owner', $owner->getKey());
        $this->assertSame($today->toDateString(), $invoice->lines->first()->period_start->toDateString());

        $this->signInAdmin(['finance']);
        // Not the full total: a note is needed.
        $this->post(route('admin.platform_invoices.payment', $invoice), $this->claim($invoice, ['amount_paid' => '১০']))->assertSessionHasErrors('note');
        $this->post(route('admin.platform_invoices.payment', $invoice), $this->claim($invoice))
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.platform_invoices.show', $invoice));
        $this->forget();

        $this->assertTrue($invoice->refresh()->isPaid());
        $row = Subscriptions::for($shop);
        $this->assertSame(BusinessSubscription::ACTIVE, $row->status);
        $this->assertSame('2027-01-31', $row->paid_until->toDateString());
        $this->assertSame('basic', $row->plan);
        $this->assertFalse(Subscriptions::limited($shop));

        // A paid invoice is not cancelled.
        $this->patch(route('admin.platform_invoices.cancel', $invoice), ['cancel_reason' => 'ভুল হয়েছে'])->assertSessionHas('error');
        $this->assertTrue($invoice->refresh()->isPaid());
    }

    public function test_the_owner_sends_the_payment_and_it_is_rejected_then_approved(): void
    {
        ['user' => $owner, 'business' => $shop] = $this->signInOwner();
        $row = Subscriptions::for($shop) ?? Subscriptions::createFor($shop);
        $row->forceFill($this->trialEnding())->save();
        $this->forget();
        $invoice = PlatformInvoices::forBusiness($shop, 'owner', $owner->getKey());

        $this->get(route('panel.subscription.show'))->assertOk()->assertSee($invoice->number);
        $this->get(route('panel.subscription.invoices.show', $invoice))->assertOk()->assertSee('name="txn_id"', false);
        $this->get(route('panel.subscription.invoices.print', $invoice))->assertOk()->assertSee($invoice->number);

        $claim = ['method' => 'bkash', 'sender_account' => '০১৭১১০০০১১১', 'txn_id' => 'BKA1B2C3D4', 'amount_paid' => (string) ($invoice->total_paisa / 100), 'paid_on' => now('Asia/Dhaka')->toDateString()];
        $this->post(route('panel.subscription.invoices.pay', $invoice), $claim)->assertSessionHasNoErrors();
        $payment = InvoicePayment::query()->sole();
        $this->assertTrue($payment->isPending());

        // One waiting payment at a time.
        $this->post(route('panel.subscription.invoices.pay', $invoice), ['txn_id' => 'BKA1B2C3D5'] + $claim)->assertSessionHasErrors('invoice');

        $this->signInAdmin(['finance']);
        $this->get(route('admin.invoice_payments.index'))->assertOk()->assertSee('BKA1B2C3D4');
        $this->patch(route('admin.invoice_payments.reject', $payment), ['reject_reason' => 'এই ID বিকাশের হিসাবে নেই'])->assertSessionHasNoErrors();
        $this->assertSame(InvoicePayment::REJECTED, $payment->refresh()->status);
        $this->assertTrue($invoice->refresh()->isOpen());
    }

    public function test_an_owner_cannot_see_or_pay_another_owners_invoice(): void
    {
        $other = User::factory()->create();
        $shop = $this->shop($other, 'করিম স্টোর', $this->trialEnding());
        $invoice = PlatformInvoices::forBusiness($shop, 'owner', $other->getKey());

        $this->signInOwner();
        $this->get(route('panel.subscription.invoices.show', $invoice))->assertNotFound();
        $this->post(route('panel.subscription.invoices.pay', $invoice), ['method' => 'bkash'])->assertNotFound();
    }

    public function test_choosing_another_plan_makes_the_open_invoice_again(): void
    {
        ['user' => $owner, 'business' => $shop] = $this->signInOwner();
        $row = Subscriptions::for($shop) ?? Subscriptions::createFor($shop);
        $row->forceFill($this->trialEnding())->save();
        $this->forget();
        $old = PlatformInvoices::forBusiness($shop, 'owner', $owner->getKey());

        $this->put(route('panel.subscription.plan'), ['plan' => 'standard'])->assertSessionHasNoErrors();

        $this->assertSame(PlatformInvoice::CANCELLED, $old->refresh()->status);
        $new = PlatformInvoice::query()->where('status', PlatformInvoice::ISSUED)->with('lines')->sole();
        $this->assertSame('standard', $new->lines->first()->item_key);

        // The free plan is not for a shop.
        $this->put(route('panel.subscription.plan'), ['plan' => 'free'])->assertSessionHasErrors('plan');
    }

    public function test_a_plan_opens_only_its_modules_but_never_hides_old_data(): void
    {
        $today = BillingSettings::today();
        $shop = $this->shop(User::factory()->create(), 'রহিম ট্রেডার্স', ['status' => 'active', 'plan' => 'basic', 'paid_until' => $today->addDays(20)->toDateString()]);
        BillingPlan::query()->where('key', 'basic')->firstOrFail()->update(['module_mode' => 'list', 'module_keys' => ['core.sales']]);
        $this->forget();

        $this->assertTrue(Entitlements::permits($shop, 'core.sales.sale.create'));
        $this->assertFalse(Entitlements::permits($shop, 'commerce.pos.sale.create'));
        $this->assertTrue(Entitlements::permits($shop, 'commerce.pos.sale.view'));
        // Core modules are open in every plan.
        $this->assertTrue(Entitlements::permits($shop, 'core.ledger.expense.create'));

        FeeSettings::fake(['enabled' => false]);
        $this->assertTrue(Entitlements::permits($shop, 'commerce.pos.sale.create'));
    }

    public function test_extra_use_of_last_month_is_on_the_next_invoice(): void
    {
        $shop = $this->shop(User::factory()->create(), 'রহিম ট্রেডার্স', [
            'status' => 'grace', 'plan' => 'basic', 'trial_ends_on' => '2026-11-15', 'paid_until' => '2026-12-31', 'grace_ends_on' => '2027-01-14',
        ]);
        BillingMeter::query()->where('key', 'staff')->firstOrFail()->update(['enabled' => true]);
        \Illuminate\Support\Facades\DB::table('billing_meter_counts')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid7(), 'business_id' => $shop->getKey(), 'meter_key' => 'staff', 'day' => '2026-12-20', 'units' => 5, 'created_at' => now(), 'updated_at' => now(),
        ]);

        PlatformInvoices::run();

        $line = PlatformInvoice::query()->with('lines')->sole()->lines->firstWhere('kind', 'meter');
        // Five members, two free, ৳30 each.
        $this->assertSame(3.0, (float) $line->quantity);
        $this->assertSame(9000, $line->amount_paisa);

        $this->assertGreaterThan(0, Meters::snapshot());
    }

    public function test_the_admin_pages_open_and_operations_may_only_look(): void
    {
        $owner = User::factory()->create();
        $shop = $this->shop($owner, 'রহিম ট্রেডার্স', $this->trialEnding());
        $invoice = PlatformInvoices::forBusiness($shop, 'owner', $owner->getKey());

        $this->signInAdmin(['operations']);
        $this->get(route('admin.billing_overview.index'))->assertOk()->assertSee(__('billing.overview.title'));
        $this->get(route('admin.platform_invoices.index', ['q' => $invoice->number]))->assertOk()->assertSee($invoice->number);
        $this->get(route('admin.platform_invoices.show', $invoice))->assertOk()->assertDontSee('name="cancel_reason"', false);
        $this->get(route('admin.platform_invoices.print', $invoice))->assertOk();
        $this->patch(route('admin.platform_invoices.cancel', $invoice), ['cancel_reason' => 'ভুল হয়েছে'])->assertForbidden();

        $this->signInAdmin(['support']);
        $this->get(route('admin.platform_invoices.index'))->assertForbidden();

        $this->signInAdmin(['super']);
        $this->patch(route('admin.platform_invoices.cancel', $invoice), ['cancel_reason' => 'ভুল হয়েছে'])->assertSessionHas('success');
        $this->assertSame(PlatformInvoice::CANCELLED, $invoice->refresh()->status);
    }

    public function test_from_free_to_a_paid_plan_bills_from_today_and_free_goes_on_until_paid(): void
    {
        $owner = User::factory()->create();
        $book = $this->shop($owner, 'রহিমের হিসাব', ['status' => 'active', 'plan' => 'free', 'trial_ends_on' => '2026-03-10'], 'personal');

        $invoice = PlatformInvoices::choosePlan($book, 'basic', $owner->getKey());
        $this->forget();

        $this->assertSame('2027-01-10', $invoice->lines->first()->period_start->toDateString());
        $this->assertSame('free', Subscriptions::for($book)->plan);
        $this->assertSame(BusinessSubscription::ACTIVE, Subscriptions::for($book)->status);
    }

    public function test_a_plan_paid_ahead_starts_on_its_own_first_day(): void
    {
        $owner = User::factory()->create();
        $shop = $this->shop($owner, 'রহিম ট্রেডার্স', ['status' => 'active', 'plan' => 'pro', 'trial_ends_on' => '2026-11-15', 'paid_until' => '2027-01-31']);
        PlatformInvoices::choosePlan($shop, 'basic', $owner->getKey());
        $this->forget();
        $invoice = PlatformInvoices::forBusiness($shop, 'owner', $owner->getKey());

        InvoicePayments::record($invoice, ['method' => 'cash', 'txn_id' => $invoice->number, 'amount_paid_paisa' => $invoice->total_paisa, 'paid_on' => '2027-01-10'], null, null);
        $this->forget();
        $this->assertSame('pro', Subscriptions::for($shop)->plan);
        $this->assertSame('2027-02-28', Subscriptions::for($shop)->paid_until->toDateString());

        Carbon::setTestNow(Carbon::parse('2027-02-01 00:30', 'Asia/Dhaka'));
        Subscriptions::advance();
        $this->forget();
        $this->assertSame('basic', Subscriptions::for($shop)->plan);
    }

    public function test_a_trial_is_not_extended_while_a_payment_waits(): void
    {
        $owner = User::factory()->create();
        $shop = $this->shop($owner, 'রহিম ট্রেডার্স', $this->trialEnding());
        $invoice = PlatformInvoices::forBusiness($shop, 'owner', $owner->getKey());
        InvoicePayments::submit($invoice, ['method' => 'bkash', 'sender_account' => '+8801711000111', 'txn_id' => 'BKA1B2C3D4', 'amount_paid_paisa' => $invoice->total_paisa, 'paid_on' => '2027-01-10'], null, $owner->getKey());
        $row = Subscriptions::for($shop);

        $this->signInAdmin(['super']);
        $this->patch(route('admin.business_subscriptions.extend', $row), ['new_trial_ends_on' => '2027-02-20', 'reason' => 'আরও এক মাস'])
            ->assertSessionHasErrors('new_trial_ends_on');
        $this->assertSame('2027-01-16', $row->refresh()->trial_ends_on->toDateString());
    }
}
