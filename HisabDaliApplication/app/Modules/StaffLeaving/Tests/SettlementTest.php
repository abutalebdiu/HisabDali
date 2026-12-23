<?php

namespace App\Modules\StaffLeaving\Tests;

use App\Modules\Hr\Models\Employee;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\Payroll\Support\PayrollException;
use App\Modules\StaffLeaving\Models\StaffLeaving;
use App\Modules\StaffLeaving\Support\LeavingException;
use App\Modules\StaffLeaving\Support\Settlements;
use App\Modules\StaffMoney\Support\Advances;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Modules\StaffMoney\Support\StaffPayments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M79.11 What a settlement comes to, never twice with a salary sheet, the books, paying and taking back. Added by hand (batch 26). */
class SettlementTest extends TestCase
{
    use LeavingTestSetup, RefreshDatabase;

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
            $this->fail('not refused: '.$reason);
        } catch (LeavingException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('staff_leaving.', $e->userMessage());
        }
    }

    public function test_somebody_resigns_and_every_sum_is_worked_out(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $row = $this->settle($karim);

        // Marked as left with that day, without saying why there.
        $karim->refresh();
        $this->assertSame(['left', '2026-12-10'], [$karim->state, $karim->left_on->toDateString()]);
        $this->assertStringNotContainsString('ছেড়েছেন', (string) $karim->left_reason);
        // Ten of 31 days of 15,000; notice was in time; six full years at 15 days of 500 a day. November is there, but not counted by itself.
        $this->assertSame(['wages:2026-10' => [1500000, false], 'wages:2026-11' => [1500000, false], 'wages:2026-12' => [483871, true], 'compensation' => [4500000, true]], $this->sums($row));
        $this->assertSame([4983871, 0, 0, 4983871, 0], [$row->earn_paisa, $row->cut_paisa, $row->advance_paisa, $row->net_paisa, $row->short_paisa]);
        $this->assertSame(['years' => 6, 'months' => 11, 'days' => 10], $row->facts['service']);
        // Nothing of it stands in the books before it is approved.
        $this->assertSame([0, 0], [$this->book($business, '5140'), $this->book($business, '2020')]);

        $this->approve($row);
        $this->assertSame([483871, 4500000, -4983871], [$this->book($business, '5140', $karim), $this->book($business, '5988', $karim), $this->book($business, '2020', $karim)]);
        $this->assertSame('approved', $row->state);
        $this->assertSame(4983871, StaffBook::owedTo($karim));
        // The statement of the employee names it.
        $this->assertStringContainsString('চাকরি শেষের হিসাব', StaffBook::statement($karim, '2026-12-01', '2026-12-31')['rows'][0]['what']);
    }

    public function test_the_days_of_the_law_by_reason_and_length_of_service(): void
    {
        [$owner, $business, $karim] = $this->leaver('2024-06-01');
        $days = function (string $why, array $data = []) use ($karim) {
            $row = $this->settle($karim, ['why' => $why] + $data);
            $sums = $this->sums($row);
            Settlements::drop($row);

            return array_diff_key($sums, ['wages:2026-10' => 1, 'wages:2026-11' => 1, 'wages:2026-12' => 1]);
        };

        // Two full years, 500 a day.
        $this->assertSame(['compensation' => [700000, true]], $days('resigned'));
        // Notice is owed by who ends the job: 60 days with none given, 120 less 70 given by the employer. What a worker owes is never counted by itself.
        $this->assertSame(['compensation' => [700000, true], 'notice_owed' => [3000000, false]], $days('resigned', ['notice_on' => null]));
        $this->assertSame(['notice_pay' => [2500000, true], 'compensation' => [3000000, true]], $days('terminated'));
        $this->assertSame(['compensation' => [3000000, true]], $days('no_work'));
        $this->assertSame(['compensation' => [3000000, true]], $days('health', ['notice_on' => null]));
        $this->assertSame(['compensation' => [1500000, true]], $days('misconduct'));
        $this->assertSame([], $days('retired'));
        // A figure we do not know stays empty.
        $this->assertSame(['compensation' => [0, false]], $days('died'));
        $this->assertSame(['notice_owed' => [1500000, false]], $days('resigned', ['job_kind' => 'temporary', 'notice_on' => null]));

        // The business has its own days.
        $this->leavingRules($business, ['own_days' => ['resigned' => ['years' => [0 => 30]]]]);
        $this->assertSame(['compensation' => [3000000, true]], $days('resigned'));
    }

    public function test_dearness_counts_as_wage_only_when_the_business_says_so(): void
    {
        [$owner, $business, $karim] = $this->leaver('2024-06-01', ['allowances' => [['key' => 'house', 'name' => null, 'way' => 'percent', 'value' => 5000], ['key' => 'medical', 'name' => null, 'way' => 'taka', 'value' => 60000]]]);
        $row = $this->settle($karim, ['why' => 'misconduct']);
        $this->assertSame(1500000, $this->lineOf($row, 'compensation')->amount_paisa);
        $this->leavingRules($business, ['wage_allowances' => ['medical']]);
        Settlements::work($row);
        $this->assertSame(1560000, $this->lineOf($row, 'compensation')->amount_paisa);
        // Pay of the days has every allowance: 15,000, 7,500 and 600, each × 10 ÷ 31.
        $this->assertSame(745161, $this->sums($row)['wages:2026-12'][0]);
    }

    public function test_the_salary_sheet_first_and_the_settlement_does_not_pay_that_month_again(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $rahim = $this->employee($business, 'রহিম', ['joined_on' => '2020-01-01']);
        $this->pay($rahim, [], '2020-01-01');
        $row = $this->settle($karim, ['last_day' => '2026-11-15', 'notice_on' => '2026-09-01']);
        $this->assertSame([750000, true], $this->sums($row)['wages:2026-11']);
        Settlements::check($row, $row->version, (string) $owner->id);

        // The sheet of November is approved while the settlement waits.
        $this->november($karim->refresh());
        $this->november($rahim);
        $this->closeNovember($business);
        $run = $this->approved($business);
        $this->assertSame(750000, $run->lines()->where('employee_id', $karim->id)->sole()->net_paisa);
        $this->refused('moved', fn () => Settlements::approve($row, $row->version, true, '2026-11-15', (string) $owner->id));
        Settlements::work($row);
        $this->assertArrayNotHasKey('wages:2026-11', $this->sums($row));
        $this->assertSame(['2026-11'], $row->facts['in_run']);
        $this->approve($row, '2026-11-15');
        $this->assertSame(750000 + 1500000, $this->book($business, '5140'));
        $this->assertSame(750000 + 4500000, StaffBook::owedTo($karim));
    }

    public function test_the_settlement_first_and_the_salary_sheet_leaves_the_person_out(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $rahim = $this->employee($business, 'রহিম', ['joined_on' => '2020-01-01']);
        $this->pay($rahim, [], '2020-01-01');
        $row = $this->settle($karim, ['last_day' => '2026-11-15', 'notice_on' => '2026-09-01']);
        $this->november($karim->refresh());
        $this->november($rahim);
        $this->closeNovember($business);
        // A sheet that was made and checked before the settlement was approved.
        $run = PayRuns::draft($business, self::MONTH, (string) $owner->id);
        $this->assertSame(2, $run->people);
        PayRuns::check($run, $run->version, (string) $owner->id);
        Settlements::work($row);
        $this->approve($row, '2026-11-15');

        try {
            PayRuns::approve($run, $run->version, true, (string) $owner->id);
            $this->fail('paid twice');
        } catch (PayrollException $e) {
            $this->assertSame('moved', $e->reason);
        }

        PayRuns::work($run);
        $this->assertSame([1, (string) $rahim->id], [$run->people, (string) $run->lines()->sole()->employee_id]);
        $this->approved($business, $run);
        $this->assertSame(750000, $this->book($business, '5140', $karim));

        // Taken back, the sheet stays as it is and a new settlement pays the days again.
        Settlements::reverse($row, 'তারিখ ভুল লেখা হয়েছিল', (string) $owner->id);
        $this->assertSame([0, 0, 0], [$this->book($business, '5140', $karim), $this->book($business, '5988', $karim), $this->book($business, '2020', $karim)]);
        $again = $this->settle($karim->refresh()->load('business'), ['notice_on' => '2026-09-01']);
        $this->assertSame(['2026-11-15', [750000, true]], [$again->last_day->toDateString(), $this->sums($again)['wages:2026-11']]);
    }

    public function test_a_month_left_out_here_stays_on_the_salary_sheet(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $row = $this->settle($karim, ['last_day' => '2026-11-15', 'notice_on' => '2026-09-01']);
        Settlements::change($row, (string) $row->lines()->where('slot', 'wages:2026-11')->value('id'), 750000, false, 'মাসের হিসাবে যাবে', (string) $owner->id);
        $this->november($karim->refresh());
        $this->closeNovember($business);
        Settlements::work($row);
        $this->approve($row, '2026-11-15');
        $this->assertSame(1, PayRuns::draft($business, self::MONTH, (string) $owner->id)->people);
    }

    public function test_advances_come_off_even_in_a_month_that_was_put_off_and_go_back_with_it(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $by = (string) $owner->id;
        $give = fn (int $paisa, string $first) => Advances::give($karim, ['amount' => $paisa, 'instalment' => 100000, 'first_month' => $first, 'reason' => null, 'day' => '2026-12-01', 'account_id' => $this->cash(), 'key' => (string) Str::uuid()], $by);
        [$one, $two] = [$give(300000, '2026-12'), $give(200000, '2027-02')];
        Advances::putOff($one, '2026-12', 'এই মাসে কাটা হবে না', $by);
        $row = $this->settle($karim, ['why' => 'agreed']);
        // 4,838.71 of wages, 5,000 out: the rest stays with the person, and the page says so.
        $this->assertSame([483871, 483871, 0, 0], [$row->earn_paisa, $row->advance_paisa, $row->net_paisa, $row->short_paisa]);
        Settlements::add($row, 'bonus', 100000, 'বিদায়ী বোনাস', $by);
        $this->assertSame([500000, 83871], [$row->advance_paisa, $row->net_paisa]);
        $this->approve($row);
        $this->assertSame([0, 0, 0, 83871], [StaffBook::outOf($karim), Advances::leftOf($karim), Advances::loose($karim), StaffBook::owedTo($karim)]);
        $this->get(route('panel.staff_advances.show', $one))->assertOk()->assertSee('চাকরি শেষের হিসাব FS-০০০১');

        Settlements::reverse($row, 'অগ্রিমের হিসাব আবার দেখা হবে', $by);
        $this->assertSame([500000, 500000, 0, 0], [StaffBook::outOf($karim), Advances::leftOf($karim), StaffBook::owedTo($karim), $this->book($business, '5140')]);
        $this->assertSame([300000, 200000], array_values(Advances::left([$one->fresh(), $two->fresh()])));
    }

    public function test_more_taken_off_than_due_is_owed_by_the_person_and_shown(): void
    {
        [$owner, $business, $karim] = $this->leaver('2026-10-01');
        $row = $this->settle($karim, ['notice_on' => null]);
        // Two months: no compensation; the notice counts only when somebody ticks it.
        $this->assertSame([483871, 0], [$row->net_paisa, $row->cut_paisa]);
        $line = $this->lineOf($row, 'notice_owed');
        $this->refused('reason_needed', fn () => Settlements::change($row, (string) $line->id, $line->amount_paisa, true, null, (string) $owner->id));
        Settlements::change($row, (string) $line->id, 1000000, true, 'কথা হয়েছে ২০ দিনের', (string) $owner->id);
        $this->assertSame([0, 516129], [$row->net_paisa, $row->short_paisa]);
        $this->assertContains('short', array_column(Settlements::look($row), 'key'));
        $this->approve($row);
        $this->assertSame([516129, 0, -1000000, 483871], [StaffBook::outOf($karim), StaffBook::owedTo($karim), $this->book($business, '5988'), $this->book($business, '5140')]);
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $business->id)->selectRaw('sum(debit) - sum(credit) as n')->value('n'));
        $this->get(route('panel.staff_leaving.show', $row))->assertOk()->assertSee('৳৫,১৬১.২৯');
    }

    public function test_money_in_parts_after_older_salary_and_taking_back_only_before(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $by = (string) $owner->id;
        $this->november($karim);
        $this->closeNovember($business);
        $this->approved($business);
        $row = $this->approve($this->settle($karim, ['why' => 'agreed']));
        // 15,000 of November and 4,838.71 of December.
        $this->assertSame([1500000, 1983871, 483871], [$row->owed_before_paisa, StaffBook::owedTo($karim), Settlements::toPay($row)]);
        $paid = fn () => Settlements::paid([$row])[(string) $row->id];
        $pay = fn (int $paisa) => StaffPayments::pay($business, [(string) $karim->id => $paisa], ['account_id' => $this->cash(), 'day' => '2026-12-12', 'key' => (string) Str::uuid()], $by)['payments']->first();
        $pay(1500000);
        $this->assertSame(0, $paid());
        $part = $pay(200000);
        $this->assertSame(200000, $paid());
        $this->refused('paid', fn () => Settlements::reverse($row, 'ভুল হিসাব হয়েছিল এখানে', $by));
        StaffPayments::undo($part, 'ভুল মানুষকে দেওয়া হয়েছিল', $by);
        $this->assertSame(0, $paid());
        $pay(483871);
        $this->assertSame(483871, $paid());
        $this->get(route('panel.staff_leaving.show', $row))->assertOk()->assertSee('সব টাকা দেওয়া হয়েছে।');
    }

    public function test_another_person_approves_when_there_is_one_and_nobody_their_own(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $row = $this->settle($karim);
        $helper = $this->helperWith($business, ['hr.leaving.view', 'hr.leaving.manage', 'hr.leaving.approve']);
        Settlements::check($row, $row->version, (string) $helper->id);
        $this->refused('other_person', fn () => Settlements::approve($row, $row->version, true, '2026-12-10', (string) $helper->id));
        Settlements::approve($row, $row->version, true, '2026-12-10', (string) $owner->id);
        $this->assertSame([(string) $helper->id, (string) $owner->id], [(string) $row->checked_by, (string) $row->approved_by]);

        [$salma, $login] = $this->employeeWithLogin($business);
        $this->refused('own', fn () => Settlements::open($salma->load('business'), ['why' => 'agreed', 'last_day' => '2026-12-10', 'notice_on' => null, 'job_kind' => 'permanent', 'note' => null, 'key' => (string) Str::uuid()], (string) $login->id));
        $this->assertSame(Employee::WORKING, $salma->fresh()->state);
    }

    public function test_a_planned_last_day_is_only_a_draft_and_one_settlement_for_each_leaving(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $row = $this->settle($karim, ['last_day' => '2027-01-15', 'notice_on' => '2026-11-16']);
        $this->assertSame('working', $karim->fresh()->state);
        $this->assertSame([725806, true], $this->sums($row)['wages:2027-01']);
        $this->refused('not_left', fn () => $this->approve($row, '2026-12-12'));
        $this->refused('already', fn () => $this->settle($karim));
        $this->refused('last_day_ahead', fn () => Settlements::terms($row, ['why' => 'resigned', 'last_day' => '2028-01-15', 'notice_on' => null, 'job_kind' => 'permanent', 'service_from' => '2020-01-01', 'note' => null], (string) $owner->id));

        // The day comes; the notice was exactly 60 days.
        $this->clockAt('2027-01-16 10:00');
        Settlements::terms($row, ['why' => 'resigned', 'last_day' => '2027-01-15', 'notice_on' => '2026-11-16', 'job_kind' => 'permanent', 'service_from' => '2020-01-01', 'note' => null], (string) $owner->id);
        $this->assertSame('left', $karim->fresh()->state);
        $this->approve($row, '2027-01-16');
        $this->assertSame([StaffLeaving::APPROVED, '2027-01-16'], [$row->state, $row->entry_date->toDateString()]);
        $this->refused('already', fn () => $this->settle($karim->refresh()->load('business')));
    }

    public function test_thirty_working_days_skip_fridays_and_holidays(): void
    {
        [$owner, $business] = $this->leaver();
        // 10 December 2026 is a Thursday: five weeks of six days, from the 12th.
        $this->assertSame('2027-01-14', Settlements::payBy($business, '2026-12-10'));
        (new \App\Modules\Hr\Models\HrHoliday(['name' => 'বিজয় দিবস', 'day' => '2026-12-16']))->forceFill(['business_id' => $business->id])->save();
        $this->assertSame('2027-01-16', Settlements::payBy($business, '2026-12-10'));
    }
}
