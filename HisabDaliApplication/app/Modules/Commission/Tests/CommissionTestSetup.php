<?php

namespace App\Modules\Commission\Tests;

use App\Models\User;
use App\Modules\Commission\Models\SellerAccount;
use App\Modules\Commission\Models\SellerLedgerEntry;
use App\Modules\Commission\Models\SellerPayment;
use App\Modules\Commission\Support\CommissionRules;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use Illuminate\Support\Carbon;

/** The seller of ShopOrderTestSetup with commission on, and short ways to a delivered order. Added by hand (batch 14). */
trait CommissionTestSetup
{
    use ShopOrderTestSetup {
        setUp as setUpShop;
        tearDown as tearDownShop;
    }

    protected function setUp(): void
    {
        $this->setUpShop();
        $this->withoutVite();
        CommissionSettings::fake(['enabled' => true]);
    }

    protected function tearDown(): void
    {
        CommissionSettings::fake(null);
        Carbon::setTestNow();
        $this->tearDownShop();
    }

    /** @param array<string, mixed> $over */
    private function rule(string $percent, array $over = []): \App\Modules\Commission\Models\CommissionRule
    {
        return CommissionRules::save(null, array_replace([
            'scope' => 'all', 'category_id' => null, 'business_id' => null, 'percent' => $percent,
            'starts_on' => now('Asia/Dhaka')->subMonths(2)->toDateString(), 'ends_on' => null, 'note' => 'পরীক্ষা',
        ], $over), null);
    }

    /** One order of so many kg (৳110 each) with the buyer and paid. */
    private function delivered(int $kg = 5): SellerOrder
    {
        $this->visitor();
        $order = SellerOrders::delivered($this->business, $this->sent([], $kg), $this->cash, $this->ownerId);
        $this->asSeller();

        return $order;
    }

    private function balance(): int
    {
        return SellerLedger::account($this->business)->balance_paisa;
    }

    private function account(): SellerAccount
    {
        return SellerLedger::account($this->business);
    }

    /** @return array<string, int> kind => paisa, all together */
    private function kinds(): array
    {
        return SellerLedgerEntry::query()->where('business_id', $this->business->getKey())->get()->groupBy('kind')->map(fn ($g) => (int) $g->sum('amount_paisa'))->all();
    }

    private function owe(int $taka): void
    {
        SellerLedger::adjust($this->business, $taka * 100, 'পরীক্ষার বাকি', null);
    }

    private function number(): string
    {
        return (string) SellerProfile::query()->where('business_id', $this->business->getKey())->value('application_no');
    }

    /** @param array<string, mixed> $over */
    private function claim(array $over = []): array
    {
        return array_replace(['method' => 'bkash', 'sender_account' => '০১৭১১-২২৩৩৪৪', 'txn_id' => 'bk 7a2c 9x১q', 'amount_paid' => '১১.০০', 'paid_on' => now('Asia/Dhaka')->toDateString()], $over);
    }

    private function send(array $over = []): SellerPayment
    {
        $this->post(route('panel.seller_dues.pay'), $this->claim($over))->assertSessionHasNoErrors()->assertSessionHas('success');

        return SellerPayment::query()->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    private function asAdmin(array $roles = ['super']): User
    {
        return $this->signInAdmin($roles);
    }

    /** 01:10 on the first day of the next month, Dhaka. */
    private function nextMonth(int $day = 1): void
    {
        Carbon::setTestNow(now('Asia/Dhaka')->startOfMonth()->addMonth()->setDay($day)->setTime(1, 10));
    }
}
