<?php

namespace App\Modules\ServiceMembers\Tests;

use App\Models\User;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\ServiceBills\Tests\BillTestSetup;
use App\Modules\ServiceMembers\Models\ServiceMembership;
use App\Modules\ServiceMembers\Support\MemberDiscounts;
use App\Modules\ServiceMembers\Support\MemberOrders;
use App\Modules\ServiceMembers\Support\MemberSettings;
use App\Modules\ServiceProviders\Models\Provider;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** BillTestSetup (Sunday 27 December 2026, 8 in the morning) with a membership of ৳600 for 12 months that is sold: a fee of the buyer of ৳20 that members do not pay, and providers may give a discount. Added by hand (batch 48). */
trait MemberTestSetup
{
    use BillTestSetup {
        setUp as private setUpBills;
        tearDown as private tearDownBills;
    }

    private const ON = ['open' => 1, 'price_paisa' => 60000, 'months' => 12, 'no_fee' => 1, 'provider_off' => 1];

    private int $txns = 0;

    protected function setUp(): void
    {
        $this->setUpBills();
        $this->rules(['buyer_fee_on' => 1, 'buyer_fee_paisa' => 2000]);
        MemberSettings::fake(self::ON);
        config(['hisabdali.online_payments.test_gateway' => true]);
    }

    protected function tearDown(): void
    {
        MemberSettings::fake(null);
        $this->tearDownBills();
    }

    /** Taken on the page. */
    private function takes(?User $user = null, int $seen = 60000): TestResponse
    {
        return $this->asBuyer($user)->post(route('account.service_membership.store'), ['seen' => $seen]);
    }

    /** @param array<string, mixed> $over */
    private function hand(string $txn, array $over = []): array
    {
        return $over + ['method' => 'bkash', 'sender_account' => '০১৭১১০০০০০১', 'txn_id' => $txn, 'paid_on' => now('Asia/Dhaka')->toDateString()];
    }

    /** Taken, paid by hand and matched, without the pages. */
    private function member(?User $user = null, ?string $officeId = null): ServiceMembership
    {
        $user ??= $this->buyer;
        $row = MemberOrders::place($user, (int) MemberSettings::get('price_paisa'), $officeId);
        $payment = MemberOrders::pay($row, ['method' => 'bkash', 'sender_account' => '01711000001', 'txn_id' => 'BKMEM'.str_pad((string) ++$this->txns, 5, '0', STR_PAD_LEFT), 'paid_on' => now('Asia/Dhaka')->toDateString()], (string) $user->getKey());
        MemberOrders::approve($payment, $row->total_paisa, null, null, null);

        return $row->refresh();
    }

    private function gives(int $bp, ?Provider $p = null): void
    {
        MemberDiscounts::set($p ?? $this->cool, $bp);
        ($p ?? $this->cool)->refresh();
    }

    private function gateway(): void
    {
        (new PaymentGateway)->forceFill(['key' => 'test', 'enabled' => false, 'fees_enabled' => true, 'sandbox' => true, 'agreement_no' => 'HD-2026/7', 'agreement_on' => '2026-12-01'])->save();
    }

    /** All notices in the app of this person, newest first, as one text. */
    private function told(?User $user = null): string
    {
        return (string) json_encode(DB::table('notifications')->where('user_id', ($user ?? $this->buyer)->getKey())->where('channel', 'in_app')->orderByDesc('created_at')->orderByDesc('id')->get(), JSON_UNESCAPED_UNICODE);
    }

    /** Words of the language files that are missing show as their keys. */
    private function assertWordsThere(TestResponse $page, string $where): void
    {
        $page->assertOk();
        $text = strip_tags((string) preg_replace(['/<script.*?<\/script>/s', '/<style.*?<\/style>/s'], '', (string) $page->getContent()));
        $this->assertDoesNotMatchRegularExpression('/\b(service_members|service_booking|service_bill|service_job|service_providers|service_policy|platform_pay|sms_payments|sms_purchases|invoice_payments|online_payment|admin|panel|ui|market|billing)\.[a-z_]+(\.[a-z0-9_]+)*\b/', $text, $where);
        $this->assertDoesNotMatchRegularExpression('/[\s(>]:[a-z_]{3,}\b/', $text, $where);
    }
}
