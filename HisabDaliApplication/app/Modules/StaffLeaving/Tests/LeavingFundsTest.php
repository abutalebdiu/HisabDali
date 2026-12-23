<?php

namespace App\Modules\StaffLeaving\Tests;

use App\Models\Business;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\HrLeave\Support\LeaveBalances;
use App\Modules\HrLeave\Support\LeaveKinds;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Modules\StaffFunds\Support\Gratuity;
use App\Modules\StaffFunds\Support\PfBook;
use App\Modules\StaffFunds\Support\ProvidentFund;
use App\Modules\StaffFunds\Support\ServiceTime;
use App\Modules\StaffLeaving\Support\LeavingException;
use App\Modules\StaffLeaving\Support\Settlements;
use App\Modules\StaffMoney\Support\StaffBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M79.11 with the parts beside it: leave not taken (M79.03), gratuity and the provident fund (M79.10), and somebody who comes back. Added by hand (batch 26). */
class LeavingFundsTest extends TestCase
{
    use LeavingTestSetup, RefreshDatabase;

    private function balanced(Business $business): void
    {
        $this->assertSame(0, (int) \Illuminate\Support\Facades\DB::table('ledger_lines')->where('business_id', $business->id)->selectRaw('sum(debit) - sum(credit) as n')->value('n'));
    }

    public function test_leave_not_taken_only_of_the_kinds_the_business_pays(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        LeaveKinds::ensure($business);
        $kind = LeaveKinds::of($business)->firstWhere('days_a_year', 10);
        $row = $this->settle($karim, ['why' => 'agreed']);
        $this->assertArrayNotHasKey('leave', $this->sums($row));
        $this->assertContains('no_leave_kinds', array_column(Settlements::warnings($row, $row->lines), 'key'));

        $this->leavingRules($business, ['leave_kinds' => [(string) $kind->id]]);
        LeaveBalances::adjust($karim, $kind, 2026, -5, 'আগে নেওয়া ছুটি', (string) $owner->id);
        Settlements::work($row);
        // 7½ days left, 500 a day.
        $this->assertSame([375000, true], $this->sums($row)['leave']);
        $this->approve($row);
        $this->assertSame(483871 + 375000, $this->book($business, '5140', $karim));
        // Paid days are not left any more; undone they are again.
        $left = fn () => LeaveBalances::of($business, collect([$karim]), collect([$kind]), 2026)[(string) $karim->id][(string) $kind->id]['left'];
        $this->assertSame(0, $left());
        Settlements::reverse($row, 'ছুটির হিসাব আবার হবে', (string) $owner->id);
        $this->assertSame(15, $left());
    }

    public function test_the_own_copy_of_data_has_only_what_was_approved_or_given(): void
    {
        [$owner, $business] = $this->leaver();
        [$salma, $login] = $this->employeeWithLogin($business);
        $this->pay($salma);
        $draft = $this->settle($salma->load('business'), ['why' => 'agreed']);
        $sets = fn () => collect(ExportSets::personal($login))->keyBy('key');
        $this->assertFalse($sets()->has('staff_leavings') && $sets()['staff_leavings']['query']->exists());
        $this->approve($draft);
        $set = $sets()['staff_leavings'];
        $this->assertSame([1, false], [$set['query']->count(), in_array('note_enc', $set['columns'], true)]);
    }

    public function test_gratuity_or_compensation_whichever_is_more_and_what_was_set_aside_goes(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        FundSettings::save($business, 'gratuity', ['gratuity_on' => 1, 'gratuity_by' => 'আইনজীবী', 'gratuity_day' => '2026-12-01']);
        Gratuity::setAside($business, '2025-12-10', null, null, (string) $owner->id);
        $aside = -$this->book($business, '2180', $karim);
        $this->assertSame([9000000, 9000000], [$aside, $this->book($business, '5987')]);

        // The rest becomes a cost when it is given. Six years and eleven months: seven years at 30 days against six at 15.
        $row = $this->settle($karim);
        $sums = $this->sums($row);
        $this->assertSame([[4500000, false], [10500000, true]], [$sums['compensation'], $sums['gratuity']]);

        try {
            Settlements::change($row, (string) $this->lineOf($row, 'compensation')->id, 4500000, true, 'দুটোই দেব', (string) $owner->id);
            $this->fail('both');
        } catch (LeavingException $e) {
            $this->assertSame('not_both', $e->reason);
        }

        $this->approve($row);
        $this->assertSame([0, 10500000, 483871, -10983871], [$this->book($business, '2180', $karim), $this->book($business, '5987'), $this->book($business, '5140', $karim), $this->book($business, '2020', $karim)]);
        $this->balanced($business);
        Settlements::reverse($row, 'কারণ বদলাতে হবে এখানে', (string) $owner->id);
        $this->assertSame([-$aside, $aside], [$this->book($business, '2180', $karim), $this->book($business, '5987')]);

        // For a reason without gratuity, what was set aside goes back to the business.
        $row = $this->approve($this->settle($karim->refresh()->load('business'), ['why' => 'misconduct', 'notice_on' => null]));
        $this->assertArrayNotHasKey('gratuity', $this->sums($row));
        $this->assertSame([0, 0, 4500000], [$this->book($business, '2180', $karim), $this->book($business, '5987'), $this->book($business, '5988', $karim)]);
        $this->balanced($business);
    }

    public function test_the_provident_fund_is_paid_out_and_the_part_not_earned_goes_back(): void
    {
        [$owner, $business, $karim] = $this->leaver('2025-06-01');
        FundSettings::save($business, 'pf', ['pf_on' => 1, 'pf_by' => 'আইনজীবী', 'pf_day' => '2026-01-01', 'pf_vesting' => [[0, 0], [1, 50], [3, 100]]]);
        $this->fund($business, $karim, 200000, 200000);
        $row = $this->settle($karim, ['why' => 'agreed']);
        $line = $this->lineOf($row, 'fund');
        $this->assertSame([300000, true, 200000, 100000, 200000], [$line->amount_paisa, $line->included, $line->how['own'], $line->how['business'], $line->how['has']]);

        // Never less than the own savings.
        foreach ([199999, 400001] as $paisa) {
            try {
                Settlements::change($row, (string) $line->id, $paisa, true, 'অন্য অঙ্ক', (string) $owner->id);
                $this->fail('range');
            } catch (LeavingException $e) {
                $this->assertSame('fund_range', $e->reason);
            }
        }

        $this->approve($row);
        $this->assertSame([0, 0], [$this->book($business, '2175', $karim), array_sum(ProvidentFund::balance($karim))]);
        // 100,000 of the business's 200,000 went back.
        $this->assertSame([-100000, 783871], [$this->book($business, '5986', $karim), StaffBook::owedTo($karim)]);
        $this->balanced($business);
        Settlements::reverse($row, 'আবার হিসাব করতে হবে', (string) $owner->id);
        $this->assertSame([-400000, ['own' => 200000, 'business' => 200000]], [$this->book($business, '2175', $karim), ProvidentFund::balance($karim)]);
        $this->get(route('panel.staff_leaving.show', $row))->assertOk();
    }

    public function test_somebody_who_comes_back_counts_from_then_after_a_settlement(): void
    {
        [$owner, $business, $karim] = $this->leaver('2020-01-01');
        $first = $this->approve($this->settle($karim, ['last_day' => '2026-11-30', 'notice_on' => '2026-09-01']), '2026-11-30');
        Employees::move($karim->refresh(), 'again', '2026-12-05', null, (string) $owner->id);
        $row = $this->settle($karim->refresh()->load('business'), ['last_day' => '2026-12-12', 'notice_on' => '2026-10-13']);
        $this->assertSame('2026-12-05', $row->service_from->toDateString());
        // Only the eight days after the return; November was paid with the first one.
        $this->assertSame(['wages:2026-12' => [387097, true]], $this->sums($row));
        $this->assertSame(['approved', ['2026-11']], [$first->fresh()->state, Settlements::monthsPaid($karim)]);
        // The list of gratuity does not count the settled years again.
        $this->assertSame(['years' => 0, 'months' => 0, 'days' => 8], ServiceTime::of($karim->refresh(), '2026-12-12'));
    }

    /** Money of a member on 2175, as an opening of the register and the books. */
    private function fund(Business $business, Employee $employee, int $own, int $theirs): void
    {
        SystemAccounts::ensure($business, '2175');
        Posting::post($business, '2026-01-01', [['account' => '3030', 'debit' => $own + $theirs], ['account' => '2175', 'credit' => $own + $theirs, 'party_id' => (string) $employee->party_id]], ['type' => 'test', 'id' => (string) $employee->id], rule: 'manual.v1');
        PfBook::write($business, (string) $employee->id, (string) $employee->party_id, ['kind' => 'opening', 'day' => '2026-01-01', 'own_paisa' => $own, 'business_paisa' => $theirs, 'batch' => (string) $employee->id], (string) $business->owner_id);
    }
}
