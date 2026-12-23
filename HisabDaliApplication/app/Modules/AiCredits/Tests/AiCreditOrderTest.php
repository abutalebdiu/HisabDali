<?php

namespace App\Modules\AiCredits\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Modules\Ai\Tests\AiTestSetup;
use App\Modules\AiCredits\Models\AiCreditEntry;
use App\Modules\AiCredits\Models\AiCreditOrder;
use App\Modules\AiCredits\Models\AiCreditPack;
use App\Modules\AiCredits\Models\AiCreditPayment;
use App\Modules\AiCredits\Support\AiCreditOrders;
use App\Modules\AiCredits\Support\AiCreditSettings;
use App\Modules\AiCredits\Support\AiCreditWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M32.07 Buying AI credit in the panel and checking the payment in the
 * admin: the total from the server, one use of a transaction ID, credit
 * added once on approval, reject, take back, cancel by age, receipt only
 * when paid, other businesses' orders hidden, only the owner buys. Written
 * by hand in batch 11; not run yet (no vendor/ in the build box). Needs the
 * core.billing.ai_credit.* rows in Permissions.
 */
class AiCreditOrderTest extends TestCase
{
    use AiCreditTestSetup;
    use AiTestSetup;
    use RefreshDatabase;

    private Business $business;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->aiSetUp();
        AiCreditSettings::fake([]);
        ['business' => $this->business, 'user' => $this->owner] = $this->aiOwner();
    }

    protected function tearDown(): void
    {
        AiCreditSettings::flush();
        $this->aiTearDown();
        parent::tearDown();
    }

    private function fresh(AiCreditOrder $order): AiCreditOrder
    {
        return AiCreditOrder::withoutGlobalScope('business')->findOrFail($order->getKey());
    }

    private function form(array $over = []): array
    {
        return array_merge([
            'method' => 'bkash',
            'sender_account' => '০১৭১১০০০০০১',
            'txn_id' => 'bk9 abc 1234',
            'amount_paid' => '২০০',
            'paid_on' => now('Asia/Dhaka')->toDateString(),
        ], $over);
    }

    public function test_the_owner_orders_and_the_total_and_bonus_come_from_the_server(): void
    {
        $pack = $this->pack(100, 10, 10000);

        $this->post(route('panel.ai_credits.store'), ['pack_id' => $pack->getKey(), 'quantity' => '২'])->assertRedirect()->assertSessionHasNoErrors();

        $order = AiCreditOrder::query()->sole();
        $this->assertSame(20000, (int) $order->total_paisa);
        $this->assertSame(220, (int) $order->credits_total);
        $this->assertMatchesRegularExpression('/^CB-\d{2}-00001$/', $order->number);
        $this->assertSame(0, AiCreditWallet::balance($this->business));

        $this->post(route('panel.ai_credits.store'), ['pack_id' => $pack->getKey(), 'quantity' => '1', 'total' => '1'])->assertSessionHasErrors('total');
        $this->post(route('panel.ai_credits.store'), ['pack_id' => $pack->getKey(), 'quantity' => '11'])->assertSessionHasErrors('quantity');
        $old = $this->pack(500, 0, 5000, AiCreditPack::ARCHIVED);
        $this->post(route('panel.ai_credits.store'), ['pack_id' => $old->getKey(), 'quantity' => '1'])->assertSessionHasErrors('pack_id');
    }

    public function test_nothing_is_sold_while_selling_is_off_or_ai_is_off(): void
    {
        $pack = $this->pack();

        AiCreditSettings::fake(['selling' => false]);
        $this->post(route('panel.ai_credits.store'), ['pack_id' => $pack->getKey(), 'quantity' => '1']);
        AiCreditSettings::fake([]);
        $this->enableAi($this->business, false);
        $this->post(route('panel.ai_credits.store'), ['pack_id' => $pack->getKey(), 'quantity' => '1'])->assertSessionHas('error');

        $this->assertSame(0, AiCreditOrder::query()->count());
    }

    public function test_payment_details_are_cleaned_and_an_id_is_used_once(): void
    {
        $order = $this->order($this->business, $this->owner, null, 2);

        $this->post(route('panel.ai_credits.pay', $order), $this->form())->assertSessionHasNoErrors()->assertSessionHas('success');
        $payment = AiCreditPayment::query()->sole();
        $this->assertSame('BK9ABC1234', $payment->txn_id);
        $this->assertSame('0001', $payment->sender_last4);

        // One waiting payment per order, and the ID is used up for other orders too.
        $this->post(route('panel.ai_credits.pay', $order), $this->form(['txn_id' => 'BK9ABC1299']))->assertSessionHasErrors('order');
        $next = $this->order($this->business, $this->owner);
        $this->post(route('panel.ai_credits.pay', $next), $this->form())->assertSessionHasErrors('txn_id');
        $this->assertFalse(AiCreditOrders::cancel($order, null));
    }

    public function test_approval_adds_the_credit_once(): void
    {
        $order = $this->order($this->business, $this->owner, $this->pack(100, 10, 10000));
        $payment = $this->payment($order, $this->owner);
        $this->signInAdmin(['finance']);

        $this->patch(route('admin.ai_credit_payments.approve', $payment), ['amount_received' => '90'])->assertSessionHasErrors('amount_received');
        $this->patch(route('admin.ai_credit_payments.approve', $payment), ['amount_received' => '১০০'])
            ->assertRedirect(route('admin.ai_credit_payments.show', $payment))->assertSessionHas('success');

        $this->assertSame(AiCreditOrder::PAID, $this->fresh($order)->status);
        $this->assertSame(110, AiCreditWallet::balance($this->business));
        $this->assertTrue(AuditLog::query()->where('event', 'platform.billing.ai_credit_payment.approved')->exists());

        $this->patch(route('admin.ai_credit_payments.approve', $payment), ['amount_received' => '100'])->assertSessionHasErrors('status');
        $this->assertSame(110, AiCreditWallet::balance($this->business));
        $this->assertSame(1, AiCreditEntry::withoutGlobalScope('business')->where('reason', AiCreditEntry::BUY)->count());
    }

    public function test_a_rejected_payment_can_be_sent_again(): void
    {
        $order = $this->order($this->business, $this->owner);
        $payment = $this->payment($order, $this->owner);
        $this->signInAdmin(['finance']);

        $this->patch(route('admin.ai_credit_payments.reject', $payment), ['reject_reason' => ''])->assertSessionHasErrors('reject_reason');
        $this->patch(route('admin.ai_credit_payments.reject', $payment), ['reject_reason' => 'এই আইডির টাকা পাওয়া যায়নি'])->assertSessionHas('success');

        $this->assertSame(0, AiCreditWallet::balance($this->business));
        $this->assertTrue($this->fresh($order)->canPay());
        $this->assertTrue(AiCreditOrders::txnUsed('bkash', 'BK9ABC1234'));
    }

    public function test_taking_back_a_paid_order_leaves_the_used_credit_and_never_goes_below_zero(): void
    {
        $order = $this->order($this->business, $this->owner);
        $payment = $this->payment($order, $this->owner);
        $this->assertTrue(AiCreditOrders::approve($payment, 10000, false, null, null, null));
        AiCreditWallet::spend($this->business, 'entry_draft');
        $this->signInAdmin(['super']);

        $this->patch(route('admin.ai_credit_payments.reverse', $payment), ['reverse_reason' => ''])->assertSessionHasErrors('reverse_reason');
        $this->patch(route('admin.ai_credit_payments.reverse', $payment), ['reverse_reason' => 'বিকাশে টাকা ফেরত গেছে'])->assertSessionHas('success');

        $this->assertSame(0, AiCreditWallet::balance($this->business));
        $row = $this->fresh($order);
        $this->assertSame(AiCreditOrder::REVERSED, $row->status);
        $this->assertSame(99, (int) $row->credits_taken_back);
        $this->assertNull(AiCreditOrders::reverse($row, 'আবার', null));
    }

    public function test_an_old_order_without_payment_details_is_cancelled(): void
    {
        $old = $this->order($this->business, $this->owner);
        $waiting = $this->order($this->business, $this->owner);
        $this->payment($waiting, $this->owner);

        $this->travel(8)->days();
        $new = $this->order($this->business, $this->owner);

        $this->assertSame(1, AiCreditOrders::cancelStale());
        $this->assertSame(AiCreditOrder::CANCELLED, $this->fresh($old)->status);
        $this->assertSame(AiCreditOrder::AWAITING, $this->fresh($waiting)->status);
        $this->assertSame(AiCreditOrder::AWAITING, $this->fresh($new)->status);
    }

    public function test_the_receipt_is_only_for_a_paid_order(): void
    {
        $order = $this->order($this->business, $this->owner);
        $this->get(route('panel.ai_credits.receipt', $order))->assertNotFound();

        AiCreditOrders::approve($this->payment($order, $this->owner), 10000, false, null, null, null);
        $this->get(route('panel.ai_credits.receipt', $order))->assertOk()->assertSee($order->number)->assertSee('BK9ABC1234');
        $this->get(route('panel.ai_credits.show', $order))->assertOk()->assertSee(__('ai_credits.receipt_button'));
    }

    public function test_other_businesses_and_staff_are_kept_out(): void
    {
        $order = $this->order($this->business, $this->owner);

        $this->signInStaff($this->business, 'manager');
        $this->post(route('panel.ai_credits.store'), ['pack_id' => $order->pack_id, 'quantity' => '1'])->assertForbidden();

        $this->aiOwner();
        $this->get(route('panel.ai_credits.show', $order))->assertNotFound();
        $this->post(route('panel.ai_credits.pay', $order), $this->form())->assertNotFound();
        $this->post(route('panel.ai_credits.cancel', $order))->assertNotFound();
        $this->assertSame(AiCreditOrder::AWAITING, $this->fresh($order)->status);
    }
}
