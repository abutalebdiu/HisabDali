<?php

namespace App\Modules\ServicePlans\Tests;

use App\Models\Voucher;
use App\Modules\ServicePlans\Models\ContractPayment;
use App\Modules\ServicePlans\Support\ContractException;
use App\Modules\ServicePlans\Support\ContractMoney;
use App\Modules\ServicePlans\Support\Contracts;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.16 A yearly contract in the books of the provider: money ahead is no income, each visit brings its share, and the end leaves nothing behind. Added by hand (batch 48). */
class ContractBooksTest extends TestCase
{
    use ContractTestSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $over */
    private function pay($c, int $taka, array $over = []): ContractPayment
    {
        return ContractMoney::take((string) $c->business_id, $c->number, $over + ['amount_paisa' => $taka * 100, 'method' => 'cash', 'taken_on' => now('Asia/Dhaka')->toDateString(), 'form_key' => (string) Str::uuid()], $this->asProvider());
    }

    /** Income of services on the repair chart, taken on 4957, owed in visits 2160, the customer 1100, cash 1010. @return list<int> in taka */
    private function books(): array
    {
        $income = -1 * array_sum(array_map(fn ($code) => $this->account($code), ['4010', '4020', '4990']));

        return array_map(fn (int $p) => intdiv($p, 100), [$income, -$this->account('4957'), -$this->account('2160'), $this->account('1100'), $this->account('1010')]);
    }

    public function test_a_year_is_income_visit_by_visit(): void
    {
        $c = $this->running();
        $this->assertTrue($c->in_books);
        // income, 4957, 2160, customer, cash
        $this->assertSame([0, 0, 2000, 2000, 0], $this->books());

        $this->pay($c, 1200);
        $this->assertSame([0, 0, 2000, 800, 1200], $this->books());

        // 2,000 / 4 visits = 500 for each.
        $this->doneVisit($this->visitOf($c));
        $this->assertSame([500, 0, 1500, 800, 1200], $this->books());
        $this->assertSame([80000, 50000], [$c->refresh()->owed(), $c->worked()]);

        // The year goes by with one visit done: the rest is taken on 4957; what is owed stays owed.
        $this->nobody();
        $this->travelTo($c->ends_on->copy()->addDays(2));
        $done = Contracts::run();
        $this->assertSame(1, $done['ended']);
        $this->assertSame([500, 1500, 0, 800, 1200], $this->books());
        $this->assertSame(0, Contracts::run()['books']);
    }

    public function test_an_early_end_gives_back_and_can_be_undone(): void
    {
        $c = $this->running();
        $this->pay($c, 1200);
        $this->doneVisit($this->visitOf($c));
        $owner = $this->asProvider();
        $b = (string) $c->business_id;
        $c = Contracts::end((string) $c->getKey(), 'provider', 'এলাকা ছেড়ে যাচ্ছি', $owner)->refresh();
        // Paid 1,200, one visit of 500 done: 700 is for visits that were not done.
        $this->assertSame([70000, null, null], [$c->back_worked_paisa, $c->back_paisa, $c->settled_at]);
        $this->assertSame(0, $c->owed());

        $this->refused('back_over', fn () => Contracts::offerBack($b, $c->number, 70001));
        Contracts::offerBack($b, $c->number, 60000);
        $this->refused('back_waits', fn () => Contracts::giveBack($b, $c->number, 'cash', $owner));
        $this->refused('back_moved', fn () => Contracts::agreeBack($this->buyer, $c->number, 70000));
        Contracts::agreeBack($this->buyer, $c->number, 60000);
        Contracts::giveBack($b, $c->number, 'cash', $owner);
        Contracts::giveBack($b, $c->number, 'cash', $owner);
        // 1,500 left in 2160: 600 out of cash, 800 never paid, 100 stays.
        $this->assertSame([500, 100, 0, 0, 600], $this->books());

        // Undone from the voucher page: the contract is open to be settled again.
        Vouchers::reverse(Voucher::withoutGlobalScope('business')->findOrFail($c->refresh()->end_voucher_id), 'ভুল লেখা হয়েছে');
        $this->assertNull($c->refresh()->settled_at);
        $this->assertSame([500, 0, 1500, 800, 1200], $this->books());
        Contracts::giveBack($b, $c->number, 'cash', $owner);
        $this->assertSame([500, 100, 0, 0, 600], $this->books());
        ContractMoney::undoBack($b, $c->number, 'ভুল লেখা হয়েছে', $owner);
        $this->assertSame([500, 0, 1500, 800, 1200], $this->books());
    }

    public function test_ended_early_with_less_paid_than_done(): void
    {
        $c = $this->running();
        $this->pay($c, 300);
        $this->doneVisit($this->visitOf($c));
        $this->asBuyer();
        $c = Contracts::end((string) $c->getKey(), 'buyer', 'বাসা বদলাচ্ছি', $this->buyer)->refresh();
        // Nothing goes back; 500 done less 300 paid is still owed. The buyer pressed, so the job writes the books.
        $this->assertNotNull($c->settled_at);
        $this->assertSame(20000, $c->owed());
        $this->assertNull($c->end_voucher_id);
        $this->nobody();
        $this->assertSame(1, Contracts::run()['books']);
        $this->assertSame([500, 0, 0, 200, 300], $this->books());
        $this->pay($c, 200);
        $this->assertSame([500, 0, 0, 0, 500], $this->books());
        $this->refused('nothing_owed', fn () => $this->pay($c, 1));
    }

    public function test_payments_undone_from_both_pages_and_what_cannot_go(): void
    {
        $c = $this->running();
        $key = (string) Str::uuid();
        $one = $this->pay($c, 500, ['form_key' => $key]);
        $this->assertTrue($one->is($this->pay($c, 500, ['form_key' => $key])));
        $two = $this->pay($c, 700, ['method' => 'bkash']);
        $this->refused('too_much', fn () => $this->pay($c, 801));
        ContractMoney::undo((string) $c->business_id, $c->number, (string) $one->getKey(), 'ভুল লেখা হয়েছে', $this->asProvider());
        Vouchers::reverse($two->voucher_id === null ? null : Voucher::withoutGlobalScope('business')->findOrFail($two->voucher_id), 'ভুল লেখা হয়েছে');
        $this->assertSame([0, 0], [ContractPayment::query()->whereNull('undone_at')->count(), $c->refresh()->paid()]);
        $this->assertSame([0, 0, 2000, 2000, 0], $this->books());

        $this->expectException(VoucherException::class);
        Vouchers::reverse(Voucher::withoutGlobalScope('business')->findOrFail($c->start_voucher_id), 'ভুল লেখা হয়েছে');
    }

    public function test_without_books_nothing_is_written(): void
    {
        $this->shop()->forceFill(['settings' => ['service_books' => ['auto' => false, 'accounts' => (object) []]]])->save();
        $this->cool->unsetRelation('business');
        $c = $this->running();
        $this->pay($c, 1200);
        $this->doneVisit($this->visitOf($c));
        $this->assertFalse($c->in_books);
        $this->assertSame(0, Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'like', 'service_plan%')->count());
        $this->assertSame([50000, 80000], [$c->refresh()->worked(), $c->owed()]);
    }

    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (ContractException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('service_contracts.', $e->userMessage());
        }
    }
}
