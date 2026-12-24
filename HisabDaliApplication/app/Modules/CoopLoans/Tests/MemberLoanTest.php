<?php

namespace App\Modules\CoopLoans\Tests;

use App\Models\AuditLog;
use App\Models\ScheduleOccurrence;
use App\Models\Voucher;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopLoans\Models\CoopLoanLet;
use App\Modules\CoopLoans\Support\LoanEntries;
use App\Modules\CoopLoans\Support\LoanFigures;
use App\Modules\CoopLoans\Support\LoanReport;
use App\Modules\CoopLoans\Support\LoanRequests;
use App\Modules\CoopLoans\Support\LoanTerms;
use App\Modules\CoopLoans\Support\MemberLoans;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopSavings\Support\Collect;
use App\Modules\Loans\Support\LoanException;
use App\Modules\Loans\Support\Loans;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Operations\Support\ReminderJob;
use App\Modules\Operations\Support\ScheduleJob;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M49.03 A loan of a member from the request to the last taka: limits, the yes, paying out, sharing between loan and charge, letting off, undoing, the report. Added by hand (batch 30). */
class MemberLoanTest extends TestCase
{
    use LoanSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCoop();
        $this->openGate();
    }

    /** @param Closure(): mixed $do */
    private function refused(string $reason, Closure $do, ?string $field = null): void
    {
        try {
            $do();
            $this->fail("not refused: {$reason}");
        } catch (CoopException $e) {
            $this->assertSame($reason, $e->reason);
            $field !== null && $this->assertSame($field, $e->field);
        }
    }

    public function test_the_charge_is_the_societys_own_figure_and_the_plan_adds_up(): void
    {
        $this->assertSame([0, 500_00, 600_00, 12_35], [LoanTerms::charge(5000_00, 'none', 7), LoanTerms::charge(5000_00, 'fixed', 500_00), LoanTerms::charge(5000_00, 'percent', 1200), LoanTerms::charge(98_80, 'percent', 1250)]);
        $this->assertSame(['each' => 550_00, 'last' => 550_00], LoanTerms::share(5500_00, 10));
        $this->assertSame(['each' => 334_00, 'last' => 332_00], LoanTerms::share(1000_00, 3));
        $this->assertSame(['each' => 100_50, 'last' => 100_50], LoanTerms::share(100_50, 1));
        // Whole taka would leave nothing for the last ones: down to the paisa.
        $this->assertSame(['each' => 1_93, 'last' => 1_57], LoanTerms::share(100_00, 52));
        $this->assertNull(LoanTerms::share(10_00, 52));
    }

    public function test_from_the_request_to_the_last_taka(): void
    {
        $loan = $this->given();
        $this->assertSame([CoopLoan::PAID, 1, 5000_00, 500_00], [$loan->status, $loan->number, $loan->amount_paisa, $loan->charge_paisa]);
        // The charge is not income yet and nobody owes it in the books.
        $this->assertSame([5000_00, 0, 5000_00], [$this->coopBooks('1120', $this->members[1]), $this->coopBooks('4976'), $this->coopBooks('1010')]);
        $this->assertSame(5500_00, MemberLoans::owed($this->members[1]));
        $f = LoanFigures::one($loan);
        $this->assertSame([10, 550_00, '2026-12-30', 0], [count($f['rows']), $f['rows'][0]['amount'], $f['rows'][0]['day'], $f['due']]);

        // Two instalments late, then one and a half come.
        $this->coopClock('2027-01-07 10:00');
        $f = LoanFigures::one($loan);
        $this->assertSame([1100_00, 1100_00, 8], [$f['due'], $f['late'], $f['late_days']]);
        MemberLoans::take($loan, $this->money(825_00, ['day' => '2027-01-07']), $this->coopUserId);
        $this->assertSame([5000_00 - 750_00, -75_00], [$this->coopBooks('1120', $this->members[1]), $this->coopBooks('4976')]);
        $f = LoanFigures::one($loan);
        $this->assertSame([4675_00, 275_00, 'paid', 'late'], [$f['left'], $f['due'], $f['rows'][0]['state'], $f['rows'][1]['state']]);

        // More than is left is refused, all that is left closes both sides to the paisa.
        $this->refused('more', fn () => MemberLoans::take($loan, $this->money(4675_01, ['day' => '2027-01-07']), $this->coopUserId), 'sum');
        MemberLoans::take($loan, $this->money(333_33, ['day' => '2027-01-07']), $this->coopUserId);
        MemberLoans::take($loan, $this->money(4341_67, ['day' => '2027-01-07']), $this->coopUserId);
        $this->assertSame([0, -500_00, 0], [$this->coopBooks('1120', $this->members[1]), $this->coopBooks('4976'), MemberLoans::owed($this->members[1])]);
        $this->assertTrue($loan->loan->refresh()->isSettled());
        $this->refused('settled', fn () => MemberLoans::take($loan, $this->money(1_00, ['day' => '2027-01-07']), $this->coopUserId));
    }

    public function test_a_form_sent_twice_does_it_once(): void
    {
        $key = (string) Str::uuid();
        $first = $this->asked(['form_key' => $key]);
        $this->assertTrue($first->is($this->asked(['form_key' => $key])));
        LoanRequests::approve($first, '2026-12-22', 'সভায় সবার মতে', $this->coopOwner);
        $pay = ['day' => '2026-12-23', 'account_id' => $this->coopCash, 'first_due_on' => '2026-12-30', 'form_key' => (string) Str::uuid()];
        MemberLoans::payOut($first, $pay, $this->coopUserId);
        $loan = MemberLoans::payOut($first, $pay, $this->coopUserId);
        $this->refused('state', fn () => MemberLoans::payOut($first, ['form_key' => (string) Str::uuid()] + $pay, $this->coopUserId));
        $all = $this->money(5500_00);
        $this->assertTrue(MemberLoans::take($loan, $all, $this->coopUserId)->is(MemberLoans::take($loan, $all, $this->coopUserId)));
        $this->assertSame([1, 1], [Voucher::query()->where('voucher_type', 'loan_given')->count(), Voucher::query()->where('voucher_type', 'loan_collected')->count()]);
    }

    public function test_who_may_ask_and_who_may_stand_surety(): void
    {
        Members::end($this->coop, $this->members[5], '2026-12-22', null);
        $this->refused('not_member', fn () => $this->asked(['party_id' => (string) $this->members[5]->getKey()]), 'party_id');
        $this->refused('surety', fn () => $this->asked(['guarantors' => [(string) $this->members[5]->getKey()]]), 'guarantors');
        $this->refused('surety_self', fn () => $this->asked(['guarantors' => [(string) $this->members[1]->getKey()]]));
        // Somebody of another society is nobody here.
        $other = $this->signInOwner('cooperative')['business'];
        $stranger = Members::add($other, ['name' => 'অন্য সমিতির লোক'], $this->coopUserId);
        $this->asCoopOwner();
        $this->refused('not_member', fn () => $this->asked(['party_id' => (string) $stranger->getKey()]));
        $this->refused('surety', fn () => $this->asked(['guarantors' => [(string) $stranger->getKey()]]));
        $this->refused('charge', fn () => $this->asked(['charge_value' => 0]), 'charge');
        $loan = $this->asked(['guarantors' => [(string) $this->members[2]->getKey(), (string) $this->members[2]->getKey(), (string) $this->members[3]->getKey()]]);
        $this->assertSame(2, $loan->guarantors()->count());
        // A member who left meanwhile gets no yes and no money.
        $yes = LoanRequests::approve($loan, '2026-12-22', 'সভায় সবার মতে', $this->coopOwner);
        $this->members[1]->allRoles()->where('role_key', 'member')->update(['archived_at' => now()]);
        $this->refused('not_member', fn () => MemberLoans::payOut($yes, ['day' => '2026-12-23', 'account_id' => $this->coopCash, 'first_due_on' => '2026-12-30'], $this->coopUserId));
    }

    public function test_nobody_says_yes_to_himself_and_a_changed_request_needs_a_new_look(): void
    {
        $loan = $this->asked();
        $this->coopOwner->forceFill(['mobile' => $this->members[1]->mobile, 'mobile_verified_at' => now()])->save();
        $this->refused('own_loan', fn () => LoanRequests::approve($loan, '2026-12-22', 'আমি রাজি', $this->coopOwner));
        $this->coopOwner->forceFill(['mobile' => '+8801711000999'])->save();
        LoanRequests::change($loan, $this->wish(['amount_paisa' => 6000_00]));
        $this->refused('changed', fn () => LoanRequests::approve($loan, '2026-12-22', 'সভায় সবার মতে', $this->coopOwner, 5500_00));
        $this->refused('words', fn () => LoanRequests::approve($loan, '2026-12-22', ' ', $this->coopOwner), 'words');
        $this->refused('before', fn () => LoanRequests::approve($loan, '2026-12-19', 'সভায়', $this->coopOwner), 'day');
        LoanRequests::approve($loan, '2026-12-22', 'সভায় সবার মতে', $this->coopOwner, 6500_00);
        $this->refused('state', fn () => LoanRequests::change($loan, $this->wish()));
        $this->refused('state', fn () => LoanRequests::approve($loan, '2026-12-22', 'আবার', $this->coopOwner));
        $this->refused('before_yes', fn () => MemberLoans::payOut($loan, ['day' => '2026-12-21', 'account_id' => $this->coopCash, 'first_due_on' => '2026-12-30'], $this->coopUserId));
    }

    public function test_the_limits_of_the_society_start_empty_and_hold_once_they_are_set(): void
    {
        $this->assertSame([null, null, false, null], array_values(array_intersect_key(CoopSettings::of($this->coop), array_flip(['loan_times', 'loan_most_paisa', 'loan_one', 'loan_guarantors']))));
        $loan = $this->asked();
        CoopSettings::save($this->coop, ['loan_times' => 3]);
        $this->refused('over', fn () => LoanRequests::approve($loan, '2026-12-22', 'সভায়', $this->coopOwner));
        // ৳2,000 of savings bear a loan of ৳6,000.
        Collect::old($this->coop->refresh(), [(string) $this->members[1]->getKey() => ['main' => 2000_00]], ['day' => '2026-12-01', 'key' => (string) Str::uuid()], $this->coopUserId);
        LoanRequests::approve($loan, '2026-12-22', 'সভায়', $this->coopOwner);
        CoopSettings::save($this->coop, ['loan_most_paisa' => 4000_00]);
        $this->refused('over', fn () => MemberLoans::payOut($loan, ['day' => '2026-12-23', 'account_id' => $this->coopCash, 'first_due_on' => '2026-12-30'], $this->coopUserId));
        CoopSettings::save($this->coop, ['loan_most_paisa' => null, 'loan_one' => true]);
        MemberLoans::payOut($loan, ['day' => '2026-12-23', 'account_id' => $this->coopCash, 'first_due_on' => '2026-12-30'], $this->coopUserId);
        $second = $this->asked(['amount_paisa' => 100_00, 'count' => 1, 'charge_kind' => 'none']);
        $this->refused('over', fn () => LoanRequests::approve($second, '2026-12-22', 'সভায়', $this->coopOwner));
        CoopSettings::save($this->coop, ['loan_one' => false, 'loan_guarantors' => 1]);
        $this->refused('over', fn () => LoanRequests::approve($second, '2026-12-22', 'সভায়', $this->coopOwner));
        LoanRequests::change($second, $this->wish(['amount_paisa' => 100_00, 'count' => 1, 'charge_kind' => 'none', 'guarantors' => [(string) $this->members[2]->getKey()]]));
        $this->assertSame(CoopLoan::APPROVED, LoanRequests::approve($second, '2026-12-22', 'সভায়', $this->coopOwner)->status);
    }

    public function test_paid_at_once_with_a_part_of_the_charge_let_off(): void
    {
        $loan = $this->given();
        $this->refused('let_not_all', fn () => MemberLoans::take($loan, $this->money(1000_00, ['let_charge' => 200_00, 'reason' => 'আগে শোধ']), $this->coopUserId));
        $this->refused('let_charge_more', fn () => MemberLoans::take($loan, $this->money(1000_00, ['let_charge' => 500_01, 'reason' => 'আগে শোধ']), $this->coopUserId));
        $voucher = MemberLoans::take($loan, $this->money(5300_00, ['let_charge' => 200_00, 'reason' => 'আগে শোধ']), $this->coopUserId);
        $this->assertSame([0, -300_00, 0], [$this->coopBooks('1120', $this->members[1]), $this->coopBooks('4976'), MemberLoans::owed($this->members[1])]);
        $f = LoanFigures::one($loan);
        $this->assertSame([5300_00, 5300_00, 200_00], [$f['total'], $f['paid'], $f['charge_off']]);
        // Undone from the page of vouchers: the charge is asked for in full again, and the loan runs.
        Vouchers::reverse($voucher, 'ভুল সদস্যের নামে লেখা', $this->coopUserId);
        $this->assertSame([5500_00, 5000_00], [MemberLoans::owed($this->members[1]), $this->coopBooks('1120', $this->members[1])]);
        $this->assertFalse($loan->loan->refresh()->isSettled());
    }

    public function test_letting_off_the_loan_and_the_charge(): void
    {
        $loan = $this->given();
        $form = fn (int $charge, int $sum) => ['day' => '2026-12-23', 'charge' => $charge, 'loan' => $sum, 'reason' => 'অসুস্থ, কমিটির মতে', 'form_key' => (string) Str::uuid()];
        $this->refused('let_charge_too', fn () => MemberLoans::letOff($loan, $form(0, 5000_00), $this->coopUserId), 'charge');
        $this->refused('let_more', fn () => MemberLoans::letOff($loan, $form(0, 5000_01), $this->coopUserId), 'loan');
        $twice = $form(100_00, 1000_00);
        MemberLoans::letOff($loan, $twice, $this->coopUserId);
        MemberLoans::letOff($loan, $twice, $this->coopUserId);
        $this->assertSame([4000_00, 1000_00, 0, 5000_00], [$this->coopBooks('1120', $this->members[1]), $this->coopBooks('5950'), $this->coopBooks('4976'), $this->coopBooks('1010')]);
        $f = LoanFigures::one($loan);
        // The oldest instalments are covered by what was let off of the loan, the last one is smaller.
        $this->assertSame([4400_00, 400_00, 1000_00, 450_00, 0], [$f['left'], $f['charge_left'], $f['loan_off'], end($f['rows'])['amount'], $f['back']]);
        $this->assertSame(1, CoopLoanLet::query()->where('kind', 'charge')->count());

        // The charge that was let off by itself is asked for again, then the rest.
        MemberLoans::undoLet(CoopLoanLet::query()->where('kind', 'charge')->sole(), 'ভুল করে লেখা', $this->coopUserId);
        $this->assertSame(4500_00, MemberLoans::owed($this->members[1]));
        $let = Voucher::query()->where('voucher_type', 'coop_loan_let')->sole();
        MemberLoans::undo($loan, $let, 'ভুল করে লেখা হয়েছিল', $this->coopUserId);
        $this->assertSame([5500_00, 0], [MemberLoans::owed($this->members[1]), $this->coopBooks('5950')]);
        // Everything let off closes the loan.
        MemberLoans::letOff($loan, $form(500_00, 5000_00), $this->coopUserId);
        $this->assertTrue($loan->loan->refresh()->isSettled());
        $this->assertSame(0, MemberLoans::owed($this->members[1]));
        $this->refused('let_settled', fn () => MemberLoans::undoLet(CoopLoanLet::query()->whereNull('undone_at')->where('kind', 'charge')->sole(), 'আবার', $this->coopUserId));
    }

    public function test_undoing_goes_from_the_last_to_the_first(): void
    {
        $loan = $this->given();
        $taken = MemberLoans::take($loan, $this->money(550_00), $this->coopUserId);
        $first = $loan->loan->firstVoucher;
        $keys = array_keys(LoanEntries::undoable($loan, collect(), LoanFigures::one($loan)));
        $this->assertSame(['v:'.$taken->getKey()], $keys);

        try {
            MemberLoans::undo($loan, $first, 'ভুল সদস্যের নামে লেখা', $this->coopUserId);
            $this->fail('the first before the later one');
        } catch (LoanException $e) {
            $this->assertSame('loans.msg.reverse_later_first', $e->key);
        }

        MemberLoans::undo($loan, $taken, 'ভুল সদস্যের নামে লেখা', $this->coopUserId);
        MemberLoans::undo($loan, $first, 'ভুল সদস্যের নামে লেখা', $this->coopUserId);
        $this->assertSame([0, 0, 10000_00, 0], [$this->coopBooks('1120'), $this->coopBooks('4976'), $this->coopBooks('1010'), MemberLoans::owed($this->members[1])]);
        $this->assertTrue(LoanFigures::one($loan->load('loan'))['undone']);
        $this->refused('undone', fn () => MemberLoans::take($loan, $this->money(1_00), $this->coopUserId));
        // The member can ask again.
        $this->assertSame(2, $this->asked()->number);
        // A voucher of something else is not undone here.
        $other = $this->given(['party_id' => (string) $this->members[2]->getKey(), 'amount_paisa' => 1000_00]);
        $this->refused('not_here', fn () => MemberLoans::undo($loan, $other->loan->firstVoucher, 'ভুল জায়গায় চাপ', $this->coopUserId));
    }

    public function test_the_general_page_of_loans_cannot_touch_it(): void
    {
        $loan = $this->given();

        foreach (['back', 'more'] as $action) {
            try {
                Loans::record($loan->loan, $action, ['voucher_date' => '2026-12-23', 'account_id' => $this->coopCash, 'principal_paisa' => 100_00], $this->coopUserId);
                $this->fail($action);
            } catch (LoanException $e) {
                $this->assertSame('coop_loans.own_page', $e->key);
            }
        }

        $this->expectException(LoanException::class);
        Loans::updateTerms($loan->loan, ['name' => 'অন্য নাম'], $this->coopUserId);
    }

    public function test_many_instalments_in_one_press(): void
    {
        $a = $this->given(['amount_paisa' => 2000_00]);
        $b = $this->given(['party_id' => (string) $this->members[2]->getKey(), 'amount_paisa' => 1000_00, 'charge_kind' => 'none']);
        $this->coopClock('2026-12-30 18:00');
        $rows = MemberLoans::dueOn($this->coop);
        $this->assertSame([250_00, 100_00], array_column($rows, 'due'));
        $form = ['day' => '2026-12-30', 'account_id' => $this->coopCash, 'form_key' => (string) Str::uuid()];
        // One wrong row: nothing of the sheet is written.
        $this->refused('more', fn () => MemberLoans::takeMany($this->coop, [(string) $a->getKey() => 250_00, (string) $b->getKey() => 9999_00], $form, $this->coopUserId), 'sums.'.$b->getKey());
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'loan_collected')->count());
        MemberLoans::takeMany($this->coop, [(string) $a->getKey() => 250_00, (string) $b->getKey() => 0], $form, $this->coopUserId);
        MemberLoans::takeMany($this->coop, [(string) $a->getKey() => 250_00, (string) $b->getKey() => 0], $form, $this->coopUserId);
        $this->assertSame([2250_00, 1000_00], [MemberLoans::owed($this->members[1]), MemberLoans::owed($this->members[2])]);
        $this->refused('nothing', fn () => MemberLoans::takeMany($this->coop, [], $form, $this->coopUserId));
    }

    public function test_the_lines_of_the_passbook(): void
    {
        $loan = $this->given();
        $this->coopClock('2026-12-30 18:00');
        $taken = MemberLoans::take($loan, $this->money(550_00, ['day' => '2026-12-30']), $this->coopUserId);
        $lines = MemberLoans::lines($this->members[1], '2026-12-01', '2026-12-31');
        $this->assertSame([['2026-12-23', 5000_00, 0, 5000_00], ['2026-12-30', 0, 550_00, 4500_00]], $lines->map(fn ($l) => [$l->day, $l->out, $l->in, $l->balance])->all());
        $this->assertSame([50_00, (string) $taken->getKey()], [$lines[1]->charge, $lines[1]->voucher_id]);
        // From a later day the balance goes on. The ledger dates an undoing on the day of the entry while its month is open: both are gone then.
        $this->assertSame([4500_00], MemberLoans::lines($this->members[1], '2026-12-30', '2026-12-31')->pluck('balance')->all());
        $this->coopClock('2026-12-31 18:00');
        MemberLoans::undo($loan, $taken, 'ভুল সদস্যের নামে লেখা', $this->coopUserId);
        $this->assertSame([], MemberLoans::lines($this->members[1], '2026-12-30', '2026-12-31')->all());
        $this->assertSame([5000_00], MemberLoans::lines($this->members[1], '2026-12-01', '2026-12-31')->pluck('balance')->all());
        $this->assertTrue(MemberLoans::lines($this->members[2], '2026-12-01', '2026-12-31')->isEmpty());
    }

    public function test_the_report_equals_the_ledger(): void
    {
        $a = $this->given();
        $this->given(['party_id' => (string) $this->members[2]->getKey(), 'amount_paisa' => 1000_00, 'charge_kind' => 'percent', 'charge_value' => 1000, 'count' => 5]);
        $this->coopClock('2027-02-10 10:00');
        MemberLoans::take($a, $this->money(1100_00, ['day' => '2027-01-15']), $this->coopUserId);
        $made = LoanReport::of($this->coop, '2027-01-01', '2027-01-31');
        $this->assertSame([5000_00, 1000_00, 100_00, 0, 0], [$made['sums']['left_loan'], $made['sums']['back'], $made['sums']['charge_got'], $made['sums']['given_now'], $made['sums']['let']]);
        $this->assertSame($this->coopBooks('1120'), $made['sums']['left_loan']);
        $this->assertSame(-1 * $this->coopBooks('4976'), $made['sums']['charge_got']);
        // Five instalments of A were due by 27 January, two are paid; B owes all five, the first for 32 days.
        $this->assertSame([3 * 550_00 + 4 * 220_00, 220_00, 0, 0], array_values($made['buckets']));
        $this->assertSame(6000_00, LoanReport::of($this->coop, '2026-12-01', '2026-12-31')['sums']['given_now']);
        $this->assertSame([], LoanReport::of($this->coop, '2026-11-01', '2026-11-30')['rows']);
    }

    public function test_who_borrowed_is_nobodys_news(): void
    {
        $loan = $this->given();
        $this->coopClock('2026-12-30 07:30');
        ScheduleJob::run();
        ReminderJob::run();
        $this->assertSame(0, Notification::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, ScheduleOccurrence::query()->withoutGlobalScopes()->count());
        MemberLoans::take($loan, $this->money(5500_00, ['day' => '2026-12-30']), $this->coopUserId);
        // The log names the request, not the person and not the sum.
        $log = AuditLog::query()->withoutGlobalScopes()->where(fn ($q) => $q->where('event', 'like', '%loan%'))->get();
        $this->assertGreaterThan(5, $log->count());
        $text = $log->map(fn ($e) => json_encode([$e->summary, $e->subject_label, $e->changes, $e->meta], JSON_UNESCAPED_UNICODE))->implode("\n");

        foreach (['করিম', '500000', '550000', '৫,০০০', '৫,৫০০', '5,000'] as $private) {
            $this->assertStringNotContainsString($private, $text);
        }
        // And no list of borrowers names a member.
        $this->assertSame(['member'], $this->members[1]->refresh()->roleKeys());
    }

    public function test_figures_of_many_loans_ask_no_more_questions(): void
    {
        foreach ([1, 2, 3] as $n) {
            $this->given(['party_id' => (string) $this->members[$n]->getKey(), 'amount_paisa' => 1000_00]);
        }

        $loans = MemberLoans::running((string) $this->coop->getKey())->get();
        DB::enableQueryLog();
        LoanFigures::of($loans);
        $this->assertLessThanOrEqual(3, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    public function test_the_words_go_when_the_owner_and_the_society_are_gone(): void
    {
        $loan = $this->given(['guarantors' => [(string) $this->members[2]->getKey()]]);
        MemberLoans::letOff($loan, ['day' => '2026-12-23', 'charge' => 100_00, 'loan' => 0, 'reason' => 'অসুস্থ'], $this->coopUserId);
        MemberLoans::forget($this->coopUserId);
        $this->assertSame(['দোকানের মাল', 1], [$loan->refresh()->purpose, $loan->guarantors()->count()]);
        $this->coop->forceFill(['status' => 'closed'])->save();
        MemberLoans::forget($this->coopUserId);
        $this->assertSame([null, null, 0], [$loan->refresh()->purpose, $loan->decision_words, $loan->guarantors()->count()]);
        $this->assertSame([5000_00, '-'], [$this->coopBooks('1120'), CoopLoanLet::query()->sole()->reason]);
    }
}
