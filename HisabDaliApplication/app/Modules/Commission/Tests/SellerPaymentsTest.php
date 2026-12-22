<?php

namespace App\Modules\Commission\Tests;

use App\Models\Voucher;
use App\Modules\Commission\Models\SellerPayment;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Notifications\Models\Notification;
use App\Modules\SmsPurchases\Support\SmsOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M18.09 A payment sent by the seller, the admin's answer, cash written down, and the expense in the seller's books. Added by hand (batch 14). */
class SellerPaymentsTest extends TestCase
{
    use CommissionTestSetup;
    use RefreshDatabase;

    public function test_the_seller_sends_and_the_admin_approves_what_came_in(): void
    {
        Storage::fake('local');
        $this->owe(11);
        $payment = $this->send(['screenshot' => UploadedFile::fake()->image('paid.jpg')]);
        $this->assertSame(['pending', 'BK7A2C9X1Q', 1100, '3344', 'seller'], [$payment->status, $payment->txn_id, $payment->amount_paid_paisa, $payment->sender_last4, $payment->source]);
        $this->assertSame(1100, $this->balance());
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee(__('seller_dues.pay.waiting', ['amount' => '৳১১.০০']), false)->assertDontSee(__('seller_dues.pay.claim'));

        // One waits at a time.
        $this->post(route('panel.seller_dues.pay'), $this->claim(['txn_id' => 'BK7A2C9X2Q']))->assertSessionHas('error');
        $this->assertSame(1, SellerPayment::query()->count());

        $this->asAdmin(['finance']);
        $this->get(route('admin.seller_payments.index'))->assertOk()->assertSee('BK7A2C9X1Q');
        $this->get(route('admin.seller_payments.show', $payment))->assertOk()->assertSee(__('sms_payments.approve_button'));
        $this->get(route('admin.seller_payments.screenshot', $payment))->assertOk();
        // Another sum than the seller wrote needs a note.
        $to = route('admin.seller_payments.approve', $payment);
        $this->patch($to, ['amount_received' => '১০'])->assertSessionHasErrors('note');
        $this->patch($to, ['amount_received' => '১০', 'note' => 'চার্জ কেটেছে', 'txn_id_corrected' => 'BK7A2C9X9Q'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $payment->refresh();
        $this->assertSame(['approved', 1000, 'BK7A2C9X9Q', 'BK7A2C9X1Q'], [$payment->status, $payment->amount_received_paisa, $payment->txn_id, $payment->txn_id_claimed]);
        $this->assertSame([100, -1000], [$this->balance(), $this->kinds()['payment']]);
        $this->patch($to, ['amount_received' => '11'])->assertSessionHasErrors('status');
        $this->assertSame(100, $this->balance());
        $this->get(route('admin.seller_payments.index', ['show' => 'approved', 'q' => 'bk7a2c9x9q']))->assertOk()->assertSee('BK7A2C9X9Q');
    }

    public function test_a_refused_payment_changes_nothing_and_the_seller_reads_why(): void
    {
        $this->owe(11);
        $payment = $this->send();
        $this->asAdmin();
        $this->patch(route('admin.seller_payments.reject', $payment), [])->assertSessionHasErrors('reject_reason');
        $this->patch(route('admin.seller_payments.reject', $payment), ['reject_reason' => 'এই টাকা আসেনি'])->assertSessionHasNoErrors();
        $this->assertSame(['rejected', 1100], [$payment->refresh()->status, $this->balance()]);
        $this->asSeller();
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee('এই টাকা আসেনি')->assertSee(__('seller_dues.pay.claim'));
        $this->send(['txn_id' => 'BK7A2C9X2Q']);
    }

    public function test_a_transaction_id_counts_once_on_the_whole_platform(): void
    {
        $this->owe(11);
        $payment = $this->send();
        $this->assertTrue(SmsOrders::txnUsed('bkash', 'BK7A2C9X1Q'));
        $this->assertFalse(SmsOrders::txnUsed('nagad', 'BK7A2C9X1Q'));
        $this->asAdmin();
        $this->patch(route('admin.seller_payments.reject', $payment), ['reject_reason' => 'মেলেনি'])->assertSessionHasNoErrors();
        $this->asSeller();
        $this->post(route('panel.seller_dues.pay'), $this->claim())->assertSessionHasErrors('txn_id');
        // A wrong form of the ID, a wrong mobile number, a day that is still to come, nothing paid.
        $this->post(route('panel.seller_dues.pay'), $this->claim(['txn_id' => 'AB1', 'sender_account' => '12345', 'paid_on' => now('Asia/Dhaka')->addDays(2)->toDateString(), 'amount_paid' => '০']))
            ->assertSessionHasErrors(['sender_account', 'paid_on', 'amount_paid']);
        $this->post(route('panel.seller_dues.pay'), $this->claim(['txn_id' => 'AB1']))->assertSessionHasErrors('txn_id');
        $this->post(route('panel.seller_dues.pay'), $this->claim(['method' => 'cash']))->assertSessionHasErrors('method');
    }

    public function test_the_admin_writes_down_cash_already_received(): void
    {
        $this->owe(500);
        $this->asAdmin();
        $this->post(route('admin.seller_dues.record', $this->business), ['method' => 'cash', 'amount_paid' => '৩০০', 'txn_id' => '', 'paid_on' => now('Asia/Dhaka')->toDateString()])->assertSessionHasNoErrors()->assertSessionHas('success');
        $payment = SellerPayment::query()->sole();
        $this->assertSame(['approved', 'admin', 20000], [$payment->status, $payment->source, $this->balance()]);
        $this->assertStringStartsWith('CASH-', $payment->txn_id);
        $this->get(route('admin.seller_dues.show', $this->business))->assertOk()->assertSee($payment->txn_id);
    }

    public function test_an_approved_payment_becomes_an_expense_with_one_press(): void
    {
        $this->owe(11);
        $payment = $this->send();
        $pickers = CategoryVouchers::pickers('expense');
        $form = ['category' => (string) array_key_first($pickers['categories']), 'payment_account' => $this->cash];
        $to = route('panel.seller_dues.expense', $payment);
        $this->post($to, $form)->assertSessionHas('error');
        $this->asAdmin();
        $this->patch(route('admin.seller_payments.approve', $payment), ['amount_received' => '11'])->assertSessionHasNoErrors();
        $this->asSeller();
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee(__('seller_dues.expense.button'));
        $this->post($to, ['category' => 'x'] + $form)->assertSessionHasErrors('category');
        $this->post($to, $form)->assertSessionHasNoErrors()->assertSessionHas('success');
        $voucher = Voucher::query()->findOrFail($payment->refresh()->expense_voucher_id);
        $this->assertSame([1100, 'BK7A2C9X1Q'], [(int) $voucher->total_paisa, $voucher->meta['receipt_no'] ?? null]);
        $this->post($to, $form)->assertSessionHas('error');
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee($voucher->number);
    }

    public function test_another_business_sees_and_touches_nothing(): void
    {
        $this->owe(11);
        $payment = $this->send();
        $this->seller();
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertDontSee('BK7A2C9X1Q');
        $this->post(route('panel.seller_dues.expense', $payment), [])->assertNotFound();
        // Somebody who only looks cannot say a payment was made.
        $this->signInStaff($this->business, 'viewer');
        $this->post(route('panel.seller_dues.pay'), [])->assertForbidden();
        $this->asAdmin(['operations']);
        $this->get(route('admin.seller_payments.show', $payment))->assertOk()->assertDontSee('01711223344')->assertDontSee(__('sms_payments.approve_button'));
        $this->patch(route('admin.seller_payments.approve', $payment), ['amount_received' => '11'])->assertForbidden();
        $this->get(route('admin.seller_payments.screenshot', $payment))->assertForbidden();
        $this->assertSame(1100, $this->balance());
    }
}
