<?php

namespace App\Modules\Loans\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\Schedule;
use App\Models\Voucher;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\LoanException;
use App\Modules\Loans\Support\Loans;
use App\Modules\Loans\Support\LoanSchedule;
use App\Modules\Parties\Models\Party;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M13.05 Loans and দাদন: vouchers LR, LP, LG, LC and the opening loan,
 * balance from the ledger, settle and reopen, instalments, reversal order,
 * pages. Hand-written; not run in the build sandbox. Needs the permission
 * rows core.ledger.loan.update / reverse / export (SHARED CHANGES).
 */
class LoanTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class]);
        $this->owner = $this->signInOwner('farm');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
    }

    private function day(int $daysAgo): string
    {
        return now('Asia/Dhaka')->subDays($daysAgo)->toDateString();
    }

    private function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    private function party(string $name = 'গ্রাম সমিতি'): Party
    {
        $party = new Party;
        $party->forceFill(['business_id' => $this->business->id, 'name' => $name])->save();

        return $party;
    }

    private function balance(string $code, ?string $operationId = null): int
    {
        $row = DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $this->business->id)->where('accounts.code', $code)
            ->when($operationId, fn ($q) => $q->where('ledger_lines.operation_id', $operationId))
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return (int) $row->d - (int) $row->c;
    }

    private function borrow(array $changes = []): Loan
    {
        return Loans::create($this->business, array_replace([
            'loan_kind' => 'borrowing', 'party_id' => $this->party()->id, 'started_on' => $this->day(40),
            'amount_paisa' => 3000000, 'fee_paisa' => 30000, 'account_id' => $this->account('1010'),
        ], $changes), $this->owner['user']->id);
    }

    public function test_a_loan_taken_with_a_fee_posts_the_whole_amount_on_2100(): void
    {
        $loan = $this->borrow();

        $this->assertStringStartsWith('LN-', $loan->code);
        $this->assertSame(-3000000, $this->balance('2100', $loan->operation_id));
        $this->assertSame(2970000, $this->balance('1010'));
        $this->assertSame(30000, $this->balance('5210', $loan->operation_id));
        $this->assertSame(3000000, Loans::balance($loan));
        $this->assertSame('loan_received', $loan->firstVoucher->voucher_type);
        $this->assertTrue($loan->party->roles()->where('role_key', 'lender')->exists());
    }

    public function test_an_instalment_lowers_the_balance_and_its_charge_is_an_expense(): void
    {
        $loan = $this->borrow();
        $voucher = Loans::record($loan, 'back', ['voucher_date' => $this->day(5), 'account_id' => $this->account('1010'),
            'principal_paisa' => 500000, 'interest_paisa' => 50000], $this->owner['user']->id);

        $this->assertSame('loan_repayment', $voucher->voucher_type);
        $this->assertSame(2500000, Loans::balance($loan));
        $this->assertSame(80000, $this->balance('5210', $loan->operation_id));
        $this->assertSame(2970000 - 550000, $this->balance('1010'));
    }

    public function test_principal_above_the_balance_is_refused_online(): void
    {
        $loan = $this->borrow();

        $this->expectException(LoanException::class);
        Loans::record($loan, 'back', ['voucher_date' => $this->day(1), 'account_id' => $this->account('1010'), 'principal_paisa' => 3000001]);
    }

    public function test_paying_the_whole_balance_settles_and_a_reversal_reopens(): void
    {
        $loan = $this->borrow(['plan' => ['freq' => 'monthly', 'instalment_paisa' => 1500000, 'first_due_on' => $this->day(10), 'count' => 2, 'remind_before_days' => 3]]);
        $voucher = Loans::record($loan, 'back', ['voucher_date' => $this->day(1), 'account_id' => $this->account('1010'), 'principal_paisa' => 3000000]);

        $loan->refresh();
        $this->assertTrue($loan->isSettled());
        $this->assertSame('settled', $loan->operation->status);
        $this->assertSame(Schedule::COMPLETED, Schedule::withoutGlobalScope('business')->find($loan->schedule_id)->status);

        Loans::reverse($loan, $voucher, 'ভুল করে পুরো টাকা লেখা হয়েছিল');

        $loan->refresh();
        $this->assertFalse($loan->isSettled());
        $this->assertSame(3000000, Loans::balance($loan));
        $this->assertSame(Voucher::REVERSED, $voucher->fresh()->status);
    }

    /** Batch 21: reversed from the page of vouchers, not from the loan. */
    public function test_a_reversal_on_the_page_of_vouchers_reopens_the_loan_too(): void
    {
        $loan = $this->borrow(['plan' => ['freq' => 'monthly', 'instalment_paisa' => 1500000, 'first_due_on' => $this->day(10), 'count' => 2, 'remind_before_days' => 3]]);
        $voucher = Loans::record($loan, 'back', ['voucher_date' => $this->day(1), 'account_id' => $this->account('1010'), 'principal_paisa' => 3000000]);
        $this->assertTrue($loan->refresh()->isSettled());

        try {
            \App\Modules\Vouchers\Support\Vouchers::reverse($loan->firstVoucher, 'প্রথম লেনদেন ভুল ছিল, আবার লিখব');
            $this->fail('The first entry went before the later one.');
        } catch (\App\Modules\Vouchers\Support\VoucherException $e) {
            $this->assertSame('loan_later_first', $e->codeKey);
        }

        \App\Modules\Vouchers\Support\Vouchers::reverse($voucher, 'ভুল করে পুরো টাকা লেখা হয়েছিল');
        $this->assertFalse($loan->refresh()->isSettled());
        $this->assertSame('overdue', LoanSchedule::instalments($loan)[0]['state']);
        $this->assertSame(0, DB::table('schedule_occurrences')->where('schedule_id', $loan->schedule_id)->where('status', 'done')->count());
    }

    public function test_the_first_entry_waits_until_later_entries_are_reversed(): void
    {
        $loan = $this->borrow();
        Loans::record($loan, 'back', ['voucher_date' => $this->day(1), 'account_id' => $this->account('1010'), 'principal_paisa' => 100000]);

        $this->expectException(LoanException::class);
        Loans::reverse($loan, $loan->firstVoucher, 'প্রথম লেনদেন ভুল ছিল, আবার লিখব');
    }

    public function test_money_lent_and_received_back_with_interest(): void
    {
        $loan = Loans::create($this->business, [
            'loan_kind' => 'lending', 'party_id' => $this->party('মতিন')->id, 'started_on' => $this->day(30),
            'amount_paisa' => 800000, 'account_id' => $this->account('1010'),
        ]);

        $this->assertStringStartsWith('LD-', $loan->code);
        $this->assertSame(800000, $this->balance('1120', $loan->operation_id));

        $v = Loans::record($loan, 'back', ['voucher_date' => $this->day(1), 'account_id' => $this->account('1010'),
            'principal_paisa' => 300000, 'interest_paisa' => 20000]);

        $this->assertSame('loan_collected', $v->voucher_type);
        $this->assertSame(500000, Loans::balance($loan));
        $this->assertSame(-20000, $this->balance('4090', $loan->operation_id));
        $this->assertSame(320000, (int) $v->paid_paisa);
    }

    public function test_an_opening_loan_posts_against_opening_equity_and_moves_no_cash(): void
    {
        $loan = $this->borrow(['is_opening' => true, 'opening_date' => $this->day(40), 'fee_paisa' => 0, 'account_id' => null]);

        $this->assertSame('opening_balance', $loan->firstVoucher->voucher_type);
        $this->assertSame(3000000, Loans::balance($loan));
        $this->assertSame(0, $this->balance('1010'));
        $this->assertSame(3000000, $this->balance('3030'));
    }

    public function test_instalments_follow_the_money(): void
    {
        $loan = $this->borrow(['plan' => ['freq' => 'monthly', 'instalment_paisa' => 550000, 'first_due_on' => $this->day(35), 'count' => 6, 'remind_before_days' => 3]]);
        Loans::record($loan, 'back', ['voucher_date' => $this->day(30), 'account_id' => $this->account('1010'), 'principal_paisa' => 500000, 'interest_paisa' => 50000]);

        $rows = LoanSchedule::instalments($loan->refresh());

        $this->assertCount(6, $rows);
        $this->assertSame('paid', $rows[0]['state']);
        $this->assertSame('overdue', $rows[1]['state']);
        $this->assertSame(2, LoanSchedule::next($loan)['no']);
    }

    public function test_a_fee_as_large_as_the_loan_is_refused(): void
    {
        $this->expectException(LoanException::class);
        $this->borrow(['fee_paisa' => 3000000]);
    }

    public function test_loan_pages(): void
    {
        $party = $this->party('বশির');

        $this->get(route('panel.loans.index'))->assertOk();
        $this->get(route('panel.loans.create'))->assertOk();

        $this->post(route('panel.loans.store'), [
            'loan_kind' => 'borrowing', 'party_id' => $party->id, 'started_on' => $this->day(3), 'amount' => '১০০০০',
            'fee' => '১০০', 'account_id' => $this->account('1010'),
            'plan_freq' => 'monthly', 'instalment' => '২০০০', 'first_due_on' => now('Asia/Dhaka')->addMonth()->toDateString(), 'instalment_count' => '৫',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $loan = Loan::withoutGlobalScope('business')->where('party_id', $party->id)->firstOrFail();
        $this->assertSame(1000000, (int) $loan->principal_paisa);
        $this->assertSame(5, (int) $loan->instalment_count);

        $this->get(route('panel.loans.show', $loan))->assertOk()->assertSee($loan->code);
        $this->get(route('panel.loans.money', [$loan, 'action' => 'back']))->assertOk();
        $this->post(route('panel.loans.money.store', $loan), [
            'action' => 'back', 'voucher_date' => $this->day(0), 'account_id' => $this->account('1010'), 'principal' => '২০০০',
        ])->assertSessionHasNoErrors()->assertRedirect(route('panel.loans.show', $loan));
        $this->assertSame(800000, Loans::balance($loan));

        $this->get(route('panel.loans.terms', $loan))->assertOk();
        $this->put(route('panel.loans.terms.update', $loan), ['name' => 'সমিতির ঋণ', 'version' => $loan->fresh()->version])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('সমিতির ঋণ', $loan->fresh()->name);
        $this->assertNull($loan->fresh()->schedule_id);

        $this->get(route('panel.loans.index', ['tab' => 'due']))->assertOk();
        $this->get(route('panel.loans.export', $loan))->assertOk();
    }
}
