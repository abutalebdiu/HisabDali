<?php

namespace App\Modules\SmsPurchases\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Modules\Sms\Models\SmsWalletEntry;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\SmsPacks\Models\SmsPack;
use App\Modules\SmsPurchases\Models\PaymentClaim;
use App\Modules\SmsPurchases\Models\SmsOrder;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M32.04 Manual payment check (admin): the queue, approve adds the SMS at
 * once with reason "purchase" (once only), the amount must be the order
 * total unless marked less/more with a note, reject with a reason the
 * business sees, a corrected transaction ID keeps the business's one, and
 * who may decide (SRS R1 Part 7 §7.11; BR-M32.04-01 to -03). Written by
 * hand in batch 5; not run yet (no vendor/ in the build box). Needs the Sms
 * module (Agent G) for the wallet.
 */
class PaymentClaimTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private SmsOrder $order;

    private PaymentClaim $claim;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $owner = User::factory()->create();
        $this->business = BusinessSetup::create($owner, ['name' => 'রহিম ট্রেডার্স', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        CurrentBusiness::clear();

        $pack = new SmsPack(['name_bn' => '১০০০ SMS', 'name_en' => '1000 SMS', 'sms_count' => 1000, 'valid_days' => 0, 'sort' => 0]);
        $pack->forceFill(['price_paisa' => 38000, 'status' => SmsPack::ACTIVE])->save();

        $this->order = SmsOrders::place($this->business, $pack, 1, $owner->getKey());
        $this->claim = SmsOrders::claim($this->order, [
            'method' => 'bkash', 'sender_account' => '+8801711000001', 'txn_id' => 'BK9ABC1234',
            'amount_paid_paisa' => 38000, 'paid_on' => now('Asia/Dhaka')->toDateString(),
        ], null, $owner->getKey());
    }

    public function test_the_queue_shows_waiting_claims_with_the_account_masked_for_viewers(): void
    {
        $this->signInAdmin(['finance']);

        $this->get(route('admin.sms_payments.index'))->assertOk()->assertSee('রহিম ট্রেডার্স')->assertSee('BK9ABC1234');
        $this->get(route('admin.sms_payments.show', $this->claim))->assertOk()->assertSee('••••0001')->assertDontSee('01711000001');
    }

    public function test_approve_adds_the_sms_once_and_is_audited(): void
    {
        $this->signInAdmin(['super']);

        $this->patch(route('admin.sms_payments.approve', $this->claim), ['amount_received' => '৩৮০'])
            ->assertRedirect(route('admin.sms_payments.show', $this->claim))->assertSessionHas('success');

        $this->assertSame(PaymentClaim::APPROVED, $this->claim->fresh()->status);
        $order = SmsOrder::withoutGlobalScope('business')->findOrFail($this->order->getKey());
        $this->assertSame(SmsOrder::PAID, $order->status);
        $this->assertSame(1000, (int) $order->balance_after);
        $this->assertSame(1000, SmsWallet::balance($this->business));

        $entry = SmsWalletEntry::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->sole();
        $this->assertSame('purchase', $entry->reason);
        $this->assertTrue(AuditLog::query()->where('event', 'platform.billing.payment.approved')->exists());

        // A second approve finds it decided: no second credit.
        $this->patch(route('admin.sms_payments.approve', $this->claim), ['amount_received' => '380'])->assertSessionHasErrors('status');
        $this->assertSame(1000, SmsWallet::balance($this->business));
    }

    public function test_a_different_amount_needs_the_tick_and_a_note(): void
    {
        $this->signInAdmin(['super']);

        $this->patch(route('admin.sms_payments.approve', $this->claim), ['amount_received' => '300'])->assertSessionHasErrors('amount_received');
        $this->patch(route('admin.sms_payments.approve', $this->claim), ['amount_received' => '300', 'amount_mismatch' => '1'])->assertSessionHasErrors('mismatch_note');
        $this->assertSame(0, SmsWallet::balance($this->business));

        $this->patch(route('admin.sms_payments.approve', $this->claim), ['amount_received' => '300', 'amount_mismatch' => '1', 'mismatch_note' => 'বাকি ৮০ টাকা পরে দেবে বলেছে'])
            ->assertSessionHasNoErrors();
        $claim = $this->claim->fresh();
        $this->assertSame(30000, (int) $claim->amount_received_paisa);
        $this->assertTrue($claim->amount_mismatch);
    }

    public function test_a_corrected_transaction_id_keeps_the_one_the_business_gave(): void
    {
        $this->signInAdmin(['super']);

        $this->patch(route('admin.sms_payments.approve', $this->claim), ['amount_received' => '380', 'txn_id_corrected' => 'bk9abc1235'])->assertSessionHasNoErrors();

        $claim = $this->claim->fresh();
        $this->assertSame('BK9ABC1235', $claim->txn_id);
        $this->assertSame('BK9ABC1234', $claim->txn_id_claimed);
        $this->assertTrue(SmsOrders::txnUsed('bkash', 'BK9ABC1234'));
    }

    public function test_reject_needs_a_reason_and_the_business_can_send_again(): void
    {
        $this->signInAdmin(['super']);

        $this->patch(route('admin.sms_payments.reject', $this->claim), ['reject_reason' => ''])->assertSessionHasErrors('reject_reason');
        $this->patch(route('admin.sms_payments.reject', $this->claim), ['reject_reason' => 'এই আইডির টাকা পাওয়া যায়নি'])->assertSessionHas('success');

        $claim = $this->claim->fresh();
        $this->assertSame(PaymentClaim::REJECTED, $claim->status);
        $this->assertSame(0, SmsWallet::balance($this->business));
        $this->assertTrue(AuditLog::query()->where('event', 'platform.billing.payment.rejected')->exists());

        $order = SmsOrder::withoutGlobalScope('business')->findOrFail($this->order->getKey());
        $this->assertSame(SmsOrder::AWAITING, $order->status);
        $this->assertTrue($order->canClaim());
        // The rejected ID stays used (BR-M32.04-01).
        $this->assertTrue(SmsOrders::txnUsed('bkash', 'BK9ABC1234'));
    }

    public function test_finance_cannot_decide_and_support_cannot_open(): void
    {
        // Stand-in key admin.settings.update (super only) until admin.billing.payment.approve is added for finance.
        $this->signInAdmin(['finance']);
        $this->patch(route('admin.sms_payments.approve', $this->claim), ['amount_received' => '380'])->assertForbidden();

        $this->signInAdmin(['support']);
        $this->get(route('admin.sms_payments.index'))->assertForbidden();
        $this->assertSame(PaymentClaim::PENDING, $this->claim->fresh()->status);
    }
}
