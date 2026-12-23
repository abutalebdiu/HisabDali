<?php

namespace App\Modules\ServiceBills\Tests;

use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\SellerPayouts\Models\SellerPayoutAccount;
use App\Modules\SellerPayouts\Support\PayoutAccounts;
use App\Modules\SellerPayouts\Support\PayoutSettings;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Tests\BookingTestSetup;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * The buyer and the two providers of BookingTestSetup, the pretend gateway
 * on, and a job of ৳500 that is done: with the fees() below its bill is ৳520,
 * of which HisabDali gets ৳87.50 (commission ৳50, VAT on it ৳7.50, the
 * buyer's fee ৳20, ৳10 for the job). No real company is ever called. Added by
 * hand (batch 23).
 */
trait BillOnlineTestSetup
{
    use BookingTestSetup {
        setUp as setUpBooking;
        tearDown as tearDownBooking;
    }

    protected function setUp(): void
    {
        $this->setUpBooking();
        config(['hisabdali.online_payments.test_gateway' => true]);
        $this->gateway('test');
        $this->rules(['online_on' => 1]);
        CommissionSettings::fake(['enabled' => false, 'vat_percent' => 15]);
        PayoutSettings::fake(['two_people' => false]);
    }

    protected function tearDown(): void
    {
        CommissionSettings::fake(null);
        PayoutSettings::fake(null);
        $this->tearDownBooking();
    }

    /** @param array<string, mixed> $over */
    private function gateway(string $key, array $over = []): PaymentGateway
    {
        $row = PaymentGateway::query()->where('key', $key)->first() ?? new PaymentGateway;
        $row->forceFill($over + ['key' => $key, 'enabled' => true, 'sandbox' => true, 'agreement_no' => 'HD-2026/7', 'agreement_on' => '2026-12-01', 'holds_money' => true])->save();

        return $row;
    }

    private function fees(): array
    {
        return ['commission_bp' => 1000, 'commission_base' => 'labour', 'buyer_fee_paisa' => 2000, 'job_fee_paisa' => 1000];
    }

    /** A job that is done and its bill. @param array<string, mixed> $terms @param array<string, mixed> $over of the booking's form */
    private function bill(array $terms = [], array $over = []): ServiceBill
    {
        $b = $this->booking($over);
        $b->forceFill(['state' => ServiceBooking::DONE, 'confirmed_at' => now(), 'answer_by' => null, 'started_at' => now(), 'done_at' => now(), 'result' => 'work', 'terms' => array_replace((array) $b->terms, $terms)])->save();
        $b->asks()->update(['result' => 'done']);

        return DB::transaction(fn () => Bills::make($b->refresh()))->refresh();
    }

    private function press(ServiceBill $bill, string $way = 'test', array $over = []): TestResponse
    {
        return $this->post(route('services.booking.pay', $bill->booking->number), $over + ['kind' => $bill->kind, 'gateway' => $way]);
    }

    private function last(): OnlinePayment
    {
        return OnlinePayment::query()->orderByDesc('created_at')->orderByDesc('number')->firstOrFail();
    }

    /** The company has the money; the buyer comes back. */
    private function pays(OnlinePayment $payment, string $state = Outcome::PAID, ?int $paisa = null, ?string $txn = null): OnlinePayment
    {
        TestGateway::say($payment, $state, $paisa, $txn);
        $this->get(route('shop.pay.back', $payment->id))->assertRedirect(route('services.booking', ServiceBill::query()->findOrFail($payment->about_id)->booking->number));

        return $payment->refresh();
    }

    private function paidBill(array $terms = [], array $over = []): ServiceBill
    {
        $bill = $this->bill($terms, $over);
        $this->asBuyer();
        $this->press($bill)->assertSessionHasNoErrors()->assertRedirect();
        $this->pays($this->last());

        return $bill->refresh();
    }

    private function hold(ServiceBill $bill): ?PaymentHold
    {
        return Holds::ofBill($bill);
    }

    /** The day after paying is over. */
    private function over(): void
    {
        PaymentHold::query()->withoutGlobalScope('business')->toBase()->update(['release_from' => now()->subMinute()]);
    }

    private function withAccount(): SellerPayoutAccount
    {
        $row = PayoutAccounts::submit($this->cool->business, ['kind' => 'bkash', 'holder_name' => 'কুল কেয়ার', 'number' => '01711223344', 'bank_name' => null, 'branch_name' => null, 'routing_no' => null], (string) $this->cool->business->owner_id);
        $row = PayoutAccounts::decide($row, true, null, null);
        SellerPayoutAccount::query()->whereKey($row->id)->update(['usable_from' => now()->subHour()]);

        return $row->refresh();
    }

    private function inBooks(?string $accountId): int
    {
        return $accountId === null ? 0 : (int) DB::table('ledger_lines')->where('account_id', $accountId)->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as n')->value('n');
    }
}
