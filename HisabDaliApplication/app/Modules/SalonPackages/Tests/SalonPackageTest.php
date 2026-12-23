<?php

namespace App\Modules\SalonPackages\Tests;

use App\Models\Voucher;
use App\Modules\SalonBills\Support\Bills;
use App\Modules\SalonBills\Tests\BillSetup;
use App\Modules\SalonPackages\Models\SalonPackage;
use App\Modules\SalonPackages\Support\Packages;
use App\Modules\SalonPackages\Support\PlanException;
use App\Modules\SalonPackages\Support\Plans;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M42.03 Packages paid ahead: 2160 is always what is left in them. Added by hand (batch 26). */
class SalonPackageTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBills();
    }

    /** The heart of it: rows and books say the same. */
    private function assertOwed(int $paisa): void
    {
        $this->assertSame($paisa, Packages::owed($this->salon));
        $this->assertSame($paisa, Packages::ledgerOwed($this->salon));
        $this->assertSame(-$paisa, $this->balance('2160', (string) $this->salma->getKey()));
    }

    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (PlanException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('salon_packages.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    public function test_a_package_is_a_debt_until_it_is_used(): void
    {
        $package = $this->soldPackage();
        $this->assertSame(['2027-06-21', 10, 800000], [$package->ends_on->toDateString(), $package->leftUses(), $package->leftPaisa()]);
        $this->assertStringStartsWith('PK', $package->voucher->number);
        $this->assertSame(800000, $this->balance('1010'));
        $this->assertSame(0, $this->balance('4010'));
        $this->assertOwed(800000);

        $line = $package->lines[0];
        $bill = $this->bill([['package_line_id' => $line->getKey(), 'staff_id' => $this->mitu->getKey()], ['service_id' => $this->haircut->getKey()]], ['party_id' => (string) $this->salma->getKey(), 'bill_discount_type' => 'amount', 'bill_discount_value' => '20']);

        // 800 out of the package, 180 in money: the discount goes on the hair cut alone.
        $this->assertSame([98000, 80000, 2000], [$bill->total_paisa, $bill->package_paisa, $bill->discount_paisa]);
        $this->assertSame([80000, 18000], $bill->lines->pluck('net_paisa')->all());
        $this->assertSame(818000, $this->balance('1010'));
        $this->assertSame(-98000, $this->balance('4010'));
        $this->assertSame(0, $this->balance('1100', (string) $this->salma->getKey()));
        $this->assertStringStartsWith('PV', $bill->packageVoucher->number);
        // The sale is no open due that a later payment would be put against.
        $this->assertSame([], SalesBook::openSales((string) $this->salon->getKey(), (string) $this->salma->getKey()));
        $this->assertOwed(720000);
        $this->assertSame([80000], Bills::serviceLines($this->salon, '2026-12-22', '2026-12-22', (string) $this->mitu->getKey())->pluck('net_paisa')->all());

        Bills::reverse($bill, 'ভুল গ্রাহকের নামে লেখা', $this->userId);
        $this->assertFalse($bill->packageVoucher->refresh()->isPosted());
        $this->assertSame(10, $package->refresh()->load('lines')->leftUses());
        $this->assertOwed(800000);
    }

    public function test_the_last_use_takes_what_rounding_leaves(): void
    {
        $plan = $this->packagePlan(['price_paisa' => 100000, 'services' => [(string) $this->haircut->getKey() => 3]]);
        $line = $this->soldPackage($plan)->lines[0];
        $worth = [];

        foreach (range(1, 3) as $n) {
            $worth[] = $this->bill([['package_line_id' => $line->getKey()]], ['party_id' => (string) $this->salma->getKey()])->total_paisa;
        }

        $this->assertSame([33333, 33333, 33334], $worth);
        $this->assertSame(SalonPackage::FINISHED, SalonPackage::query()->sole()->state);
        $this->assertOwed(0);
        $this->assertSame(-100000, $this->balance('4010'));
        $this->refused('package_empty', fn () => $this->bill([['package_line_id' => $line->getKey()]], ['party_id' => (string) $this->salma->getKey()]));
    }

    public function test_two_services_part_the_price_by_their_usual_prices(): void
    {
        // Usual: 5 x 200 + 4 x 1,000 = 5,000.
        $package = $this->soldPackage($this->packagePlan(['price_paisa' => 400000, 'services' => [(string) $this->haircut->getKey() => 5, (string) $this->facial->getKey() => 4]]));
        $this->assertSame([80000, 320000], $package->lines->pluck('paisa')->all());
        $this->bill([['package_line_id' => $package->lines[0]->getKey()], ['package_line_id' => $package->lines[0]->getKey()], ['package_line_id' => $package->lines[1]->getKey()]], ['party_id' => (string) $this->salma->getKey()]);
        $this->assertOwed(400000 - 2 * 16000 - 80000);
    }

    public function test_vat_is_inside_what_a_use_is_worth(): void
    {
        $this->vatOn(false);
        $line = $this->soldPackage()->lines[0];
        $this->assertSame(0, $this->balance('2050'));
        $bill = $this->bill([['package_line_id' => $line->getKey()], ['service_id' => $this->haircut->getKey()]], ['party_id' => (string) $this->salma->getKey()]);

        // 800 with its VAT inside, 200 + 30 on top.
        $this->assertSame([103000, 80000], [$bill->total_paisa, $bill->package_paisa]);
        $this->assertSame([[69565, 10435], [20000, 3000]], $bill->lines->map(fn ($l) => [$l->net_paisa, $l->vat_paisa])->all());
        $this->assertSame(-13435, $this->balance('2050'));
        $this->assertSame(0, $this->balance('1100', (string) $this->salma->getKey()));
        $this->assertOwed(720000);
    }

    public function test_only_its_own_customer_and_only_in_time(): void
    {
        $line = $this->soldPackage()->lines[0];
        $rina = $this->salonCustomer('রিনা', '+8801711223399');
        $this->refused('package_not', fn () => $this->bill([['package_line_id' => $line->getKey()]], ['party_id' => (string) $rina->getKey()]));

        $this->clockAt('2027-06-21 12:00');
        $this->bill([['package_line_id' => $line->getKey()]], ['party_id' => (string) $this->salma->getKey()]);
        $this->clockAt('2027-06-22 12:00');
        $this->refused('package_over', fn () => $this->bill([['package_line_id' => $line->getKey()]], ['party_id' => (string) $this->salma->getKey()]));

        // A press makes it longer; the money never moved by itself.
        $this->assertOwed(720000);
        $package = SalonPackage::query()->sole();
        $this->refused('longer_day', fn () => Packages::longer($package, '2027-06-20', null, $this->userId));
        Packages::longer($package, '2027-07-31', 'অসুস্থ ছিলেন', $this->userId);
        $this->bill([['package_line_id' => $line->getKey()]], ['party_id' => (string) $this->salma->getKey()]);
        $this->assertOwed(640000);
    }

    public function test_past_its_day_a_person_may_take_it_as_income_and_take_that_back(): void
    {
        $package = $this->soldPackage();
        $this->refused('not_over', fn () => Packages::asIncome($package, null, $this->userId));
        $this->clockAt('2027-07-01 12:00');
        $event = Packages::asIncome($package, 'তিনবার জানানো হয়েছে', $this->userId);

        $this->assertSame(SalonPackage::ENDED, $package->refresh()->state);
        $this->assertSame(-800000, $this->balance('4957'));
        $this->assertOwed(0);
        $this->refused('closed', fn () => Packages::back($package, ['back' => '100', 'account_id' => $this->cash, 'reason' => 'x'], $this->userId));

        Vouchers::reverse($event->voucher, 'গ্রাহক ফিরে এসেছেন', $this->userId);
        $this->assertSame(SalonPackage::RUNNING, $package->refresh()->state);
        $this->assertSame(0, $this->balance('4957'));
        $this->assertOwed(800000);
    }

    public function test_given_up_money_back_dues_and_what_the_salon_keeps(): void
    {
        // Sold for 8,000 with 5,000 paid; two uses; then given up.
        $package = $this->soldPackage($this->packagePlan(['back_percent' => 90]), ['auto_pay' => false, 'payments' => [['account_id' => $this->cash, 'amount' => '5000']]]);
        $this->assertSame(300000, $this->balance('1100', (string) $this->salma->getKey()));
        $line = $package->lines[0];
        $bill = $this->bill([['package_line_id' => $line->getKey()], ['package_line_id' => $line->getKey()]], ['party_id' => (string) $this->salma->getKey()]);
        $package->refresh()->load('lines');
        $this->assertSame([640000, 576000], [$package->leftPaisa(), Packages::proposal($package)]);

        $this->refused('back_over', fn () => Packages::back($package, ['back' => '6000', 'off_due' => '1000', 'account_id' => $this->cash, 'reason' => 'শহর বদল'], $this->userId));
        $this->refused('back_due', fn () => Packages::back($package, ['back' => '0', 'off_due' => '4000', 'account_id' => $this->cash, 'reason' => 'শহর বদল'], $this->userId));
        $event = Packages::back($package, ['back' => '2760', 'off_due' => '3000', 'account_id' => $this->cash, 'reason' => 'শহর বদল'], $this->userId);

        $this->assertSame([500000 - 276000, 0, -64000], [$this->balance('1010'), $this->balance('1100', (string) $this->salma->getKey()), $this->balance('4957')]);
        $this->assertSame(SalonPackage::RETURNED, $package->refresh()->state);
        $this->assertOwed(0);

        // The bill before it was wrong too: its two uses come back into the closed package.
        Bills::reverse($bill, 'এই দুইবার আসেননি', $this->userId);
        $package->refresh()->load('lines');
        $this->assertSame([SalonPackage::RUNNING, 2], [$package->state, $package->leftUses()]);
        $this->assertOwed(160000);

        Vouchers::reverse($event->voucher, 'ফেরত দেওয়া হয়নি', $this->userId);
        $this->assertSame(10, $package->refresh()->load('lines')->leftUses());
        $this->assertOwed(800000);
        $this->assertSame(300000, $this->balance('1100', (string) $this->salma->getKey()));
    }

    public function test_the_sale_is_undone_only_while_nothing_hangs_on_it(): void
    {
        $package = $this->soldPackage();
        $bill = $this->bill([['package_line_id' => $package->lines[0]->getKey()]], ['party_id' => (string) $this->salma->getKey()]);

        foreach ([$package->voucher, $bill->packageVoucher] as $voucher) {
            try {
                Vouchers::reverse($voucher, 'সরাসরি ভাউচার থেকে', $this->userId);
                $this->fail('Reversed '.$voucher->voucher_type);
            } catch (VoucherException $e) {
                $this->assertStringNotContainsString('salon_', $e->getMessage());
            }
        }

        Bills::reverse($bill, 'আগে বিলটা বাতিল', $this->userId);
        Vouchers::reverse($package->voucher, 'তারপর বিক্রি বাতিল', $this->userId);
        $this->assertSame(SalonPackage::REVERSED, $package->refresh()->state);
        $this->assertOwed(0);
        $this->assertSame(0, $this->balance('1010'));
    }

    public function test_a_plan_changed_later_moves_no_sold_package(): void
    {
        $plan = $this->packagePlan();
        $package = $this->soldPackage($plan);
        Plans::save($this->salon, $plan, ['name' => 'নতুন নাম', 'price_paisa' => 900000, 'months' => 3, 'services' => [(string) $this->facial->getKey() => 5]], $this->userId);
        $this->assertSame(['১০টা ফেসিয়াল', 800000, 10], [$package->refresh()->name, $package->price_paisa, $package->load('lines')->lines[0]->uses]);
        $this->refused('plan_sold', fn () => Plans::delete($plan));
        Plans::save($this->salon, $plan, ['name' => 'নতুন নাম', 'price_paisa' => 900000, 'status' => 'archived', 'services' => [(string) $this->facial->getKey() => 5]], $this->userId);
        $this->refused('plan_gone', fn () => $this->soldPackage($plan));
    }

    public function test_a_credit_limit_does_not_stop_a_use_that_is_paid_already(): void
    {
        $line = $this->soldPackage()->lines[0];
        $this->salma->forceFill(['credit_limit_paisa' => 0])->saveQuietly();
        $this->bill([['package_line_id' => $line->getKey()]], ['party_id' => (string) $this->salma->getKey()]);
        $this->assertOwed(720000);
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'salon_package_use')->count());
    }
}
