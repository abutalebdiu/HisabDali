<?php

namespace App\Modules\SalonBills\Tests;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonBills\Support\Bills;
use App\Modules\SalonBills\Support\PackageReturns;
use App\Modules\SalonPackages\Models\SalonPackage;
use App\Modules\SalonPackages\Models\SalonPackageLine;
use App\Modules\SalonPackages\Support\Packages;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Batch 27: a service out of a package that is given back goes back into the package, and no money goes out for it. */
class PackageReturnTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    private SalonPackageLine $line;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBills();
        $this->line = $this->soldPackage()->lines[0];
    }

    private function visit(array $more = []): SalonBill
    {
        return $this->bill([['package_line_id' => (string) $this->line->getKey()], ...$more], ['party_id' => (string) $this->salma->getKey()]);
    }

    /** @param array<string, mixed> $over */
    private function giveBack(SalonBill $bill, array $over = [], int ...$lines): Voucher
    {
        $rows = [];
        foreach ($lines ?: [0] as $i) {
            $rows[(string) $bill->lines[$i]->voucher_line_id] = ['qty' => '1'];
        }

        return SalesService::createReturn($this->salon, $bill->voucher, $over + ['voucher_date' => Carbon::now('Asia/Dhaka')->toDateString(), 'return_reason' => 'সেবা ঠিকমতো হয়নি', 'lines' => $rows], $this->userId);
    }

    private function booksAgree(int $uses, int $owed): void
    {
        $this->line->refresh();
        $this->assertSame([$uses, 800000 - $owed], [$this->line->used, $this->line->used_paisa]);
        $this->assertSame([$owed, $owed, -$owed], [Packages::owed($this->salon), Packages::ledgerOwed($this->salon), $this->balance('2160', (string) $this->salma->getKey())]);
        $this->assertSame(0, $this->balance('1100'));
    }

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (SalesException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());
        }
    }

    public function test_the_use_is_in_the_package_again_and_no_money_goes_out(): void
    {
        $bill = $this->visit([['package_line_id' => (string) $this->line->getKey()], ['service_id' => (string) $this->haircut->getKey()]]);
        $this->booksAgree(2, 640000);
        $first = $this->voucherOf('salon_package_use');
        $cash = $this->balance('1010');

        // The form says it, and the money that a person types over the haircut's ৳200 is refused.
        $this->get(route('panel.sale_returns.create', ['sale' => $bill->voucher_id]))->assertOk()->assertSee('৳৮০০.০০ টাকায় নয়', false);
        $ids = $bill->lines->pluck('voucher_line_id')->map(fn ($id) => (string) $id);
        $this->post(route('panel.sales.return_store', $bill->voucher_id), ['voucher_date' => Carbon::now('Asia/Dhaka')->toDateString(), 'return_reason' => 'ঠিকমতো হয়নি',
            'lines' => [$ids[0] => ['qty' => '১'], $ids[2] => ['qty' => '১']], 'refunds' => [['account_id' => $this->cash, 'amount' => '১০০০']]])->assertSessionHasErrors('refunds');
        $this->booksAgree(2, 640000);

        $this->post(route('panel.sales.return_store', $bill->voucher_id), ['voucher_date' => Carbon::now('Asia/Dhaka')->toDateString(), 'return_reason' => 'ঠিকমতো হয়নি',
            'lines' => [$ids[0] => ['qty' => '১'], $ids[2] => ['qty' => '১']], 'refunds' => [['account_id' => $this->cash, 'amount' => '২০০']]])->assertSessionHasNoErrors();
        $return = $this->voucherOf('sale_return');
        $this->assertSame([100000, 80000], [$return->total_paisa, $return->metaValue(PackageReturns::META)]);
        $this->booksAgree(1, 720000);
        $this->assertSame($cash - 20000, $this->balance('1010'));

        // The voucher of the uses is set right: ৳800 is left on it, against the same sale, which is settled as before.
        $now = $bill->refresh()->packageVoucher;
        $this->assertSame([Voucher::REVERSED, Voucher::POSTED], [$first->refresh()->status, $now->status]);
        $this->assertSame(80000, (int) VoucherLine::query()->where('voucher_id', $now->getKey())->sum('amount_paisa'));
        $this->assertSame([(string) $bill->voucher_id, 80000], [$now->meta['allocations'][0]['voucher_id'], $now->meta['allocations'][0]['amount_paisa']]);
        $this->assertSame(0, SalesBook::receivable((string) $this->salon->getKey(), (string) $this->salma->getKey()));

        $this->get(route('panel.sale_returns.show', $return))->assertOk()->assertSee('প্যাকেজে ফিরে গেছে');
        $this->get(route('panel.salon_packages.show', $this->line->package_id))->assertOk()->assertSee('সেবা ফেরত, প্যাকেজে ফিরে এসেছে');
        app()->setLocale('en');
        $this->get(route('panel.sale_returns.create', ['sale' => $bill->voucher_id]))->assertOk()->assertDontSee('salon_bills.returns');
    }

    public function test_a_return_that_was_a_mistake_takes_the_use_out_again(): void
    {
        $bill = $this->visit();
        $return = $this->giveBack($bill);
        $this->booksAgree(0, 800000);
        // Nothing of the bill is paid by a package now, and the whole bill cannot be cancelled while the return stands.
        $this->assertFalse($bill->refresh()->packageVoucher->isPosted());
        $this->refused('has_returns', fn () => Bills::reverse($bill, 'পুরো বিলটাই ভুল ছিল', $this->userId));

        SalesService::reverseReturn($return, 'ফেরতটা ভুল করে লেখা', $this->userId);
        $this->booksAgree(1, 720000);
        $this->assertTrue($bill->refresh()->packageVoucher->isPosted());

        // Then the bill can go as a whole, and once more everything is back.
        Bills::reverse($bill, 'পুরো বিলটাই ভুল ছিল', $this->userId);
        $this->booksAgree(0, 800000);
    }

    public function test_a_return_cannot_be_cancelled_when_the_use_is_gone_since(): void
    {
        $plan = $this->packagePlan(['name' => '২টা ফেসিয়াল', 'name_en' => '2 facials', 'price_paisa' => 180001, 'services' => [(string) $this->facial->getKey() => 2]]);
        $this->line = $this->soldPackage($plan)->lines[0];
        $first = $this->visit();
        $this->visit();
        $package = SalonPackage::query()->findOrFail($this->line->package_id);
        $this->assertSame(SalonPackage::FINISHED, $package->state);

        $return = $this->giveBack($first);
        $this->assertSame([SalonPackage::RUNNING, 1], [$package->refresh()->state, $package->leftUses()]);
        $this->visit();
        $this->assertSame(SalonPackage::FINISHED, $package->refresh()->state);

        try {
            Vouchers::reverse($return, 'ফেরতটা ভুল করে লেখা', $this->userId);
            $this->fail('The same use went out twice.');
        } catch (VoucherException $e) {
            $this->assertSame('salon_use_gone', $e->codeKey);
        }
        $this->assertTrue($return->refresh()->isPosted());
        $this->assertSame(Packages::owed($this->salon), Packages::ledgerOwed($this->salon));
    }

    public function test_a_package_that_is_over_or_settled_takes_nothing_back(): void
    {
        $bill = $this->visit([['service_id' => (string) $this->haircut->getKey()]]);
        $half = fn () => SalesService::createReturn($this->salon, $bill->voucher, ['voucher_date' => Carbon::now('Asia/Dhaka')->toDateString(), 'return_reason' => 'সেবা ঠিকমতো হয়নি', 'lines' => [(string) $bill->lines[0]->voucher_line_id => ['qty' => '0.5']]], $this->userId);
        $this->refused('use_whole', $half);

        $package = SalonPackage::query()->findOrFail($this->line->package_id);
        Packages::back($package, ['back' => '7200', 'account_id' => $this->cash, 'reason' => 'আর আসবেন না'], $this->userId);
        $this->refused('use_closed', fn () => $this->giveBack($bill));
        Vouchers::reverse($this->voucherOf('salon_package_back'), 'ভুল করে ফেরত লেখা', $this->userId);

        Carbon::setTestNow(Carbon::now()->addMonths(7));
        $this->refused('use_over', fn () => $this->giveBack($bill));
        // The other service of the bill has nothing to do with the package.
        $this->assertSame(20000, $this->giveBack($bill, ['refunds' => [['account_id' => $this->cash, 'amount' => '200']]], 1)->total_paisa);
        // Made longer, it takes the use back.
        Packages::longer($package->refresh(), Carbon::now()->addMonth()->toDateString(), null, $this->userId);
        $this->giveBack($bill);
        $this->booksAgree(0, 800000);
    }

    public function test_vat_inside_the_use_goes_back_with_it(): void
    {
        $this->vatOn(false);
        $bill = $this->visit();
        $this->assertSame(80000, $bill->total_paisa);
        $return = $this->giveBack($bill);
        $this->assertSame(80000, $return->total_paisa);
        $this->assertSame(0, $this->balance('2050'));
        $this->booksAgree(0, 800000);
    }
}
