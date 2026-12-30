<?php

namespace App\Modules\ServicePlans\Tests;

use App\Models\Voucher;
use App\Modules\ServicePlans\Models\ContractPayment;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Modules\ServicePlans\Support\ContractException;
use App\Modules\ServicePlans\Support\ContractMoney;
use App\Modules\ServicePlans\Support\Contracts;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.16 Money of a contract that ended early, taken back afterwards: what goes back is never more than what was really paid. Added by hand (batch 48, review). */
class ContractUndoTest extends TestCase
{
    use ContractTestSetup;
    use RefreshDatabase;

    private function pay(ServiceContract $c, int $taka): ContractPayment
    {
        return ContractMoney::take((string) $c->business_id, $c->number, ['amount_paisa' => $taka * 100, 'method' => 'cash', 'taken_on' => now('Asia/Dhaka')->toDateString(), 'form_key' => (string) Str::uuid()], $this->asProvider());
    }

    private function ended(ServiceContract $c): ServiceContract
    {
        return Contracts::end((string) $c->getKey(), 'provider', 'এলাকা ছেড়ে যাচ্ছি', $this->asProvider())->refresh();
    }

    private function voucher(?string $id): Voucher
    {
        return Voucher::withoutGlobalScope('business')->findOrFail($id);
    }

    /** Owed in visits 2160, the customer 1100, cash 1010, in taka. @return list<int> */
    private function books(): array
    {
        return array_map(fn (int $p) => intdiv($p, 100), [-$this->account('2160'), $this->account('1100'), $this->account('1010')]);
    }

    public function test_a_payment_reversed_on_the_voucher_page_is_not_given_back_as_well(): void
    {
        $c = $this->running();
        $one = $this->pay($c, 1200);
        $two = $this->pay($c, 300);
        $this->doneVisit($this->visitOf($c));
        $c = $this->ended($c);
        // 1,500 paid, 500 done.
        $this->assertSame(100000, $c->back_worked_paisa);
        Contracts::offerBack((string) $c->business_id, $c->number, 100000);

        // The 300 never came: 700 is left to go back, and the provider says again how much.
        Vouchers::reverse($this->voucher($two->voucher_id), 'ভুল লেখা হয়েছে');
        $this->assertSame([70000, null, null], [$c->refresh()->back_worked_paisa, $c->back_paisa, $c->settled_at]);
        $this->assertFalse(Contracts::mayGiveBack($c));

        // Nor did the rest, taken out on the page of the contract: nothing goes back, and the books are closed.
        ContractMoney::undo((string) $c->business_id, $c->number, (string) $one->getKey(), 'ভুল লেখা হয়েছে', $this->asProvider());
        $this->assertSame([0, 0, 50000], [$c->refresh()->back_worked_paisa, $c->back_paisa, $c->owed()]);
        $this->assertNotNull($c->settled_at);
        $this->assertSame([0, 500, 0], $this->books());
    }

    public function test_a_payment_written_after_an_early_end_can_be_undone(): void
    {
        $c = $this->running();
        $this->doneVisit($this->visitOf($c));
        $c = $this->ended($c);
        $this->assertNotNull($c->end_voucher_id);
        $one = $this->pay($c, 500);
        $this->assertSame([0, 0, 500], $this->books());
        ContractMoney::undo((string) $c->business_id, $c->number, (string) $one->getKey(), 'ভুল লেখা হয়েছে', $this->asProvider());
        $this->assertSame([50000, 0, 500, 0], [$c->refresh()->owed(), ...$this->books()]);
        $two = $this->pay($c, 500);
        Vouchers::reverse($this->voucher($two->voucher_id), 'ভুল লেখা হয়েছে');
        $this->assertSame([50000, 0, 500, 0], [$c->refresh()->owed(), ...$this->books()]);
    }

    public function test_the_end_without_money_back_is_not_taken_out_alone(): void
    {
        $c = $this->running();
        $this->doneVisit($this->visitOf($c));
        $c = $this->ended($c);

        try {
            Vouchers::reverse($this->voucher($c->end_voucher_id), 'ভুল লেখা হয়েছে');
            $this->fail('Nobody could settle it again.');
        } catch (VoucherException) {
            $this->assertNotNull($c->refresh()->settled_at);
            $this->assertSame([0, 500, 0], $this->books());
        }
    }

    public function test_after_money_went_back_the_payment_stays_until_that_is_undone(): void
    {
        $c = $this->running();
        $one = $this->pay($c, 1200);
        $c = $this->ended($c);
        $owner = $this->asProvider();
        $b = (string) $c->business_id;
        Contracts::offerBack($b, $c->number, 120000);
        Contracts::giveBack($b, $c->number, 'cash', $owner);
        $this->assertSame([0, 0, 0], $this->books());
        $this->assertThrows(fn () => ContractMoney::undo($b, $c->number, (string) $one->getKey(), 'ভুল লেখা হয়েছে', $owner), ContractException::class);
        $this->assertThrows(fn () => Vouchers::reverse($this->voucher($one->voucher_id), 'ভুল লেখা হয়েছে'), VoucherException::class);
        ContractMoney::undoBack($b, $c->number, 'ভুল লেখা হয়েছে', $owner);
        ContractMoney::undo($b, $c->number, (string) $one->getKey(), 'ভুল লেখা হয়েছে', $owner);
        $this->assertSame([0, 0, 0, 0], [$c->refresh()->owed(), ...$this->books()]);
    }
}
