<?php

namespace App\Modules\Hr\Tests;

use App\Models\AuditLog;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrAttendance;
use App\Modules\Hr\Models\HrAttendanceChange;
use App\Modules\Hr\Models\HrHoliday;
use App\Modules\Hr\Models\HrMonth;
use App\Modules\Hr\Models\HrShift;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\AttendanceWriter;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\HrSettings;
use App\Modules\Hr\Support\MonthClose;
use App\Modules\Hr\Support\ShopCode;
use App\Modules\Labour\Models\Attendance as LabourRow;
use App\Modules\Labour\Models\Worker;
use App\Modules\Parties\Models\Party;
use App\Support\BanglaInput;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M79.02 The day sheet, past days, times and shifts, an employee's own login, the month, closing it, and the farm's wage sheet. Added by hand (batch 18). */
class HrAttendanceTest extends TestCase
{
    use HrTestSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // A Tuesday.
        $this->clockAt('2026-12-22 12:00');
    }

    private function row(Employee $employee, string $day): ?HrAttendance
    {
        return HrAttendance::query()->withoutGlobalScope('business')->where('employee_id', $employee->id)->where('day', $day)->first();
    }

    public function test_the_sheet_of_a_day_for_everybody(): void
    {
        [, $business] = $this->owner();
        [$karim, $rina, $habib] = [$this->employee($business, 'করিম'), $this->employee($business, 'রিনা'), $this->employee($business, 'হাবিব', ['joined_on' => '2026-12-22'])];
        Employees::move($rina, 'leave', '2026-12-20', null, (string) $business->owner_id);
        $this->get(route('panel.hr_attendance.index'))->assertOk()->assertSee('করিম')->assertSee('বাকি সবাই উপস্থিত')->assertDontSee('আগের দিনের হাজিরা বদলানোর কারণ');

        $people = [$karim->id, $rina->id, $habib->id];
        $this->post(route('panel.hr_attendance.store'), ['day' => '২০২৬-১২-২২', 'people' => $people, 'marks' => [$karim->id => 'absent', $rina->id => 'leave'], 'all_present' => '1'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['absent', 'leave', 'present'], [$this->row($karim, '2026-12-22')->mark, $this->row($rina, '2026-12-22')->mark, $this->row($habib, '2026-12-22')->mark]);
        $this->assertSame(3, HrAttendanceChange::query()->count());

        // The same again writes nothing; one change writes one line of history.
        $marks = [$karim->id => 'present', $rina->id => 'leave', $habib->id => 'present'];
        $this->post(route('panel.hr_attendance.store'), ['day' => '2026-12-22', 'marks' => $marks])->assertSessionHasNoErrors();
        $this->post(route('panel.hr_attendance.store'), ['day' => '2026-12-22', 'marks' => $marks])->assertSessionHas('success', 'নতুন কিছু বদলায়নি।');
        $changes = $this->row($karim, '2026-12-22')->history()->get();
        $this->assertSame([2, 'present', 'absent'], [$changes->count(), $changes[0]->new['mark'], $changes[0]->old['mark']]);
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->where('event', 'hr.attendance.sheet')->count());

        $this->post(route('panel.hr_attendance.store'), ['day' => '2026-12-22', 'marks' => [$karim->id => 'asleep']])->assertSessionHasErrors('marks.'.$karim->id);
        $this->post(route('panel.hr_attendance.store'), ['day' => '2026-12-23', 'marks' => $marks])->assertSessionHasErrors('day');

        // Yesterday needs a reason; somebody who had not joined yet is left out.
        $this->get(route('panel.hr_attendance.index', ['day' => '2026-12-21']))->assertOk()->assertSee('করিম')->assertDontSee('হাবিব')->assertSee('আগের দিনের হাজিরা বদলানোর কারণ');
        $this->post(route('panel.hr_attendance.store'), ['day' => '2026-12-21', 'marks' => $marks])->assertSessionHasErrors('reason');
        $this->post(route('panel.hr_attendance.store'), ['day' => '2026-12-21', 'marks' => $marks, 'reason' => 'কাল লেখা হয়নি'])->assertSessionHasNoErrors();
        $this->assertSame(['present', null], [$this->row($karim, '2026-12-21')->mark, $this->row($habib, '2026-12-21')]);

        // Seven days back is the last one; the owner's rule moves it.
        $this->post(route('panel.hr_attendance.store'), ['day' => '2026-12-14', 'marks' => $marks, 'reason' => 'ভুল ছিল'])->assertSessionHasErrors('day');
        $this->post(route('panel.hr_attendance.store'), ['day' => '2026-12-15', 'marks' => $marks, 'reason' => 'ভুল ছিল'])->assertSessionHasNoErrors();
        $this->rules($business, ['edit_days' => 0]);
        $this->post(route('panel.hr_attendance.store'), ['day' => '2026-12-21', 'marks' => [$karim->id => 'absent'], 'reason' => 'ভুল ছিল'])->assertSessionHasErrors('day');
    }

    public function test_times_give_late_half_a_day_and_extra_minutes(): void
    {
        [, $business] = $this->owner();
        $this->shift($business);
        $karim = $this->employee($business);
        $save = fn (string $day, array $data) => $this->put(route('panel.hr_attendance.day.save', [$karim, $day]), $data + ['mark' => 'auto', 'reason' => 'খাতা দেখে']);
        $facts = fn (string $day) => $this->row($karim, $day)?->only(['mark', 'minutes_worked', 'minutes_late', 'minutes_over', 'by_hand']);
        $this->get(route('panel.hr_attendance.day', [$karim, '2026-12-21']))->assertOk()->assertSee('সময় থেকে হিসাব করুন');

        $save('2026-12-21', ['in' => '০৯:১০', 'out' => '১৭:২৯'])->assertSessionHasNoErrors();
        $this->assertSame(['mark' => 'present', 'minutes_worked' => 499, 'minutes_late' => 0, 'minutes_over' => 0, 'by_hand' => false], $facts('2026-12-21'));
        $save('2026-12-20', ['in' => '9:11', 'out' => '17:30'])->assertSessionHasNoErrors();
        $this->assertSame(['mark' => 'late', 'minutes_worked' => 499, 'minutes_late' => 11, 'minutes_over' => 30, 'by_hand' => false], $facts('2026-12-20'));
        $save('2026-12-19', ['in' => '11:01', 'out' => '17:00'])->assertSessionHasNoErrors();
        $this->assertSame(['half', 121], [$facts('2026-12-19')['mark'], $facts('2026-12-19')['minutes_late']]);
        $save('2026-12-17', ['in' => '09:00', 'out' => '13:47'])->assertSessionHasNoErrors();
        $this->assertSame(['half', 287], [$facts('2026-12-17')['mark'], $facts('2026-12-17')['minutes_worked']]);
        // Friday, the weekly day off: nobody is late, and nothing is extra.
        $save('2026-12-18', ['in' => '12:00', 'out' => '20:00'])->assertSessionHasNoErrors();
        $this->assertSame(['mark' => 'present', 'minutes_worked' => 480, 'minutes_late' => 0, 'minutes_over' => 0, 'by_hand' => false], $facts('2026-12-18'));

        // What the owner chooses stays, with the times beside it.
        $save('2026-12-20', ['mark' => 'present', 'in' => '09:11', 'out' => '17:30', 'note' => 'রাস্তায় জ্যাম'])->assertSessionHasNoErrors();
        $this->assertSame(['mark' => 'present', 'minutes_worked' => 499, 'minutes_late' => 11, 'minutes_over' => 30, 'by_hand' => true], $facts('2026-12-20'));
        $this->assertSame('খাতা দেখে', $this->row($karim, '2026-12-20')->history()->first()->reason);
        $this->get(route('panel.hr_attendance.day', [$karim, '2026-12-20']))->assertOk()->assertSee('কে কী বদলেছেন')->assertSee('রাস্তায় জ্যাম');

        $save('2026-12-21', ['in' => ''])->assertSessionHasErrors('in');
        $save('2026-12-21', ['in' => '', 'out' => '17:00', 'mark' => 'present'])->assertSessionHasErrors('in');
        $save('2026-12-21', ['in' => '25:00'])->assertSessionHasErrors('in');
        $save('2026-12-21', ['mark' => 'absent', 'in' => '09:00'])->assertSessionHasErrors('mark');
        $save('2026-12-21', ['in' => '09:00', 'out' => '08:59'])->assertSessionHasErrors('out');
        $save('2026-12-22', ['in' => '09:00', 'out' => '17:00'])->assertSessionHasErrors('out');
        $this->get(route('panel.hr_attendance.day', [$karim, '2026-13-40']))->assertNotFound();

        // Absent after all: the times go, the history keeps them.
        $save('2026-12-21', ['mark' => 'absent'])->assertSessionHasNoErrors();
        $row = $this->row($karim, '2026-12-21');
        $this->assertSame([null, null, 0], [$row->in_at, $row->out_at, $row->minutes_worked]);
        $this->assertStringContainsString('2026-12-21T03:10:00', $row->history()->first()->old['in_at']);

        // A new shift does not touch days already written.
        HrShift::query()->update(['starts_at' => '08:00']);
        $save('2026-12-19', ['in' => '11:01', 'out' => '16:00'])->assertSessionHasNoErrors();
        $this->assertSame(121, $facts('2026-12-19')['minutes_late']);
    }

    public function test_a_night_shift_over_midnight_with_the_own_login(): void
    {
        [$owner, $business] = $this->owner();
        $night = $this->shift($business, '22:00', '06:00');
        [$guard, $user] = $this->employeeWithLogin($business, 'হাবিব', ['shift_id' => $night->id]);
        $this->rules($business, ['self_check' => 1, 'self_code' => 0]);

        $this->clockAt('2026-12-22 21:50');
        $this->asMember($user, $business);
        $this->get(route('panel.my_attendance.index'))->assertOk()->assertSee('আমি এসেছি');
        $this->post(route('panel.my_attendance.out'))->assertSessionHasErrors('self');
        $this->post(route('panel.my_attendance.in'))->assertSessionHasNoErrors();
        $this->post(route('panel.my_attendance.in'))->assertSessionHasErrors('self');
        $this->clockAt('2026-12-23 06:40');
        $this->get(route('panel.my_attendance.index'))->assertOk()->assertSee('আমি যাচ্ছি');
        $this->post(route('panel.my_attendance.out'))->assertSessionHasNoErrors();
        $row = $this->row($guard, '2026-12-22');
        $this->assertSame(['present', 530, 0, 40, true, true], [$row->mark, $row->minutes_worked, $row->minutes_late, $row->minutes_over, $row->self_in, $row->self_out]);
        $this->assertNull($this->row($guard, '2026-12-23'));

        // Half past midnight is last night's shift, and very late.
        $this->clockAt('2026-12-24 00:30');
        $this->post(route('panel.my_attendance.in'))->assertSessionHasNoErrors();
        $this->assertSame(['half', 150], [$this->row($guard, '2026-12-23')->mark, $this->row($guard, '2026-12-23')->minutes_late]);

        // Forgotten: at noon the way out is closed, and the owner writes it.
        $this->clockAt('2026-12-24 12:30');
        $this->post(route('panel.my_attendance.out'))->assertSessionHasErrors('self');
        $this->asMember($owner, $business);
        $this->put(route('panel.hr_attendance.day.save', [$guard, '2026-12-23']), ['mark' => 'late', 'in' => '00:30', 'out' => '06:00', 'reason' => 'বের হওয়া চাপেনি'])->assertSessionHasNoErrors();
        $row = $this->row($guard, '2026-12-23');
        $this->assertSame(['late', 330, true, false], [$row->mark, $row->minutes_worked, $row->self_in, $row->self_out]);
    }

    public function test_the_own_login_sees_only_itself_and_needs_the_number_at_the_shop(): void
    {
        [$owner, $business] = $this->owner();
        $this->shift($business);
        $other = $this->employee($business, 'গোপন করিম');
        [$salma, $user] = $this->employeeWithLogin($business);
        $this->asMember($user, $business);

        // Off at the start: the page is there to look at.
        $this->get(route('panel.my_attendance.index'))->assertOk()->assertSee('সালমা খাতুন')->assertDontSee('গোপন করিম')->assertDontSee('আমি এসেছি');
        $this->post(route('panel.my_attendance.in'))->assertSessionHasErrors('self');
        $this->get(route('panel.home'))->assertOk()->assertSee('আমার হাজিরা');
        $this->get(route('panel.hr_attendance.person', $other))->assertForbidden();
        $this->get(route('panel.hr_attendance.code'))->assertForbidden();

        $this->rules($business, ['self_check' => 1]);
        $this->clockAt('2026-12-22 09:05');
        $code = ShopCode::now($business);
        $wrong = str_pad((string) (((int) $code + 1) % 10000), 4, '0', STR_PAD_LEFT);
        $wrong = $wrong === ShopCode::now($business, 1) ? str_pad((string) (((int) $code + 2) % 10000), 4, '0', STR_PAD_LEFT) : $wrong;
        $this->post(route('panel.my_attendance.in'))->assertSessionHasErrors('code');
        $this->post(route('panel.my_attendance.in'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertNull($this->row($salma, '2026-12-22'));
        // Bangla digits, and the number of a moment ago.
        $this->clockAt('2026-12-22 09:09');
        $this->post(route('panel.my_attendance.in'), ['code' => strtr($code, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'])])->assertSessionHasNoErrors();
        $this->assertSame(['present', true, (string) $user->id], [$this->row($salma, '2026-12-22')->mark, $this->row($salma, '2026-12-22')->self_in, (string) $this->row($salma, '2026-12-22')->created_by]);

        // An old number is worth nothing, and guessing ends.
        $this->clockAt('2026-12-22 17:00');
        foreach (range(1, 5) as $try) {
            $this->post(route('panel.my_attendance.out'), ['code' => $code === ShopCode::now($business) ? $wrong : $code])->assertSessionHasErrors('code');
        }
        $this->post(route('panel.my_attendance.out'), ['code' => ShopCode::now($business)])->assertSessionHasErrors('code');
        $this->clockAt('2026-12-22 17:20');
        $this->post(route('panel.my_attendance.out'), ['code' => ShopCode::now($business)])->assertSessionHasNoErrors();
        $this->assertSame(491, $this->row($salma, '2026-12-22')->minutes_worked);
        $this->post(route('panel.my_attendance.in'), ['code' => ShopCode::now($business)])->assertSessionHasErrors('self');

        // Another shop has another number.
        $this->asMember($owner, $business);
        $page = BanglaInput::digits($this->get(route('panel.hr_attendance.code'))->assertOk()->getContent());
        $this->assertStringContainsString(ShopCode::now($business), $page);
        [, $second] = $this->owner();
        $this->assertNotSame([ShopCode::now($business), ShopCode::now($business, 1)], [ShopCode::now($second), ShopCode::now($second, 1)]);
    }

    public function test_marks_of_the_owner_and_the_own_press_together(): void
    {
        [, $business] = $this->owner();
        $this->shift($business);
        [$salma, $user] = $this->employeeWithLogin($business);
        $this->rules($business, ['self_check' => 1, 'self_code' => 0]);
        $by = (string) $business->owner_id;
        $press = function () use ($user, $business) {
            $this->asMember($user, $business);

            return $this->post(route('panel.my_attendance.in'));
        };

        // Written as absent in the morning, comes after all: the clock decides. On leave: the owner has to say so.
        $this->clockAt('2026-12-22 09:30');
        AttendanceWriter::sheet($business, '2026-12-22', [(string) $salma->id => 'absent'], null, $by);
        $press()->assertSessionHasNoErrors();
        $this->assertSame(['late', false], [$this->row($salma, '2026-12-22')->mark, $this->row($salma, '2026-12-22')->by_hand]);
        $this->clockAt('2026-12-23 09:30');
        AttendanceWriter::sheet($business, '2026-12-23', [(string) $salma->id => 'leave'], null, $by);
        $press()->assertSessionHasErrors('self');
        // Written as present already: that stays, with the time.
        $this->clockAt('2026-12-24 09:30');
        AttendanceWriter::sheet($business, '2026-12-24', [(string) $salma->id => 'present'], null, $by);
        $press()->assertSessionHasNoErrors();
        $this->assertSame(['present', 30], [$this->row($salma, '2026-12-24')->mark, $this->row($salma, '2026-12-24')->minutes_late]);
        // On long leave or gone: nothing to press.
        $this->clockAt('2026-12-26 09:30');
        Employees::move($salma, 'leave', '2026-12-26', null, $by);
        $press()->assertSessionHasErrors('self');
        $this->get(route('panel.my_attendance.index'))->assertOk()->assertDontSee('আমি এসেছি');
    }

    public function test_the_month_adds_up_prints_and_downloads(): void
    {
        [, $business] = $this->owner();
        $this->shift($business);
        $this->get(route('panel.hr_holidays.create'))->assertOk();
        $this->post(route('panel.hr_holidays.store'), ['day' => '2026-12-16', 'name' => 'বিজয় দিবস'])->assertSessionHasNoErrors();
        $this->rules($business, ['edit_days' => 45]);
        $karim = $this->employee($business, '=করিম মিয়া', ['joined_on' => '2026-12-10']);
        $by = (string) $business->owner_id;
        $id = (string) $karim->id;
        foreach (['2026-12-10' => ['auto', '09:00', '17:00'], '2026-12-12' => ['auto', '09:20', '18:00'], '2026-12-13' => ['absent', null, null], '2026-12-14' => ['leave', null, null], '2026-12-15' => ['half', null, null], '2026-12-16' => ['present', null, null]] as $day => [$mark, $in, $out]) {
            AttendanceWriter::day($karim, $day, ['mark' => $mark, 'in' => $in, 'out' => $out, 'note' => null], 'খাতা থেকে', $by);
        }

        // 10 to 22 December: 13 days, of which 11 and 18 are Fridays.
        $this->assertSame([$id => ['present' => 2, 'late' => 1, 'half' => 1, 'absent' => 1, 'leave' => 1, 'holiday' => 2, 'not_marked' => 5, 'worked_off' => 1, 'labour_full' => 0, 'labour_half' => 0, 'minutes_worked' => 1000, 'minutes_over' => 60, 'minutes_late' => 20]],
            AttendanceBook::month($business, [$id], '2026-12'));
        $this->assertSame([], AttendanceBook::month($business, [], '2026-12'));
        $this->assertSame(0, array_sum(AttendanceBook::month($business, [$id], '2026-11')[$id]));

        $this->get(route('panel.hr_attendance.month'))->assertOk()->assertSee('=করিম মিয়া')->assertSee('দে')->assertSee('১৬:৪০');
        $this->get(route('panel.hr_attendance.month', ['print' => 1]))->assertOk()->assertSee('window.print()', false)->assertSee('মাস এখনো বন্ধ হয়নি');
        $this->get(route('panel.hr_attendance.person', [$karim, 'print' => 1]))->assertOk()->assertSee('E-', false);
        $this->get(route('panel.hr_attendance.month', ['month' => 'nonsense']))->assertOk();
        $csv = $this->get(route('panel.hr_attendance.csv', ['month' => '2026-12']))->assertOk()->streamedContent();
        $lines = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));
        $this->assertSame([15 + 31, "'=করিম মিয়া", '2', '1', '1', '1', '1', '2', '5', '1', '1000', '60', '20'], [count($lines[1]), $lines[1][1], ...array_slice($lines[1], 4, 11)]);
        $this->assertSame(['', 'উ', 'ব', 'দে'], [$lines[1][15 + 8], $lines[1][15 + 9], $lines[1][15 + 10], $lines[1][15 + 11]]);
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'hr.attendance.exported')->count());
    }

    public function test_a_closed_month_does_not_change(): void
    {
        [$owner, $business] = $this->owner();
        $this->shift($business);
        $karim = $this->employee($business, 'করিম', ['joined_on' => '2026-12-28']);
        $id = (string) $karim->id;
        $by = (string) $owner->id;
        $this->post(route('panel.hr_attendance.close'), ['month' => '2026-12'])->assertSessionHasErrors('month');
        $this->clockAt('2027-01-03 10:00');
        AttendanceWriter::sheet($business, '2026-12-28', [$id => 'present'], 'খাতা', $by);
        AttendanceWriter::day($karim, '2026-12-29', ['mark' => 'auto', 'in' => '09:00', 'out' => null, 'note' => null], 'খাতা', $by);
        $this->post(route('panel.hr_attendance.close'), ['month' => '2026-12'])->assertSessionHasErrors('with_gaps');
        $this->assertFalse(AttendanceBook::isClosed($business, '2026-12'));
        $this->post(route('panel.hr_attendance.close'), ['month' => '2026-12', 'with_gaps' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(AttendanceBook::isClosed($business, '2026-12'));
        $before = AttendanceBook::month($business, [$id], '2026-12')[$id];
        $this->assertSame([2, 2], [$before['present'], $before['not_marked']]);

        // Nothing gets in: sheet, day, holiday; and new rules do not rewrite it.
        $this->post(route('panel.hr_attendance.store'), ['day' => '2026-12-30', 'marks' => [$id => 'present'], 'reason' => 'ভুল'])->assertSessionHasErrors('day');
        $this->put(route('panel.hr_attendance.day.save', [$karim, '2026-12-30']), ['mark' => 'present', 'reason' => 'ভুল'])->assertSessionHasErrors('day');
        $this->post(route('panel.hr_holidays.store'), ['day' => '2026-12-30', 'name' => 'ছুটি'])->assertSessionHasErrors('day');
        $this->rules($business, ['weekly_off' => ['wed', 'thu']]);
        $this->assertSame($before, AttendanceBook::month($business, [$id], '2026-12')[$id]);
        $this->get(route('panel.hr_attendance.month', ['month' => '2026-12']))->assertOk()->assertSee('আবার খুলুন')->assertDontSee('এই মাস বন্ধ করুন');
        $this->get(route('panel.hr_attendance.day', [$karim, '2026-12-29']))->assertOk()->assertDontSee('সময় থেকে হিসাব করুন');
        $this->post(route('panel.hr_attendance.close'), ['month' => '2026-12'])->assertSessionHasErrors('month');

        // A manager closes, only the owner opens again, with a reason.
        $this->signInStaff($business, 'manager');
        $this->post(route('panel.hr_attendance.reopen'), ['month' => '2026-12', 'reason' => 'ভুল আছে'])->assertForbidden();
        $this->asMember($owner, $business);
        $this->post(route('panel.hr_attendance.reopen'), ['month' => '2026-12'])->assertSessionHasErrors('reason');
        $this->post(route('panel.hr_attendance.reopen'), ['month' => '2026-12', 'reason' => 'ভুল আছে'])->assertSessionHasNoErrors();
        $this->assertNull(HrMonth::query()->where('month', '2026-12')->sole()->closed_at);
        $this->post(route('panel.hr_attendance.store'), ['day' => '2026-12-30', 'marks' => [$id => 'present'], 'reason' => 'ভুল'])->assertSessionHasNoErrors();
        $this->assertSame(['hr.month.closed', 'hr.month.reopened'], AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'hr.month.%')->orderBy('created_at')->orderBy('id')->pluck('event')->all());
    }

    public function test_the_farms_wage_sheet_and_hr_are_one_attendance(): void
    {
        $this->seed(UnitSeeder::class);
        [, $business] = $this->owner('farm');
        $party = new Party(['name' => 'জলিল মিয়া', 'mobile' => '+8801911000401']);
        $party->save();
        $party->roles()->create(['role_key' => 'worker']);
        $worker = new Worker(['skill' => 'general']);
        $worker->forceFill(['party_id' => $party->id, 'daily_rate_paisa' => 60000])->save();
        $wage = fn (string $day, string $mark, array $more = []) => $this->post(route('panel.attendance.store'), ['worked_on' => $day, 'work' => 'রোপণ', ...$more, 'rows' => [['party_id' => $party->id, 'mark' => $mark, 'rate' => '600']]]);

        // Written before HR knew him, taken over, and counted: nothing is copied.
        $wage('2026-12-19', 'full')->assertSessionHasNoErrors();
        $jalil = Employees::takeOver($business, $worker, (string) $business->owner_id)->load('business');
        $id = (string) $jalil->id;
        $wage('2026-12-20', 'half')->assertSessionHasNoErrors();
        $figures = AttendanceBook::month($business, [$id], '2026-12')[$id];
        $this->assertSame([1, 1, 1, 1, 2, 0], [$figures['present'], $figures['half'], $figures['labour_full'], $figures['labour_half'], $figures['not_marked'], HrAttendance::query()->count()]);

        // The sheet shows the farm's day and does not write over it.
        $this->get(route('panel.hr_attendance.index', ['day' => '2026-12-20']))->assertOk()->assertSee('মজুরির খাতা থেকে');
        $this->post(route('panel.hr_attendance.store'), ['day' => '2026-12-20', 'marks' => [$id => 'absent'], 'reason' => 'ভুল'])->assertSessionHas('success', 'নতুন কিছু বদলায়নি।');
        $this->put(route('panel.hr_attendance.day.save', [$jalil, '2026-12-20']), ['mark' => 'absent', 'reason' => 'ভুল'])->assertSessionHasErrors('mark');
        $this->assertSame(0, HrAttendance::query()->count());

        // A day HR has as absent: the wage sheet warns, and what is written there counts; taken back, HR's own is there again.
        $this->post(route('panel.hr_attendance.store'), ['day' => '2026-12-22', 'marks' => [$id => 'absent']])->assertSessionHasNoErrors();
        $wage('2026-12-22', 'full')->assertSessionHas('sheet_warnings', fn ($w) => count($w) === 1 && str_contains($w[0], 'অনুপস্থিত'));
        $wage('2026-12-22', 'full', ['confirm' => '1'])->assertSessionHasNoErrors();
        $day = fn () => AttendanceBook::days($business, [$id], '2026-12')[$id]['2026-12-22'];
        $this->assertSame(['present', 'labour'], [$day()['mark'], $day()['from']]);
        $row = LabourRow::query()->where('worked_on', '2026-12-22')->sole();
        $this->post(route('panel.attendance.cancel', $row), ['reason' => 'ভুল দিনে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame(['absent', 'hr'], [$day()['mark'], $day()['from']]);

        // A closed month keeps its answer, and the wage sheet says so.
        $this->clockAt('2027-01-02 10:00');
        MonthClose::close($business, '2026-12', true, (string) $business->owner_id);
        $wage('2026-12-21', 'full')->assertSessionHas('sheet_warnings');
        $wage('2026-12-21', 'full', ['confirm' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, AttendanceBook::month($business, [$id], '2026-12')[$id]['labour_full']);

        // HR off: the farm's sheet has no word about it.
        $this->hrOn($business, false);
        $wage('2026-12-24', 'full')->assertSessionHasNoErrors()->assertSessionMissing('sheet_warnings');
    }

    public function test_the_owners_rules(): void
    {
        [, $business] = $this->owner();
        $business->forceFill(['settings' => ['document_language' => 'en']])->save();
        $this->get(route('panel.hr_settings.edit'))->assertOk()->assertSee('শুক্রবার');
        $good = ['weekly_off' => ['sat', 'fri'], 'edit_days' => '১০', 'half_late_minutes' => '৬০', 'half_work_percent' => '50', 'over_after' => '15', 'self_check' => '1'];
        $this->put(route('panel.hr_settings.update'), ['edit_days' => '46'] + $good)->assertSessionHasErrors('edit_days');
        $this->put(route('panel.hr_settings.update'), ['weekly_off' => ['xyz']] + $good)->assertSessionHasErrors('weekly_off.0');
        $this->put(route('panel.hr_settings.update'), $good)->assertSessionHasNoErrors();
        $this->assertEquals(['weekly_off' => ['sat', 'fri'], 'edit_days' => 10, 'half_late_minutes' => 60, 'half_work_percent' => 50, 'over_after' => 15, 'self_check' => 1, 'self_code' => 0], HrSettings::of($business->fresh()));
        $this->assertSame('en', $business->fresh()->settings['document_language']);
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'hr.settings.updated')->count());
        // No day off at all is a choice too.
        $this->put(route('panel.hr_settings.update'), array_diff_key($good, ['weekly_off' => 1]))->assertSessionHasNoErrors();
        $this->assertSame([], HrSettings::of($business->fresh())['weekly_off']);

        $this->signInStaff($business, 'manager');
        $this->get(route('panel.hr_settings.edit'))->assertForbidden();
        $this->get(route('panel.hr_attendance.index'))->assertOk();
    }

    public function test_shifts_posts_and_holidays_in_use(): void
    {
        [, $business] = $this->owner();
        $day = ['name' => 'দিন', 'starts_at' => '৯:০০', 'ends_at' => '১৭:০০', 'grace_minutes' => '১০', 'is_default' => '1', 'active' => '1'];
        $this->post(route('panel.hr_shifts.store'), ['ends_at' => '09:00'] + $day)->assertSessionHasErrors('ends_at');
        $this->post(route('panel.hr_shifts.store'), ['starts_at' => 'নয়টা'] + $day)->assertSessionHasErrors('starts_at');
        $this->post(route('panel.hr_shifts.store'), ['active' => ''] + $day)->assertSessionHasErrors('is_default');
        $this->post(route('panel.hr_shifts.store'), $day)->assertSessionHasNoErrors();
        $this->post(route('panel.hr_shifts.store'), ['name' => 'রাত', 'starts_at' => '22:00', 'ends_at' => '06:00'] + $day)->assertSessionHasNoErrors();
        $this->assertSame(['রাত'], HrShift::query()->where('is_default', true)->pluck('name')->all());
        $shift = HrShift::query()->where('name', 'দিন')->sole();
        $this->assertSame('09:00', $shift->starts_at);
        $this->employee($business, 'করিম', ['shift_id' => $shift->id]);
        $this->delete(route('panel.hr_shifts.destroy', $shift))->assertSessionHas('error');

        $this->post(route('panel.hr_posts.store'), ['kind' => 'post', 'name' => 'Cashier', 'active' => '1'])->assertSessionHasNoErrors();
        $this->post(route('panel.hr_posts.store'), ['kind' => 'post', 'name' => 'cashier', 'active' => '1'])->assertSessionHasErrors('name');
        $this->post(route('panel.hr_posts.store'), ['kind' => 'section', 'name' => 'cashier', 'active' => '1'])->assertSessionHasNoErrors();
        $post = \App\Modules\Hr\Models\HrPost::query()->where('kind', 'post')->sole();
        $this->employee($business, 'রিনা', ['post_id' => $post->id]);
        $this->delete(route('panel.hr_posts.destroy', $post))->assertSessionHas('error');

        $holiday = HrHoliday::query()->create(['day' => '2026-12-16', 'name' => 'বিজয় দিবস']);
        $this->assertSame(['2026-12-16' => 'বিজয় দিবস'], array_filter(AttendanceBook::daysOff($business, '2026-12-14', '2026-12-20')));
        $this->delete(route('panel.hr_holidays.destroy', $holiday))->assertSessionHas('success');
    }
}
