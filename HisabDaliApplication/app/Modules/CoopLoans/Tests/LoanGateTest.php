<?php

namespace App\Modules\CoopLoans\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopLoans\Models\CoopLoanPermit;
use App\Modules\CoopLoans\Support\LoanGate;
use App\Modules\CoopLoans\Support\LoanPermits;
use App\Modules\CoopLoans\Support\LoanRequests;
use App\Modules\CoopLoans\Support\MemberLoans;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\LoanException;
use App\Modules\Loans\Support\Loans;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M49.03 Nothing is lent to a member before a platform admin has written down both legal papers: asked in every service, not only on the pages. Added by hand (batch 30). */
class LoanGateTest extends TestCase
{
    use LoanSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCoop();
    }

    /** @param Closure(): mixed $do */
    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
            $this->fail("not refused: {$reason}");
        } catch (CoopException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());
        }
    }

    /** @return array<string, mixed> a loan as M13.05 takes it */
    private function plain(Party $party, array $with = []): array
    {
        return $with + ['loan_kind' => 'lending', 'party_id' => $party->getKey(), 'started_on' => '2026-12-23', 'amount_paisa' => 1000_00, 'account_id' => $this->coopCash];
    }

    private function loansRefuse(Closure $do): void
    {
        try {
            $do();
            $this->fail('lent although shut');
        } catch (LoanException $e) {
            $this->assertSame('coop_loans.shut.loans', $e->key);
            $this->assertStringContainsString('বন্ধ', $e->userMessage());
        }
    }

    public function test_it_is_shut_for_everybody_at_the_start_and_needs_both_papers(): void
    {
        $this->assertSame(0, CoopLoanPermit::query()->count());
        $this->assertFalse(LoanGate::open($this->coop));
        $this->assertSame('platform', LoanGate::closed($this->coop));
        // The paper of the association alone opens nothing.
        LoanPermits::open($this->coop, $this->paper(), $this->admin());
        $this->assertSame('platform', LoanGate::closed($this->coop));
        // Both do.
        $this->openPlatform();
        $this->assertTrue(LoanGate::open($this->coop));
        $this->assertSame('', LoanGate::why($this->coop));
        // Another association has no paper of its own.
        $other = $this->signInOwner('cooperative')['business'];
        $this->assertSame('none', LoanGate::closed($other));
    }

    public function test_the_platform_alone_opens_nobody(): void
    {
        $this->openPlatform();
        $this->assertSame('none', LoanGate::closed($this->coop));
        $this->refused('shut', fn () => $this->asked());
    }

    public function test_an_ended_paper_shuts_new_loans_by_itself(): void
    {
        $this->openGate(['valid_until' => '2026-12-31']);
        $yes = LoanRequests::approve($this->asked(), '2026-12-22', 'সভায় সবার মতে', $this->coopOwner);
        $this->coopClock('2026-12-31 23:30');
        $this->assertTrue(LoanGate::open($this->coop));
        $this->coopClock('2027-01-01 00:30');
        $this->assertSame('ended', LoanGate::closed($this->coop));
        $this->refused('shut', fn () => MemberLoans::payOut($yes, ['day' => '2027-01-01', 'account_id' => $this->coopCash, 'first_due_on' => '2027-01-08'], $this->coopUserId));
        $this->assertSame(CoopLoan::APPROVED, $yes->refresh()->status);
    }

    public function test_every_step_that_lends_is_refused_while_shut_and_money_back_is_not(): void
    {
        $permit = $this->openGate();
        $running = $this->given();
        $waiting = $this->asked(['party_id' => (string) $this->members[2]->getKey()]);
        $yes = LoanRequests::approve($this->asked(['party_id' => (string) $this->members[3]->getKey()]), '2026-12-22', 'সভায় সবার মতে', $this->coopOwner);
        LoanPermits::shut($permit, 'কাগজে গরমিল', $this->admin());
        $this->assertSame('shut', LoanGate::closed($this->coop));
        $before = [Voucher::query()->count(), Loan::query()->count(), CoopLoan::query()->count()];

        $this->refused('shut', fn () => $this->asked(['party_id' => (string) $this->members[4]->getKey()]));
        $this->refused('shut', fn () => LoanRequests::change($waiting, $this->wish(['party_id' => (string) $this->members[2]->getKey()])));
        $this->refused('shut', fn () => LoanRequests::approve($waiting, '2026-12-23', 'সভায় সবার মতে', $this->coopOwner));
        $this->refused('shut', fn () => MemberLoans::payOut($yes, ['day' => '2026-12-23', 'account_id' => $this->coopCash, 'first_due_on' => '2026-12-30'], $this->coopUserId));
        // The same through M13.05: a new loan, one from an old book, a dadan, and more money on the loan that runs.
        $this->loansRefuse(fn () => Loans::create($this->coop, $this->plain($this->members[4]), $this->coopUserId));
        $this->loansRefuse(fn () => Loans::create($this->coop, $this->plain($this->members[4], ['is_opening' => true, 'opening_date' => '2026-12-23']), $this->coopUserId));
        $this->loansRefuse(fn () => Loans::create($this->coop, $this->plain($this->members[4], ['loan_kind' => 'dadan_given']), $this->coopUserId));
        $this->assertSame($before, [Voucher::query()->count(), Loan::query()->count(), CoopLoan::query()->count()]);

        // Money that comes back is taken, a no is written, a request is taken back.
        MemberLoans::take($running, $this->money(550_00), $this->coopUserId);
        $this->assertSame(4950_00, MemberLoans::owed($this->members[1]));
        LoanRequests::refuse($waiting, '2026-12-23', 'কাগজ না আসা পর্যন্ত নয়', $this->coopUserId);
        LoanRequests::withdraw($yes, 'এখন লাগবে না', $this->coopUserId);
        $this->assertSame([CoopLoan::REFUSED, CoopLoan::WITHDRAWN], [$waiting->refresh()->status, $yes->refresh()->status]);
    }

    public function test_the_voucher_itself_is_refused_too(): void
    {
        // A loan from before the person was a member (M13.05).
        $old = Loans::create($this->coop, $this->plain($this->person()), $this->coopUserId);
        $old->party->roles()->create(['role_key' => 'member']);

        try {
            Loans::record($old, 'more', ['voucher_date' => '2026-12-23', 'account_id' => $this->coopCash, 'principal_paisa' => 100_00], $this->coopUserId);
            $this->fail('more money although shut');
        } catch (VoucherException $e) {
            $this->assertSame('coop_loans_shut', $e->codeKey);
        }

        try {
            Vouchers::create($this->coop, 'loan_given', ['voucher_date' => '2026-12-23', 'party_id' => $old->party_id, 'operation_id' => $old->operation_id], [
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => Loans::loanAccount($this->coop, 'lending')->getKey(), 'side' => 'debit', 'amount_paisa' => 100_00, 'party_id' => $old->party_id, 'operation_id' => $old->operation_id],
                ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $this->coopCash, 'amount_paisa' => 100_00]], $this->coopUserId, 'app');
            $this->fail('a voucher of the app although shut');
        } catch (VoucherException $e) {
            $this->assertSame('coop_loans_shut', $e->codeKey);
        }

        // What he owes can still come back there.
        Loans::record($old, 'back', ['voucher_date' => '2026-12-23', 'account_id' => $this->coopCash, 'principal_paisa' => 400_00], $this->coopUserId);
        $this->assertSame(600_00, Loans::balance($old));
    }

    public function test_everything_else_of_loans_stays_as_it_is(): void
    {
        // Not a member: lent as ever. Money borrowed from a member: no loan to him.
        $this->assertSame(1000_00, Loans::balance(Loans::create($this->coop, $this->plain($this->person()), $this->coopUserId)));
        $taken = Loans::create($this->coop, $this->plain($this->members[1], ['loan_kind' => 'borrowing']), $this->coopUserId);
        $this->assertSame(1000_00, Loans::balance($taken));
        // A shop, and a mosque with members, are no associations.
        $shop = $this->signInOwner('retail')['business'];
        BusinessBooks::setUp($shop);
        $party = (new Party(['name' => 'ক্রেতা']))->forceFill(['business_id' => $shop->getKey()]);
        $party->save();
        $this->assertSame(1000_00, Loans::balance(Loans::create($shop, ['account_id' => SalesBook::cashAccountId($shop)] + $this->plain($party))));
    }

    public function test_somebody_who_was_a_member_until_yesterday_counts_too(): void
    {
        $this->members[5]->allRoles()->where('role_key', 'member')->update(['archived_at' => now()]);
        $this->loansRefuse(fn () => Loans::create($this->coop, $this->plain($this->members[5]->refresh()), $this->coopUserId));
    }

    public function test_the_form_of_loans_says_why(): void
    {
        $this->post(route('panel.loans.store'), ['loan_kind' => 'lending', 'party_id' => $this->members[1]->getKey(), 'started_on' => '2026-12-23', 'amount' => '১০০০', 'account_id' => $this->coopCash])->assertSessionHasErrors('party_id');
        $this->assertSame(0, Loan::query()->count());
        // Also while it is open no money goes out here: the words say so and the page leads to the page of members' loans.
        $this->openGate();
        $this->from(route('panel.loans.create'))->followingRedirects()->post(route('panel.loans.store'), ['loan_kind' => 'lending', 'party_id' => $this->members[1]->getKey(), 'started_on' => '2026-12-23', 'amount' => '১০০০', 'account_id' => $this->coopCash])
            ->assertOk()->assertSee(__('coop_loans.by_request'))->assertSee(__('coop_loans.to_page'))->assertSee(route('panel.coop_loans.index'), false);
        $this->assertSame(0, Loan::query()->count());
    }

    public function test_while_open_money_goes_out_only_by_request_and_approval(): void
    {
        $before = Loans::create($this->coop, $this->plain($this->person()), $this->coopUserId);
        $before->party->roles()->create(['role_key' => 'member']);
        $this->openGate();
        $asked = function (Closure $do): void {
            try {
                $do();
                $this->fail('lent without a request');
            } catch (LoanException|VoucherException $e) {
                $this->assertStringContainsString('by_request', $e instanceof LoanException ? $e->key : $e->codeKey);
            }
        };
        $have = Voucher::query()->count();
        $asked(fn () => Loans::create($this->coop, $this->plain($this->members[1]), $this->coopUserId));
        $asked(fn () => Loans::create($this->coop, $this->plain($this->members[1], ['loan_kind' => 'dadan_given']), $this->coopUserId));
        $asked(fn () => Loans::record($before, 'more', ['voucher_date' => '2026-12-23', 'account_id' => $this->coopCash, 'principal_paisa' => 100_00], $this->coopUserId));
        // A second voucher onto a loan that was approved and paid out.
        $loan = $this->given();
        $asked(fn () => Vouchers::create($this->coop, 'loan_given', ['voucher_date' => '2026-12-23', 'party_id' => $loan->party_id, 'operation_id' => $loan->loan->operation_id], [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => Loans::loanAccount($this->coop, 'lending')->getKey(), 'side' => 'debit', 'amount_paisa' => 100_00, 'party_id' => $loan->party_id, 'operation_id' => $loan->loan->operation_id],
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $this->coopCash, 'amount_paisa' => 100_00]], $this->coopUserId, 'app'));
        $this->assertSame($have + 1, Voucher::query()->count());
        // What the form sends cannot call itself a loan of the committee.
        $this->post(route('panel.loans.store'), ['loan_kind' => 'lending', 'party_id' => $this->members[2]->getKey(), 'started_on' => '2026-12-23', 'amount' => '1000', 'account_id' => $this->coopCash, 'charge_account' => '4976'])->assertSessionHasErrors('party_id');
        $this->assertSame($have + 1, Voucher::query()->count());
        // A loan from an old book moves no money, so it is written there.
        $old = Loans::create($this->coop, $this->plain($this->members[2], ['is_opening' => true, 'opening_date' => '2026-12-23']), $this->coopUserId);
        $this->assertSame([1000_00, false], [Loans::balance($old), $old->isMemberLoan()]);
    }

    public function test_the_papers_count_only_while_the_module_is_on(): void
    {
        $this->openGate();
        $this->assertTrue(LoanGate::open($this->coop));
        $this->coop->modules()->where('module', 'M49')->update(['enabled' => false]);
        $this->assertSame('none', LoanGate::closed($this->coop));
        $this->loansRefuse(fn () => Loans::create($this->coop, $this->plain($this->members[1]), $this->coopUserId));
        // Nor do they open another society.
        $this->coop->modules()->where('module', 'M49')->update(['enabled' => true]);
        $other = $this->signInOwner('cooperative')['business'];
        $this->assertSame([true, 'none'], [LoanGate::open($this->coop), LoanGate::closed($other)]);
    }

    public function test_nothing_opens_without_the_whole_paper_or_the_right_admin(): void
    {
        foreach (['given_by', 'number', 'issued_on', 'checked_by', 'words'] as $box) {
            $this->refused('needed', fn () => LoanPermits::open(null, $this->paper([$box => ' ']), $this->admin()));
            $this->refused('needed', fn () => LoanPermits::open($this->coop, $this->paper([$box => null]), $this->admin()));
        }

        $this->refused('kind', fn () => LoanPermits::open($this->coop, $this->paper(['kind' => 'opinion']), $this->admin()));
        $this->refused('future', fn () => LoanPermits::open($this->coop, $this->paper(['issued_on' => '2026-12-24']), $this->admin()));
        $this->refused('until', fn () => LoanPermits::open($this->coop, $this->paper(['valid_until' => null]), $this->admin()));
        $this->refused('over', fn () => LoanPermits::open($this->coop, $this->paper(['valid_until' => '2026-12-22']), $this->admin()));
        $this->refused('not_association', fn () => LoanPermits::open($this->signInOwner('retail')['business'], $this->paper(), $this->admin()));
        // The owner of the society himself, and an admin who may only look.
        $this->refused('not_you', fn () => LoanPermits::open($this->coop, $this->paper(), $this->coopOwner));
        $this->refused('not_you', fn () => LoanPermits::open(null, $this->paper(), $this->signInAdmin(['operations'])));
        $this->assertSame(0, CoopLoanPermit::query()->count());
    }

    public function test_a_new_paper_takes_the_place_of_the_old_and_everything_is_in_the_log(): void
    {
        $first = $this->openGate();
        $second = LoanPermits::open($this->coop, $this->paper(['kind' => 'mra', 'number' => 'নমুনা-৯৯', 'valid_until' => null, 'no_end' => true]), $this->admin());
        $this->assertNotNull($first->refresh()->shut_at);
        $this->assertTrue(LoanGate::open($this->coop));
        $this->refused('reason', fn () => LoanPermits::shut($second, ' ', $this->admin()));
        LoanPermits::shut($second, 'মেয়াদ নিয়ে প্রশ্ন', $this->admin());
        LoanPermits::shut($second, 'আরেকজনের কথা', $this->admin());
        $this->assertSame('মেয়াদ নিয়ে প্রশ্ন', $second->refresh()->shut_reason);
        $this->assertFalse(LoanGate::open($this->coop));
        LoanPermits::shut(LoanPermits::current(null), 'আইন বদলেছে', $this->admin());
        $this->assertSame('platform', LoanGate::closed($this->coop));
        $events = AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'admin.coop_loan.%')->get();
        $this->assertSame(['admin.coop_loan.opened' => 3, 'admin.coop_loan.shut' => 2], $events->countBy('event')->sortKeys()->all());
        $this->assertTrue($events->every(fn ($e) => $e->actor_type === 'admin' && $e->actor_user_id === $this->admin()->getKey()));
        $this->assertSame(1, $events->whereNull('business_id')->where('event', 'admin.coop_loan.opened')->count());
    }

    public function test_the_database_keeps_one_open_paper_each(): void
    {
        $this->openGate();
        $row = ['kind' => 'mra', 'given_by' => 'x', 'number' => 'x', 'issued_on' => '2026-12-01', 'checked_by' => 'x', 'words' => 'x'];

        foreach ([['business_id' => $this->coop->getKey()], ['business_id' => null, 'kind' => 'opinion']] as $where) {
            try {
                DB::transaction(fn () => DB::table('coop_loan_permits')->insert($where + $row + ['id' => (string) Str::uuid()]));
                $this->fail('two open papers');
            } catch (QueryException $e) {
                $this->assertStringContainsString('unique', $e->getMessage());
            }
        }
    }

    private function person(): Party
    {
        $party = (new Party(['name' => 'বাইরের লোক']))->forceFill(['business_id' => $this->coop->getKey()]);
        $party->save();

        return $party;
    }
}
