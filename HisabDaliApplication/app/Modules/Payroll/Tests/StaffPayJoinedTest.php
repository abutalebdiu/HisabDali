<?php

namespace App\Modules\Payroll\Tests;

use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\HrLeave\Models\HrLeaveKind;
use App\Modules\HrLeave\Support\LeaveBook;
use App\Modules\HrLeave\Support\LeaveKinds;
use App\Modules\HrLeave\Support\Leaves;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\Payroll\Support\PayrollException;
use App\Modules\StaffMoney\Support\Advances;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Modules\StaffMoney\Support\StaffPayments;
use App\Modules\Labour\Support\WageBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M79 as a whole, nothing faked: leave (M79.03), an advance (M79.06), the
 * salary (M79.05), paying it (M79.09) and taking everything back again; the
 * books agree with what each part says at every step. Added by hand (batch 19).
 */
class StaffPayJoinedTest extends TestCase
{
    use PayrollTestSetup, RefreshDatabase;

    private string $cash;

    /** @param array<string, int> $amounts */
    private function giveMoney($business, array $amounts, ?PayRun $run = null): \Illuminate\Support\Collection
    {
        return StaffPayments::pay($business, $amounts, ['account_id' => $this->cash, 'day' => '2026-12-05', 'key' => (string) Str::uuid(), 'run_id' => $run === null ? null : (string) $run->id], (string) $business->owner_id)['payments'];
    }

    public function test_leave_advance_salary_payment_and_back(): void
    {
        $this->clockAt('2026-11-01 10:00');
        [$owner, $business] = $this->owner();
        $by = (string) $owner->id;
        $this->rules($business, ['edit_days' => 45]);
        $karim = $this->employee($business, 'করিম মিয়া', ['joined_on' => '2025-01-01']);
        $rahim = $this->employee($business, 'রহিম', ['joined_on' => '2025-01-01']);
        $this->pay($karim, [], '2025-01-01');
        $this->pay($rahim, ['basic_paisa' => 900000], '2025-01-01');
        LeaveKinds::ensure($business);
        $kinds = LeaveKinds::of($business);
        [$paid, $unpaid] = [$kinds->first(fn (HrLeaveKind $k) => $k->paid && $k->after_months === 0 && ! $k->count_off), $kinds->first(fn (HrLeaveKind $k) => ! $k->paid)];
        $this->cash = (string) array_key_first(WageBook::paymentAccounts());

        // 4,000 in advance, 1,500 a month from November; his salary will be short of nothing.
        $advance = Advances::give($karim, ['amount' => 400000, 'instalment' => 150000, 'first_month' => self::MONTH, 'reason' => 'ঘর মেরামত', 'day' => '2026-11-01', 'account_id' => $this->cash, 'key' => (string) Str::uuid()], $by);
        $this->assertSame([400000, 400000], [$this->book($business, '1110', $karim), StaffBook::outOf($karim)]);

        // Two days of paid leave, one without pay, one day away.
        $this->clockAt('2026-12-05 10:00');
        $leave = fn (HrLeaveKind $kind, string $from, string $to) => Leaves::ask($karim->load('business'), $kind, ['from' => $from, 'to' => $to, 'half_part' => null, 'reason' => 'বাড়িতে কাজ'], null, $by, false, ['note' => null, 'paper_seen' => true]);
        $leave($paid, '2026-11-02', '2026-11-03');
        $leave($unpaid, '2026-11-04', '2026-11-04');
        $this->november($karim, [2 => null, 3 => null, 4 => null, 5 => 'absent']);
        $this->november($rahim);
        $id = (string) $karim->id;
        $this->assertSame(3, AttendanceBook::month($business, [$id], self::MONTH)[$id]['leave']);
        $this->assertSame([4, 2], [LeaveBook::month($business, [$id], self::MONTH)[$id]['paid_halves'], LeaveBook::month($business, [$id], self::MONTH)[$id]['unpaid_halves']]);
        $this->closeNovember($business);

        $run = PayRuns::draft($business, self::MONTH, $by);
        $line = $run->lines()->where('employee_id', $id)->sole();
        // 15,000 less a day of leave without pay and a day away (500 each), and 1,500 of the advance.
        $this->assertSame([1500000, 100000, 150000, 1250000], [$line->gross_paisa, $line->cut_paisa, $line->advance_paisa, $line->net_paisa]);
        // Nothing of it stands anywhere before it is approved.
        $this->assertSame([400000, 0], [Advances::leftOf($karim), $this->book($business, '2020')]);
        $run = $this->approved($business, $run);
        $check = fn (int $owed, int $out) => $this->assertSame([$owed, $owed, $out, $out, $out], [-$this->book($business, '2020', $karim), StaffBook::owedTo($karim), $this->book($business, '1110', $karim), StaffBook::outOf($karim), Advances::leftOf($karim)]);
        $check(1250000, 250000);
        $this->assertSame(1400000 + 900000, $this->book($business, '5140'));

        // Paid from the sheet, partly at first; never more than it says.
        $first = $this->giveMoney($business, [$id => 1000000], $run);
        $check(250000, 250000);
        $this->assertSame([$id => 1000000], StaffPayments::paidForRun($business, (string) $run->id));
        $this->get(route('panel.payroll.show', $run))->assertOk()->assertSee('৳১০,০০০.০০')->assertSee(route('panel.staff_payments.create', ['run' => $run->id]), false);

        // Somebody was paid: the whole sheet cannot go back, and nothing moved.
        $reverse = function () use ($run, $by) {
            try {
                PayRuns::reverse($run->fresh(), 'হাজিরা ভুল লেখা হয়েছিল', $by);
            } catch (PayrollException $e) {
                return $e->reason;
            }

            return null;
        };
        $this->assertSame('paid', $reverse());
        $this->assertSame(['approved', 2300000], [$run->fresh()->state, $this->book($business, '5140')]);

        // The same when the money was given without naming the sheet.
        StaffPayments::undo($first->first(), 'ভুল অঙ্ক লেখা হয়েছিল', $by);
        $loose = $this->giveMoney($business, [(string) $rahim->id => 100000]);
        $this->assertSame('paid', $reverse());
        StaffPayments::undo($loose->first(), 'ভুল মানুষকে দেওয়া হয়েছিল', $by);

        // Now it goes back: the books, the advance and its instalment as before.
        $this->assertNull($reverse());
        $check(0, 400000);
        $this->assertSame([0, 0], [$this->book($business, '5140'), $this->book($business, '2020')]);

        // Made again it takes the same instalment once, and next month's is the next one.
        $again = $this->approved($business);
        $check(1250000, 250000);
        $this->assertSame(150000, $again->lines()->where('employee_id', $id)->sole()->advance_paisa);
        $this->assertSame(150000, Advances::due($business, [$id], '2026-12')[$id][0]['amount_paisa']);
        $this->giveMoney($business, [$id => 1250000, (string) $rahim->id => 900000], $again);
        $check(0, 250000);
        $this->assertSame(0, $this->book($business, '2020'));
        $this->assertSame('given', $advance->fresh()->state);
    }

    public function test_an_advance_bigger_than_the_pay_leaves_the_rest_for_later(): void
    {
        [$owner, $business, $karim] = $this->ready();
        $this->cash = (string) array_key_first(WageBook::paymentAccounts());
        Advances::give($karim, ['amount' => 2000000, 'instalment' => 2000000, 'first_month' => self::MONTH, 'reason' => null, 'day' => '2026-11-10', 'account_id' => $this->cash, 'key' => (string) Str::uuid()], (string) $owner->id);
        $run = PayRuns::draft($business, self::MONTH, (string) $owner->id);
        $line = $run->lines()->sole();
        $this->assertSame([1500000, 0, true], [$line->advance_paisa, $line->net_paisa, $line->warns('advance_short')]);
        $this->approved($business, $run);
        $this->assertSame([500000, 0, 500000], [$this->book($business, '1110', $karim), $this->book($business, '2020', $karim), Advances::leftOf($karim)]);
    }

    public function test_an_advance_given_after_the_check_stops_the_approval(): void
    {
        [$owner, $business, $karim] = $this->ready();
        $this->cash = (string) array_key_first(WageBook::paymentAccounts());
        $run = PayRuns::draft($business, self::MONTH, (string) $owner->id);
        PayRuns::check($run, $run->version, (string) $owner->id);
        Advances::give($karim, ['amount' => 300000, 'instalment' => 100000, 'first_month' => self::MONTH, 'reason' => null, 'day' => '2026-12-05', 'account_id' => $this->cash, 'key' => (string) Str::uuid()], (string) $owner->id);
        $this->post(route('panel.payroll.approve', $run), ['version' => $run->version])->assertSessionHasErrors('run');
        $this->assertSame(['draft', 100000, 0], [$run->fresh()->state, $run->fresh()->advance_paisa, $this->book($business, '2020')]);
    }
}
