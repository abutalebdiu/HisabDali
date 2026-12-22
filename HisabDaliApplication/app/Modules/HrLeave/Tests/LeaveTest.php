<?php

namespace App\Modules\HrLeave\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrAttendance;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\AttendanceWriter;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\MonthClose;
use App\Modules\Hr\Tests\HrTestSetup;
use App\Modules\HrLeave\Models\HrLeave;
use App\Modules\HrLeave\Models\HrLeaveDay;
use App\Modules\HrLeave\Models\HrLeaveKind;
use App\Modules\HrLeave\Support\LeaveBalances;
use App\Modules\HrLeave\Support\LeaveBook;
use App\Modules\HrLeave\Support\LeaveKinds;
use App\Modules\HrLeave\Support\LeaveSettings;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Access\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M79.03 Kinds of leave, asking, deciding, the marks in the attendance, what is left, and who sees what. Added by hand (batch 19). */
class LeaveTest extends TestCase
{
    use HrTestSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // A Tuesday; Friday is the weekly day off.
        $this->clockAt('2026-12-22 12:00');
    }

    private function kind(Business $business, string $key): HrLeaveKind
    {
        LeaveKinds::ensure($business);

        return HrLeaveKind::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name', __('hr_leave.start_kinds.'.$key, [], 'bn'))->sole();
    }

    private function mark(Employee $employee, string $day): ?string
    {
        return HrAttendance::query()->withoutGlobalScope('business')->where('employee_id', $employee->id)->where('day', $day)->value('mark');
    }

    /** @return array<string, mixed> */
    private function left(Business $business, Employee $employee, HrLeaveKind $kind, int $year = 2026): array
    {
        return LeaveBalances::of($business->refresh(), collect([$employee]), collect([$kind]), $year)[(string) $employee->id][(string) $kind->id];
    }

    /** @param array<string, mixed> $data */
    private function write(Employee $employee, HrLeaveKind $kind, string $from, string $to = '', array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->from(route('panel.hr_leave.create'))->post(route('panel.hr_leave.store'), $data + ['employee_id' => $employee->id, 'kind_id' => $kind->id, 'from' => $from, 'to' => $to, 'approve_now' => '1']);
    }

    private function heard(User|string $user, string $type): int
    {
        return Notification::query()->where('user_id', $user instanceof User ? $user->id : $user)->where('type', $type)->where('channel', 'in_app')->count();
    }

    public function test_the_usual_kinds_are_there_once(): void
    {
        [, $business] = $this->owner();
        $this->get(route('panel.hr_leave.index'))->assertOk()->assertSee('আজ কেউ ছুটিতে নেই');
        $this->get(route('panel.hr_leave.settings'))->assertOk()->assertSee('শুরুর মান; আপনার নিয়ম বসান, আইনের পরামর্শ নয়।');
        $this->assertSame(5, HrLeaveKind::query()->count());
        $casual = $this->kind($business, 'casual');
        $annual = $this->kind($business, 'annual');
        $this->assertSame([10, true, false, null], [$casual->days_a_year, $casual->part_year, $casual->carry, $casual->worked_days]);
        $this->assertSame([null, 18, 12, true, 60], [$annual->days_a_year, $annual->worked_days, $annual->after_months, $annual->carry, $annual->carry_most]);

        // One deleted by the owner does not come back.
        $this->delete(route('panel.hr_leave_kinds.destroy', $casual))->assertSessionHas('success');
        $this->get(route('panel.hr_leave.index'))->assertOk();
        $this->assertSame(4, HrLeaveKind::query()->count());
    }

    public function test_an_employee_asks_and_the_office_approves(): void
    {
        [$owner, $business] = $this->owner();
        [$salma, $login] = $this->employeeWithLogin($business);
        $casual = $this->kind($business, 'casual');
        $this->get(route('panel.my_leave.index'))->assertOk()->assertSee('নৈমিত্তিক ছুটি')->assertSee('ছুটির আবেদন');

        // Thursday to Sunday with Bangla digits: Friday is not counted.
        $this->post(route('panel.my_leave.store'), ['kind_id' => $casual->id, 'from' => '২০২৬-১২-২৪', 'to' => '২০২৬-১২-২৭', 'reason' => 'বোনের বিয়ে'])->assertSessionHasNoErrors()->assertRedirect(route('panel.my_leave.index'));
        $leave = HrLeave::query()->withoutGlobalScope('business')->sole();
        $this->assertSame(['asked', 6, true, 'বোনের বিয়ে', 'L-0001'], [$leave->state, $leave->halves, $leave->by_self, $leave->reason, $leave->number]);
        $this->assertStringNotContainsString('বিয়ে', (string) DB::table('hr_leaves')->value('reason_enc'));
        $this->assertNull($this->mark($salma, '2026-12-24'));
        $this->assertSame(1, $this->heard($owner, 'leave.for_office'));
        $this->assertStringNotContainsString('বিয়ে', Notification::query()->where('user_id', $owner->id)->get()->toJson(JSON_UNESCAPED_UNICODE));

        // Not her own to decide, and not hers to see the office's pages.
        $this->post(route('panel.hr_leave.approve', $leave))->assertForbidden();
        $this->get(route('panel.hr_leave.show', $leave))->assertForbidden();

        $this->asMember($owner, $business);
        $this->get(route('panel.hr_leave.index'))->assertOk()->assertSee('সালমা খাতুন');
        $this->get(route('panel.hr_leave.show', $leave))->assertOk()->assertSee('বোনের বিয়ে')->assertSee('২৪-১২-২০২৬')->assertDontSee('২৫-১২-২০২৬');
        $this->post(route('panel.hr_leave.approve', $leave), ['note' => 'ঠিক আছে'])->assertSessionHasNoErrors();
        $this->assertSame(['leave', null, 'leave', 'leave'], array_map(fn ($d) => $this->mark($salma, $d), ['2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27']));
        $this->assertSame([20, 6, 14], [($b = $this->left($business, $salma, $casual))['given'], $b['used'], $b['left']]);
        $this->assertSame(1, $this->heard($login, 'leave.for_employee'));
        $this->get(route('panel.hr_leave.calendar'))->assertOk()->assertSee('সালমা খাতুন');

        // On the day itself she cannot press "I am here", and the office's page says that she is away.
        $this->clockAt('2026-12-24 09:00');
        $this->get(route('panel.hr_leave.index'))->assertOk()->assertSeeInOrder(['আজ ছুটিতে', 'সালমা খাতুন']);
        $this->get(route('panel.hr_attendance.index'))->assertOk()->assertSee('সালমা খাতুন');

        // Taken back: the marks go, the days are hers again; the change log never says why she was away.
        $this->post(route('panel.hr_leave.cancel', $leave), ['note' => 'বিয়ে পিছিয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 0, null], [$leave->refresh()->state, HrLeaveDay::query()->where('live', true)->count(), $this->mark($salma, '2026-12-26')]);
        $this->assertSame(20, $this->left($business, $salma, $casual)['left']);
        $this->assertSame(2, $this->heard($login, 'leave.for_employee'));
        $this->assertStringNotContainsString('বোনের বিয়ে', AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'hr.leave.%')->get()->toJson(JSON_UNESCAPED_UNICODE));
        $this->post(route('panel.hr_leave.cancel', $leave), ['note' => 'আবার'])->assertSessionHasErrors('leave');
    }

    public function test_the_attendance_has_the_last_word_and_payroll_gets_half_days(): void
    {
        [, $business] = $this->owner();
        $karim = $this->employee($business);
        [$casual, $unpaid] = [$this->kind($business, 'casual'), $this->kind($business, 'unpaid')];
        $id = (string) $karim->id;
        $user = (string) $business->owner_id;
        $month = fn () => LeaveBook::month($business->refresh(), [$id], '2026-12')[$id];
        $this->assertSame(['paid_halves' => 0, 'unpaid_halves' => 0, 'unnamed_halves' => 0], $month());

        $this->rules($business, ['edit_days' => 45]);
        AttendanceWriter::sheet($business, '2026-12-14', [$id => 'absent'], 'খাতা দেখে', $user);
        $this->write($karim, $casual, '2026-12-14', '2026-12-16')->assertSessionHasNoErrors();
        $this->write($karim, $casual, '2026-12-17', data: ['half_part' => 'second', 'to' => '2026-12-19'])->assertSessionHasNoErrors();
        $this->write($karim, $unpaid, '2026-12-20')->assertSessionHasNoErrors();
        $this->assertSame(['leave', 'half', 'leave'], [$this->mark($karim, '2026-12-14'), $this->mark($karim, '2026-12-17'), $this->mark($karim, '2026-12-20')]);
        $this->assertSame(['paid_halves' => 7, 'unpaid_halves' => 2, 'unnamed_halves' => 0], $month());
        $this->assertSame(7, $this->left($business, $karim, $casual)['used']);

        // He came on the 15th after all, half of the 16th, and was simply absent on the 17th.
        AttendanceWriter::sheet($business, '2026-12-15', [$id => 'present'], 'এসেছিলেন', $user);
        AttendanceWriter::sheet($business, '2026-12-16', [$id => 'half'], 'এসেছিলেন', $user);
        AttendanceWriter::sheet($business, '2026-12-17', [$id => 'absent'], 'আসেননি', $user);
        $this->assertSame(['paid_halves' => 3, 'unpaid_halves' => 2, 'unnamed_halves' => 0], $month());
        $this->assertSame(3, $this->left($business, $karim, $casual)['used']);

        // A day marked "leave" without a leave: by the setting of the business.
        AttendanceWriter::sheet($business, '2026-12-21', [$id => 'leave'], 'বলে গেছেন', $user);
        $this->assertSame(['paid_halves' => 5, 'unpaid_halves' => 2, 'unnamed_halves' => 2], $month());
        LeaveSettings::save($business, ['unnamed_paid' => 0]);
        $this->assertSame(['paid_halves' => 3, 'unpaid_halves' => 4, 'unnamed_halves' => 2], $month());

        // What leave covers is never more than what somebody was away.
        $c = AttendanceBook::month($business, [$id], '2026-12')[$id];
        $this->assertLessThanOrEqual(2 * $c['leave'] + $c['half'], 3 + 4);

        // Taking the first one back: absent again on the 14th; the days changed since stay.
        $first = HrLeave::query()->orderBy('number')->first();
        $this->post(route('panel.hr_leave.cancel', $first), ['note' => 'ভুল লেখা'])->assertSessionHasNoErrors();
        $this->assertSame(['absent', 'present', 'half'], [$this->mark($karim, '2026-12-14'), $this->mark($karim, '2026-12-15'), $this->mark($karim, '2026-12-16')]);
    }

    public function test_what_is_refused(): void
    {
        [, $business] = $this->owner();
        $karim = $this->employee($business);
        $casual = $this->kind($business, 'casual');
        $maternity = $this->kind($business, 'maternity');
        $sick = $this->kind($business, 'sick');
        $this->write($karim, $casual, '2026-12-23')->assertSessionHasNoErrors();
        $this->write($karim, $sick, '2026-12-22', '2026-12-23')->assertSessionHasErrors('from');
        $this->write($karim, $casual, '2026-12-25')->assertSessionHasErrors('from');
        $this->write($karim, $casual, '2026-12-29', '2026-12-28')->assertSessionHasErrors('to');
        $this->write($karim, $maternity, '2026-12-29', data: ['half_part' => 'first'])->assertSessionHasErrors('half_part');
        $this->write($karim, $casual, '2025-11-01')->assertSessionHasErrors('from');
        $this->write($karim, $casual, '2029-01-01')->assertSessionHasErrors('from');
        $this->assertSame(1, HrLeave::query()->count());

        // Somebody who came that day.
        AttendanceWriter::sheet($business, '2026-12-22', [(string) $karim->id => 'present'], null, (string) $business->owner_id);
        $this->write($karim, $casual, '2026-12-22')->assertSessionHasErrors('leave');
        $this->assertSame(1, HrLeave::query()->count());

        // Sick for three days wants a paper, or the word that it was seen.
        $this->write($karim, $sick, '2026-12-26', '2026-12-28')->assertSessionHasErrors('paper_seen');
        $this->write($karim, $sick, '2026-12-26', '2026-12-28', ['paper_seen' => '1'])->assertSessionHasNoErrors();

        // A closed month stays as it is.
        $this->rules($business, ['edit_days' => 45]);
        MonthClose::close($business->refresh(), '2026-11', true, (string) $business->owner_id);
        $this->write($karim, $casual, '2026-11-30')->assertSessionHasErrors('from');

        // More than is left, only said at first, then refused.
        $this->write($karim, $casual, '2026-12-29', '2027-01-20')->assertSessionHasNoErrors();
        $long = HrLeave::query()->orderByDesc('number')->first();
        $this->post(route('panel.hr_leave.cancel', $long), ['note' => 'ভুল ছিল'])->assertSessionHasNoErrors();
        LeaveSettings::save($business->refresh(), ['over' => 'refuse']);
        $this->write($karim, $casual, '2027-01-03', '2027-01-20')->assertSessionHasErrors('from');
        $this->assertStringContainsString('বাকি আছে ১০ দিন, লাগছে ১৬ দিন', session('errors')->first('from'));
        $this->write($karim, $this->kind($business, 'annual'), '2026-12-29')->assertSessionHasErrors('from');
    }

    public function test_a_request_is_looked_at_with_what_is_left(): void
    {
        [$owner, $business] = $this->owner();
        [$salma, $login] = $this->employeeWithLogin($business, data: ['joined_on' => '2026-10-10']);
        $casual = $this->kind($business, 'casual');
        // Joined in October: a quarter of ten days, rounded up to half a day.
        $this->assertSame(5, $this->left($business, $salma, $casual)['given']);
        $this->post(route('panel.my_leave.store'), ['kind_id' => $casual->id, 'from' => '2026-12-26', 'to' => '2026-12-29'])->assertSessionHasNoErrors();
        $this->asMember($owner, $business);
        $leave = HrLeave::query()->sole();
        $this->get(route('panel.hr_leave.show', $leave))->assertOk()->assertSee('মঞ্জুর করার আগে দেখুন')->assertSee('বাকি আছে ২½ দিন, লাগছে ৪ দিন');
        $this->post(route('panel.hr_leave.refuse', $leave), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('panel.hr_leave.refuse', $leave), ['note' => 'এই সপ্তাহে লোক কম'])->assertSessionHasNoErrors();
        $this->assertSame('refused', $leave->refresh()->state);

        $this->asMember($login, $business);
        $this->get(route('panel.my_leave.index'))->assertOk()->assertSee('এই সপ্তাহে লোক কম');
        $this->post(route('panel.my_leave.store'), ['kind_id' => $casual->id, 'from' => '2026-12-30'])->assertSessionHasNoErrors();
        $mine = HrLeave::query()->withoutGlobalScope('business')->where('state', 'asked')->sole();
        $this->post(route('panel.my_leave.withdraw', $mine))->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $mine->refresh()->state);

        LeaveSettings::save($business->refresh(), ['self_request' => 0]);
        $this->post(route('panel.my_leave.store'), ['kind_id' => $casual->id, 'from' => '2026-12-30'])->assertSessionHasErrors('leave');
    }

    public function test_nobody_approves_his_own_but_the_owner(): void
    {
        [$owner, $business] = $this->owner();
        $manager = $this->signInStaff($business, 'manager');
        $membership = \App\Models\Membership::query()->withoutGlobalScope('business')->where('user_id', $manager->id)->sole();
        $rina = $this->employee($business, 'রিনা', ['membership_id' => $membership->id]);
        $casual = $this->kind($business, 'casual');
        $this->asMember($manager, $business);
        $this->assertTrue(Access::allows('hr.leave.manage'));
        $this->write($rina, $casual, '2026-12-23')->assertSessionHasErrors('leave');
        $this->write($rina, $casual, '2026-12-23', data: ['approve_now' => '0'])->assertSessionHasNoErrors();
        $leave = HrLeave::query()->sole();
        $this->get(route('panel.hr_leave.show', $leave))->assertOk()->assertSee('নিজের ছুটি নিজে মঞ্জুর করা যায় না');
        $this->post(route('panel.hr_leave.approve', $leave))->assertSessionHasErrors('leave');
        $this->assertSame('asked', $leave->refresh()->state);

        $this->asMember($owner, $business);
        $me = $this->employee($business, 'মালিক নিজে', ['membership_id' => \App\Models\Membership::query()->withoutGlobalScope('business')->where('business_id', $business->id)->where('user_id', $owner->id)->value('id')]);
        $this->write($me, $casual, '2026-12-24')->assertSessionHasNoErrors();
        $this->assertSame('leave', $this->mark($me, '2026-12-24'));
    }

    public function test_leave_earned_by_work_is_kept_and_put_right_by_hand(): void
    {
        [, $business] = $this->owner();
        $this->rules($business, ['weekly_off' => []]);
        $annual = $this->kind($business, 'annual');
        // As if leave had been opened here a year ago.
        $annual->forceFill(['created_at' => '2025-06-01 00:00:00'])->saveQuietly();
        $karim = $this->employee($business, data: ['joined_on' => '2025-01-01']);
        $rows = [];
        // 40 days of work and two half ones in 2025 (41 = 2 days), 37 in 2026 (2 days).
        foreach ([['2025-08-01', 40, 'present'], ['2025-10-01', 2, 'half'], ['2026-03-01', 37, 'late']] as [$from, $days, $mark]) {
            for ($i = 0; $i < $days; $i++) {
                $rows[] = ['id' => (string) \Illuminate\Support\Str::uuid7(), 'business_id' => $business->id, 'employee_id' => $karim->id, 'day' => \Illuminate\Support\Carbon::parse($from)->addDays($i)->toDateString(), 'mark' => $mark, 'created_at' => now(), 'updated_at' => now()];
            }
        }
        DB::table('hr_attendances')->insert($rows);
        $b = $this->left($business, $karim, $annual);
        $this->assertSame([4, 4, 0, 8], [$b['given'], $b['carried'], $b['used'], $b['left']]);

        // The most that is kept.
        $annual->forceFill(['carry_most' => 1])->save();
        $this->assertSame([2, 6], [($b = $this->left($business, $karim, $annual))['carried'], $b['left']]);

        // Days from before the software, in halves, with Bangla digits.
        $url = route('panel.hr_leave.balances.adjust', $karim);
        $this->post($url, ['kind_id' => $annual->id, 'way' => 'plus', 'days' => '২.৫', 'reason' => 'পুরনো খাতা থেকে'])->assertSessionHasNoErrors();
        $this->post($url, ['kind_id' => $annual->id, 'way' => 'minus', 'days' => '1', 'reason' => 'ভুল ছিল'])->assertSessionHasNoErrors();
        $this->post($url, ['kind_id' => $annual->id, 'way' => 'plus', 'days' => '1.3', 'reason' => 'ভুল ছিল'])->assertSessionHasErrors('days');
        $this->post($url, ['kind_id' => $annual->id, 'way' => 'plus', 'days' => '1', 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post($url, ['kind_id' => $this->kind($business, 'unpaid')->id, 'way' => 'plus', 'days' => '1', 'reason' => 'ভুল ছিল'])->assertSessionHasErrors('kind');
        $this->assertSame([3, 9], [($b = $this->left($business, $karim, $annual))['adjusted'], $b['left']]);
        $this->get(route('panel.hr_leave.balances.person', $karim))->assertOk()->assertSee('পুরনো খাতা থেকে')->assertSee('৪½');
        $this->get(route('panel.hr_leave.balances'))->assertOk()->assertSee('করিম মিয়া');
        $csv = $this->get(route('panel.hr_leave.balances.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('বার্ষিক ছুটি', $csv);
        $this->assertStringContainsString(',2,1,1.5,0,0,4.5', $csv);
    }

    public function test_leave_after_the_last_day_falls_away(): void
    {
        [, $business] = $this->owner();
        $karim = $this->employee($business);
        [$casual, $sick] = [$this->kind($business, 'casual'), $this->kind($business, 'sick')];
        $this->write($karim, $casual, '2026-12-23', '2026-12-27')->assertSessionHasNoErrors();
        $this->write($karim, $sick, '2026-12-29', data: ['half_part' => 'first'])->assertSessionHasNoErrors();
        $this->write($karim, $casual, '2027-01-05', data: ['approve_now' => '0'])->assertSessionHasNoErrors();
        $this->clockAt('2026-12-24 12:00');
        Employees::move($karim, 'left', '2026-12-24', 'অন্য কাজ পেয়েছেন', (string) $business->owner_id);
        $rows = HrLeave::query()->orderBy('number')->get();
        $this->assertSame([['approved', 4, '2026-12-24'], ['cancelled', 1, '2026-12-29'], ['cancelled', 2, '2027-01-05']], $rows->map(fn ($r) => [$r->state, $r->halves, $r->to_day->toDateString()])->all());
        $this->assertSame(['leave', 'leave', null, null], array_map(fn ($d) => $this->mark($karim, $d), ['2026-12-23', '2026-12-24', '2026-12-26', '2026-12-29']));
    }

    public function test_the_paper_is_private_and_so_is_everything_else(): void
    {
        $disk = Storage::fake('local');
        [$owner, $business] = $this->owner();
        [$salma, $login] = $this->employeeWithLogin($business);
        $sick = $this->kind($business, 'sick');
        $this->post(route('panel.my_leave.store'), ['kind_id' => $sick->id, 'from' => '2026-12-22', 'to' => '2026-12-24', 'reason' => 'জ্বর', 'paper' => $this->picture()])->assertSessionHasNoErrors();
        $leave = HrLeave::query()->withoutGlobalScope('business')->sole();
        $this->assertNotNull($leave->paper_path);
        $this->assertStringNotContainsString('JFIF', (string) SellerStores::disk()->get($leave->paper_path));
        $this->get(route('panel.my_leave.paper', $leave))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // Another employee, a viewer, and another business see nothing of it.
        [, $other] = $this->employeeWithLogin($business, 'রিনা');
        $this->get(route('panel.my_leave.paper', $leave))->assertNotFound();
        $this->post(route('panel.my_leave.withdraw', $leave))->assertNotFound();
        $this->get(route('panel.my_leave.index'))->assertOk()->assertDontSee('জ্বর');
        $this->signInStaff($business, 'viewer');

        foreach (['panel.hr_leave.index', 'panel.hr_leave.calendar', 'panel.hr_leave.balances', 'panel.hr_leave.balances.csv', 'panel.hr_leave.create', 'panel.hr_leave.settings', 'panel.hr_leave_kinds.index'] as $name) {
            $this->get(route($name))->assertForbidden();
        }

        $this->get(route('panel.hr_leave.paper', $leave))->assertForbidden();
        $this->get(route('panel.my_leave.index'))->assertNotFound();
        $this->owner();
        $this->get(route('panel.hr_leave.show', $leave))->assertNotFound();
        $this->get(route('panel.hr_leave.paper', $leave))->assertNotFound();
        $this->get(route('panel.hr_leave.balances.person', $salma))->assertNotFound();
        $this->post(route('panel.hr_leave.approve', $leave))->assertNotFound();
        $theirs = $this->employee(\App\Support\Access\CurrentBusiness::get(), 'হাবিব');
        $this->write($theirs, $sick, '2026-12-23')->assertNotFound();
        $this->assertSame('asked', $leave->refresh()->state);

        $this->asMember($owner, $business);
        $this->get(route('panel.hr_leave.paper', $leave))->assertOk();
        // With the paper there is nothing to tick.
        $this->post(route('panel.hr_leave.approve', $leave))->assertSessionHasNoErrors();

        // The owner's rules are the owner's.
        $this->put(route('panel.hr_leave.settings.save'), ['over' => 'refuse', 'unnamed_paid' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(['self_request' => 0, 'over' => 'refuse', 'unnamed_paid' => 0], LeaveSettings::of($business->refresh()));
        $this->signInStaff($business, 'manager');
        $this->get(route('panel.hr_leave.index'))->assertOk();
        $this->put(route('panel.hr_leave.settings.save'), ['over' => 'warn', 'unnamed_paid' => '1'])->assertForbidden();
        $this->get(route('panel.hr_leave_kinds.index'))->assertOk();
        $this->get(route('panel.hr_leave_kinds.create'))->assertForbidden();
    }

    public function test_every_page_is_there_in_english(): void
    {
        [, $business] = $this->owner();
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $owner = \App\Models\Membership::query()->withoutGlobalScope('business')->where('business_id', $business->id)->value('id');
        $karim = $this->employee($business, 'Karim', ['membership_id' => $owner]);
        LeaveKinds::ensure($business);
        $sick = HrLeaveKind::query()->where('name', 'Sick leave')->sole();
        $this->write($karim, $sick, '2026-12-22', '2026-12-26', ['approve_now' => '0', 'reason' => 'Fever'])->assertSessionHasNoErrors();
        $this->write($karim, $sick, '2026-12-28', data: ['half_part' => 'first'])->assertSessionHasNoErrors();
        $this->post(route('panel.hr_leave.balances.adjust', $karim), ['kind_id' => $sick->id, 'way' => 'plus', 'days' => '1.5', 'reason' => 'From the old book'])->assertSessionHasNoErrors();
        [$asked, $approved] = HrLeave::query()->orderBy('number')->get()->all();

        foreach ([route('panel.hr_leave.index'), route('panel.hr_leave.index', ['state' => 'approved']), route('panel.hr_leave.create'), route('panel.hr_leave.show', $asked), route('panel.hr_leave.show', $approved), route('panel.hr_leave.calendar'), route('panel.hr_leave.balances'), route('panel.hr_leave.balances', ['print' => 1]),
            route('panel.hr_leave.balances.person', $karim), route('panel.hr_leave.settings'), route('panel.my_leave.index'), route('panel.hr_leave_kinds.index'), route('panel.hr_leave_kinds.create'), route('panel.hr_leave_kinds.show', $sick), route('panel.hr_leave_kinds.edit', $sick), route('panel.employees.show', $karim), route('panel.hr_attendance.day', [$karim, '2026-12-22'])] as $url) {
            $page = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(>|title="|label="|placeholder="|\s)(hr|hr_leave|hr_leave_kinds|hr_attendance|ui)\.[a-z_]+/', $page, $url);
            $this->assertDoesNotMatchRegularExpression('/[\x{0985}-\x{09B9}]{3,}/u', str_replace($business->name, '', $this->mainOnly($page)), $url);
        }
    }

    private function mainOnly(string $page): string
    {
        return preg_match('/<main\b.*?<\/main>/s', $page, $m) === 1 ? strip_tags($m[0]) : '';
    }
}
