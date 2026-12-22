<?php

namespace App\Modules\SmsPurchases\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Modules\SmsPacks\Models\SmsPack;
use App\Modules\SmsPurchases\Models\PaymentClaim;
use App\Modules\SmsPurchases\Models\SmsOrder;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M32.08 Buy an SMS pack and M32.04 send the payment details, business
 * panel: the total is worked out on the server, transaction ID format and
 * one use per method, cancel, the money receipt only once paid, other
 * businesses' orders hidden, stale orders cancelled (SRS R1 Part 7 §7.11,
 * §7.12; BR-M32.08-01, -02; BR-M32.04-01). Written by hand in batch 5; not
 * run yet (no vendor/ in the build box). Needs the core.billing.sms.* rows
 * in Permissions (see the batch report) so the owner may open the pages.
 */
class SmsPurchaseTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private string $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        ['business' => $this->business, 'user' => $user] = $this->signInOwner();
        $this->userId = (string) $user->getKey();
    }

    private function pack(int $count = 500, int $pricePaisa = 20000, string $status = SmsPack::ACTIVE): SmsPack
    {
        $pack = new SmsPack(['name_bn' => $count.' এসএমএস', 'name_en' => $count.' SMS', 'sms_count' => $count, 'valid_days' => 0, 'sort' => 0]);
        $pack->forceFill(['price_paisa' => $pricePaisa, 'status' => $status])->save();

        return $pack;
    }

    private function order(int $quantity = 2): SmsOrder
    {
        return SmsOrders::place($this->business, SmsPack::query()->where('status', SmsPack::ACTIVE)->first() ?? $this->pack(), $quantity, $this->userId);
    }

    private function claimData(array $over = []): array
    {
        return array_merge([
            'method' => 'bkash',
            'sender_account' => '০১৭১১০০০০০১',
            'txn_id' => 'bk9 abc 1234',
            'amount_paid' => '৪০০',
            'paid_on' => now('Asia/Dhaka')->toDateString(),
        ], $over);
    }

    public function test_the_owner_sees_the_packs_and_orders_with_the_total_from_the_server(): void
    {
        $pack = $this->pack(500, 20000);
        $this->pack(5000, 180000, SmsPack::ARCHIVED);

        $this->get(route('panel.sms_purchases.index'))->assertOk()->assertSee('500 এসএমএস')->assertDontSee('5000 এসএমএস');

        $this->post(route('panel.sms_purchases.store'), ['pack_id' => $pack->getKey(), 'quantity' => '২'])->assertRedirect()->assertSessionHasNoErrors();

        $order = SmsOrder::query()->firstOrFail();
        $this->assertSame(40000, (int) $order->total_paisa);
        $this->assertSame(1000, (int) $order->sms_total);
        $this->assertSame(SmsOrder::AWAITING, $order->status);
        $this->assertMatchesRegularExpression('/^SO-\d{2}-\d{5}$/', $order->number);
        $this->assertTrue(AuditLog::query()->where('event', 'core.billing.sms_order.created')->exists());
    }

    public function test_a_total_from_the_form_and_an_archived_pack_are_refused(): void
    {
        $pack = $this->pack();
        $old = $this->pack(1000, 38000, SmsPack::ARCHIVED);

        $this->post(route('panel.sms_purchases.store'), ['pack_id' => $pack->getKey(), 'quantity' => '1', 'total' => '1'])->assertSessionHasErrors('total');
        $this->post(route('panel.sms_purchases.store'), ['pack_id' => $old->getKey(), 'quantity' => '1'])->assertSessionHasErrors('pack_id');
        $this->post(route('panel.sms_purchases.store'), ['pack_id' => $pack->getKey(), 'quantity' => '২১'])->assertSessionHasErrors('quantity');
        $this->assertSame(0, SmsOrder::query()->count());
    }

    public function test_payment_details_are_saved_with_the_account_hidden(): void
    {
        $order = $this->order();

        $this->post(route('panel.sms_purchases.claim', $order), $this->claimData())
            ->assertRedirect(route('panel.sms_purchases.show', $order))->assertSessionHasNoErrors();

        $claim = PaymentClaim::query()->firstOrFail();
        $this->assertSame('BK9ABC1234', $claim->txn_id);
        $this->assertSame(40000, (int) $claim->amount_paid_paisa);
        $this->assertSame('0001', $claim->sender_last4);
        $this->assertStringNotContainsString('01711000001', (string) DB::table('payment_claims')->value('sender_account'));
        $this->assertSame(PaymentClaim::PENDING, $claim->status);

        // A second claim while one waits is refused.
        $this->post(route('panel.sms_purchases.claim', $order), $this->claimData(['txn_id' => 'BK9ABC5678']))->assertSessionHasErrors('order');
    }

    public function test_transaction_id_format_and_reuse_are_checked(): void
    {
        $first = $this->order();
        $second = $this->order(1);

        $this->post(route('panel.sms_purchases.claim', $first), $this->claimData(['txn_id' => 'ABC12']))->assertSessionHasErrors('txn_id');
        $this->post(route('panel.sms_purchases.claim', $first), $this->claimData(['method' => 'nagad', 'txn_id' => 'NG1234567890']))->assertSessionHasErrors('txn_id');
        $this->post(route('panel.sms_purchases.claim', $first), $this->claimData(['paid_on' => now('Asia/Dhaka')->subDays(5)->toDateString()]))->assertSessionHasErrors('paid_on');

        $this->post(route('panel.sms_purchases.claim', $first), $this->claimData())->assertSessionHasNoErrors();
        $this->post(route('panel.sms_purchases.claim', $second), $this->claimData(['amount_paid' => '200']))->assertSessionHasErrors('txn_id');
    }

    public function test_cancel_works_only_with_no_claim_waiting(): void
    {
        $order = $this->order();
        $this->post(route('panel.sms_purchases.cancel', $order))->assertRedirect()->assertSessionHas('success');
        $this->assertSame(SmsOrder::CANCELLED, $order->fresh()->status);

        $other = $this->order(1);
        $this->post(route('panel.sms_purchases.claim', $other), $this->claimData(['amount_paid' => '200']));
        $this->post(route('panel.sms_purchases.cancel', $other))->assertSessionHas('error');
        $this->assertSame(SmsOrder::AWAITING, $other->fresh()->status);
    }

    public function test_the_receipt_opens_only_for_a_paid_order(): void
    {
        $order = $this->order();
        $this->get(route('panel.sms_purchases.receipt', $order))->assertNotFound();

        $order->forceFill(['status' => SmsOrder::PAID, 'paid_at' => now()])->save();
        $this->get(route('panel.sms_purchases.receipt', $order))->assertOk()->assertSee($order->number)->assertSee(__('sms_purchases.receipt.title'));
    }

    public function test_another_business_cannot_see_the_order(): void
    {
        $order = $this->order();

        $this->signInOwner();
        $this->get(route('panel.sms_purchases.show', $order))->assertNotFound();
        $this->post(route('panel.sms_purchases.claim', $order), $this->claimData())->assertNotFound();
    }

    public function test_an_order_with_no_payment_details_is_cancelled_after_seven_days(): void
    {
        $order = $this->order();
        $order->forceFill(['created_at' => now()->subDays(8)])->save();

        $this->assertSame(1, SmsOrders::cancelStale());
        $order->refresh();
        $this->assertSame(SmsOrder::CANCELLED, $order->status);
        $this->assertSame('expired', $order->cancel_reason);
        CurrentBusiness::clear();
    }
}
