<?php

namespace App\Modules\EduFees\Tests;

use App\Modules\EduFees\Models\EduCharge;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\MonthRun;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduMessages\Support\DuesSms;
use App\Modules\EduMessages\Support\ReceiptSms;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Students;
use App\Modules\EduStudents\Support\Wiping;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** M73.01 to M73.03 The work that runs by itself, at the border of a month and a year and on 29 February, always twice. Added by hand (batch 43). */
class MonthBorderWalkTest extends TestCase
{
    use FeeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();
    }

    private function clock(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Dhaka')->utc());
    }

    public function test_a_leap_february_and_the_end_of_a_year(): void
    {
        $five = $this->group();
        $this->fee('মাসিক বেতন', 'monthly', 50000);
        $a = $this->admit($five, 'নমুনা রাফি', 1, on: '2027-01-01');
        $guardian = $this->guardianOf($a);

        // The last minutes of December belong to December, also when the clock of the server (UTC) is behind.
        $this->clock('2027-12-31 23:50');
        $this->assertSame(['2027-12-31', '2027-12-01', 0], [Charges::today(), Charges::thisMonth(), MonthRun::run()]);
        // Three months ahead reach over the end of the year.
        $this->assertSame(['2028-01-01', '2028-02-01', '2028-03-01'], array_column(Receipts::ahead($this->school, 'school', [(string) $a->id], 3)[(string) $a->id], 'month'));
        Receipts::take($this->school, 'school', $guardian, Receipts::spread($this->school, 'school', $guardian, 100000, 2), $this->paper('2027-12-31'), $this->eduUserId());
        $this->clock('2028-01-01 00:02');
        $this->assertSame([1, 0], [MonthRun::run(), MonthRun::run()]);
        $this->clock('2028-02-01 00:02');
        $b = $this->admit($five, 'নমুনা রিমি', 2, on: '2028-02-01');
        $this->assertSame([1, 0], [MonthRun::run(), MonthRun::run()]);
        $this->assertSame([0, 50000], [$this->stateOf($a)['owed'], $this->stateOf($b)['owed']], 'paid ahead: not asked again');

        // Leaves on 29 February; March was set already. A receipt of the last evening goes in the morning, once.
        SmsWallet::credit($this->school, 20, 'purchase');
        $this->clock('2028-02-28 10:00');
        $this->post(route('panel.school_messages.settings'), ['dues' => '1', 'monthly' => '1', 'receipt' => '1', 'day' => '28'])->assertSessionHasNoErrors();
        $this->assertSame([1, 0], [DuesSms::run(), DuesSms::run()]);
        $this->clock('2028-02-29 23:40');
        Receipts::take($this->school, 'school', $this->guardianOf($b), Receipts::spread($this->school, 'school', $this->guardianOf($b), 50000), $this->paper('2028-02-29'), $this->eduUserId());
        $this->assertSame(1, SmsMessage::query()->count(), 'not at night');
        $this->clock('2028-03-01 09:08');
        $this->assertSame([1, 0], [ReceiptSms::run(), ReceiptSms::run()]);
        $this->assertSame([1, 0], [MonthRun::run(), MonthRun::run()]);
        Students::leave($b->refresh(), '2028-02-29', 'moved', $this->eduUserId());
        $this->assertSame(0, $this->stateOf($b)['owed']);
        $this->assertSame('2028-03-10', EduCharge::query()->where('student_id', $a->id)->where('month', '2028-03-01')->sole()->due_on->toDateString());

        // Six months later his name goes, on the day itself and not before, once.
        EduSettings::save($this->school, ['wipe_months' => 6]);
        $this->clock('2028-08-28 02:40');
        $this->assertSame(0, Wiping::run());
        $this->clock('2028-08-29 02:40');
        $this->assertSame([1, 0], [Wiping::run(), Wiping::run()]);
        $this->assertStringContainsString('প্রাক্তন', $b->fresh()->label());
        $this->get(route('panel.school_students.show', $b))->assertOk()->assertDontSee('রিমি');
        $this->get(route('panel.school_fees.student', $b))->assertOk();
        $this->get(route('panel.school_fees.receipts'))->assertOk()->assertDontSee('রিমি');
    }

    /** What was put down late: a class that went up a month ago, a receipt taken back after a move. No month is lost, none is asked twice. */
    public function test_a_move_that_is_written_down_late_loses_no_month(): void
    {
        [$five, $six] = [$this->group('পঞ্চম'), $this->group('ষষ্ঠ')];
        $this->fee('মাসিক বেতন', 'monthly', 50000, [(string) $six->id => 80000]);
        $a = $this->admit($five, 'নমুনা রাফি', 1, on: '2027-01-01');
        $this->open('2027-01');
        $this->clock('2027-02-01 00:10');
        MonthRun::run();
        $receipt = Receipts::take($this->school, 'school', $this->guardianOf($a), Receipts::spread($this->school, 'school', $this->guardianOf($a), 50000), $this->paper('2027-01-31'), $this->eduUserId());
        $this->clock('2027-02-20 10:00');
        Students::move($a->refresh(), (string) $five->id, (string) $six->id, '2027-01-01', 4, 2027, $this->eduUserId());
        $s = $this->stateOf($a);
        $this->assertSame([80000, 1], [$s['owed'], $s['months']], 'January was paid for the old class and stays, February costs the new one');
        $this->assertCount(1, Charges::astray($a->refresh(), $s));
        Receipts::undo($receipt, 'টাকার অঙ্ক ভুল', $this->eduUserId());
        $s = $this->stateOf($a);
        $this->assertSame([160000, 2, []], [$s['owed'], $s['months'], Charges::astray($a->refresh(), $s)], 'without the money January is asked by the new class');
        // What the office agreed by hand for this month stays when he changes the section.
        $row = EduCharge::query()->standing()->where('student_id', $a->id)->where('month', '2027-02-01')->sole();
        Charges::change($row, 30000, 'agreed', $this->eduUserId());
        Students::move($a->refresh(), (string) $six->id, (string) $five->id, '2027-02-15', 5, 2027, $this->eduUserId());
        $this->assertSame(30000 + 80000, $this->stateOf($a)['owed']);
    }

    /** Results come in the last week of December and classes go up at once, or on the 5th of January: December costs the old class, January the new one. */
    public function test_a_month_costs_what_the_class_of_most_days_costs(): void
    {
        [$five, $six] = [$this->group('পঞ্চম'), $this->group('ষষ্ঠ')];
        $this->fee('মাসিক বেতন', 'monthly', 50000, [(string) $six->id => 80000]);
        [$early, $late, $new] = [$this->admit($five, 'নমুনা এক', 1), $this->admit($five, 'নমুনা দুই', 2), $this->admit($five, 'নমুনা তিন', 3)];
        $this->clock('2027-12-01 00:10');
        MonthRun::run();
        $this->clock('2027-12-28 10:00');
        Students::move($early, (string) $five->id, (string) $six->id, '2027-12-28', 1, 2028, $this->eduUserId());
        $this->assertSame(50000, $this->stateOf($early)['owed'], 'December of the old class');
        Charges::monthBack($this->school, 'school', '2027-12', $this->eduUserId());
        $this->open('2027-12');
        $this->assertSame(50000, $this->stateOf($early)['owed'], 'the same when it is set afterwards');
        $this->clock('2028-01-01 00:10');
        MonthRun::run();
        $this->assertSame([130000, 100000], [$this->stateOf($early)['owed'], $this->stateOf($late)['owed']]);
        $this->clock('2028-01-05 10:00');
        Students::move($late, (string) $five->id, (string) $six->id, '2028-01-05', 2, 2028, $this->eduUserId());
        $this->clock('2028-01-22 10:00');
        Students::move($new, (string) $five->id, (string) $six->id, '2028-01-22', 3, 2028, $this->eduUserId());
        $this->assertSame([130000, 100000], [$this->stateOf($late)['owed'], $this->stateOf($new)['owed']]);
    }
}
