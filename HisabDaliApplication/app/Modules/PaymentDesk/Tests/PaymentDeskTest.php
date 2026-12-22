<?php

namespace App\Modules\PaymentDesk\Tests;

use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\OnlinePayments\Support\Refunds;
use App\Modules\OnlinePayments\Tests\OnlinePaymentTestSetup;
use App\Modules\PaymentDesk\Support\PaymentFigures;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\SellerPayouts\Support\PayoutAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M24.08 The sums of the payment page, added up by hand. Added by hand (batch 16). */
class PaymentDeskTest extends TestCase
{
    use OnlinePaymentTestSetup, RefreshDatabase;

    private function today(): string
    {
        return now('Asia/Dhaka')->toDateString();
    }

    public function test_the_sums(): void
    {
        $this->rule('10');
        // ৳600 sent to the seller, ৳270 with the buyer, ৳160 called off and paid back, ৳380 called off and still due.
        $sent = $this->got(5);
        PaymentHold::query()->withoutGlobalScope('business')->toBase()->update(['release_from' => now()->subMinute()]);
        Holds::release($this->hold($sent), 'BK-১', $this->today(), null);
        $this->got(2);
        foreach ([1, 3] as $kg) {
            SellerOrders::cancel($this->business, $this->paidOrder($kg), 'আর লাগবে না', null, 'buyer');
        }
        Refunds::done(PaymentRefund::query()->where('amount_paisa', 16000)->sole(), 'RF-১', $this->today(), null);

        $flow = PaymentFigures::flow($this->today(), $this->today());
        $this->assertEquals([(object) ['gateway' => 'test', 'sandbox' => true, 'n' => 4, 'orders' => 141000, 'own' => 0, 'back' => 16000, 'sent' => 54500, 'kept' => 5500]], $flow->all());
        $this->assertEquals([(object) ['gateway' => 'test', 'sandbox' => true, 'held' => 27000, 'due' => 0, 'back' => 38000, 'total' => 65000]], PaymentFigures::now()->all());
        // What came is what went and what is still there.
        $this->assertSame(141000, 16000 + 54500 + 5500 + 65000);
        PaymentHold::query()->withoutGlobalScope('business')->where('state', 'held')->toBase()->update(['release_from' => now()->subMinute()]);
        $this->assertSame([0, 27000], [PaymentFigures::now()->first()->held, PaymentFigures::now()->first()->due]);

        // A payment of 23:30 UTC is of the next day in Dhaka.
        DB::table('online_payments')->where('received_paisa', 60000)->update(['paid_at' => now('Asia/Dhaka')->subDays(3)->setTime(5, 30)->utc()]);
        $day = now('Asia/Dhaka')->subDays(3)->toDateString();
        $this->assertSame([60000, 81000], [PaymentFigures::flow($day, $day)->first()->orders, PaymentFigures::flow($this->today(), $this->today())->first()->orders]);
        $days = PaymentFigures::days($day, $this->today(), true);
        $this->assertSame([[$this->today(), 3, 81000, 16000, 54500, 5500], [$day, 1, 60000, 0, 0, 0]], $days->map(fn ($d) => array_values((array) $d))->all());
        $this->assertCount(0, PaymentFigures::days($day, $this->today(), false));

        $this->asAdmin(['operations']);
        $this->get(route('admin.payment_desk.index'))->assertOk()->assertSee(__('payment_desk.no_flow'))->assertDontSee('৳৬৫০');
        $this->get(route('admin.payment_desk.index', ['money' => 'test']))->assertOk()->assertSee('৳১,৪১০')->assertSee('৳৬৫০');
        $csv = $this->get(route('admin.payment_desk.csv', ['money' => 'test', 'from' => $day, 'to' => $this->today()]))->assertOk()->streamedContent();
        $this->assertStringContainsString($this->today().',3,810.00,160.00,545.00,55.00', $csv);
        // Nonsense in the address is the last 30 days.
        $this->get(route('admin.payment_desk.index', ['from' => '2026-99-99', 'to' => ['x']]))->assertOk()->assertViewHas('to', $this->today())->assertViewHas('from', now('Asia/Dhaka')->subDays(29)->toDateString());
        $this->asAdmin(['support']);
        $this->get(route('admin.payment_desk.index'))->assertForbidden();
    }

    public function test_what_waits_for_an_admin(): void
    {
        $this->assertSame([], PaymentFigures::todo());
        SellerOrders::cancel($this->business, $this->paidOrder(3), 'আর লাগবে না', null, 'buyer');
        PayoutAccounts::submit($this->business, ['kind' => 'nagad', 'holder_name' => 'মোঃ রহিম', 'number' => '01811223355', 'bank_name' => null, 'branch_name' => null, 'routing_no' => null], $this->ownerId);
        $this->visitor();
        $this->pays($this->waiting(1), \App\Modules\OnlinePayments\Gateways\Outcome::RISKY);
        $this->assertSame([['review', 1, 16000, false], ['refund_due', 1, 38000, false], ['accounts', 1, null, false]], array_map(fn ($t) => [$t['key'], $t['n'], $t['paisa'], $t['late']], PaymentFigures::todo()));
        $this->travel(80)->hours();
        $this->assertSame(['review', 'refund_late', 'accounts'], array_column(PaymentFigures::todo(), 'key'));

        $this->asAdmin();
        $this->assertNull(PaymentFigures::compared()['test']['to']);
        foreach (['bn', 'en'] as $locale) {
            foreach (['real', 'test'] as $money) {
                $this->withSession(['locale' => $locale])->get(route('admin.payment_desk.index', ['money' => $money]))->assertOk()->assertDontSee('payment_desk.')->assertDontSee('gateway_statement.')->assertDontSee('online_payment.');
            }
        }
        $this->assertSame(1, OnlinePayment::query()->where('state', OnlinePayment::REVIEW)->count());
        $flat = fn (string $l) => array_keys(\Illuminate\Support\Arr::dot((array) trans('payment_desk', [], $l)));
        $this->assertSame([], array_merge(array_diff($flat('bn'), $flat('en')), array_diff($flat('en'), $flat('bn'))));
        foreach (['review', 'refund_late', 'refund_due', 'accounts', 'payout_draft', 'payout_approved', 'statements', 'disputes'] as $key) {
            $this->assertTrue(app('translator')->has('payment_desk.todo.'.$key, 'bn', false));
        }
    }
}
