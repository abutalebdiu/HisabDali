<?php

namespace App\Modules\EduDays\Tests;

use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduDays\Models\EduPresence;
use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduDays\Support\Attendance;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduPay\Support\Rates;
use App\Modules\EduPay\Support\Reckon;
use App\Modules\EduPay\Support\Slips;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Ledger\Support\BusinessBooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M74.03 What was held, who came, what is refused and what the others read. Added by hand (batch 44). */
class SessionsTest extends TestCase
{
    use DaySetup;
    use RefreshDatabase;

    public function test_a_lesson_is_written_once_and_put_right_with_its_id(): void
    {
        $batch = $this->batch();
        [$one, $two] = [$this->teacher('Teacher One'), $this->teacher('Teacher Two')];
        $this->lesson($batch, more: ['teacher' => (string) $one->party_id]);
        [$a, $b, $c] = [$this->admit($batch->group, 'Sample A', 1), $this->admit($batch->group, 'Sample B', 2), $this->admit($batch->group, 'Sample C', 3, on: '2027-01-12')];
        $key = (string) Str::uuid();
        $data = ['form_key' => $key, 'presences' => [(string) $b->id => 'absent', (string) $c->id => 'absent', (string) Str::uuid() => 'absent']];
        $s = $this->writeDay($batch, '2027-01-11', $data);
        // The teacher and the end come out of the timetable; who is not named came; who joined later is not in it.
        $this->assertSame([(string) $one->party_id, '18:30', 90, false], [(string) $s->party_id, $s->until_time, $s->minutes(), $s->extra]);
        $this->assertEquals([(string) $a->id => 'present', (string) $b->id => 'absent'], $s->presences()->pluck('state', 'student_id')->all());
        // The same form twice does it once; another form does not run over it.
        $this->assertTrue($this->writeDay($batch, '2027-01-11', $data)->is($s));
        $this->assertSame('there', $this->refusedDay(fn () => $this->writeDay($batch, '2027-01-11', ['presences' => []])));
        $s = $this->writeDay($batch, '2027-01-11', ['session' => (string) $s->id, 'teacher' => (string) $two->party_id, 'presences' => [(string) $b->id => 'told']]);
        $this->assertSame([1, (string) $two->party_id, 'told'], [EduSession::query()->count(), (string) $s->party_id, $s->presences()->where('student_id', $b->id)->value('state')]);
        // Not held after all: nobody was there, nobody taught.
        $s = $this->writeDay($batch, '2027-01-11', ['session' => (string) $s->id, 'state' => 'missed', 'why' => 'holiday']);
        $this->assertSame([0, null, null, 'holiday'], [$s->presences()->count(), $s->party_id, $s->taken_at, $s->why]);
        // No name in the log of changes.
        $this->assertSame(3, DB::table('audit_logs')->where('event', 'like', 'education.coaching.lesson.%')->count());
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'education.coaching.lesson.%')->whereRaw("(coalesce(summary, '') || coalesce(meta::text, '') || coalesce(changes::text, '')) ~ 'Sample|Teacher'")->count());
        Sessions::undo($s);
        $this->assertSame(0, EduSession::query()->count());
    }

    public function test_what_is_refused(): void
    {
        $batch = $this->batch();
        $time = $this->lesson($batch);
        $this->assertSame('ahead', $this->refusedDay(fn () => $this->writeDay($batch, '2027-01-13')));
        $this->assertSame('no_lesson', $this->refusedDay(fn () => $this->writeDay($batch, '2027-01-12')));
        $this->assertSame('no_lesson', $this->refusedDay(fn () => $this->writeDay($batch, '2027-01-11', ['from' => '16:00'])));
        $this->assertSame('why', $this->refusedDay(fn () => $this->writeDay($batch, '2027-01-11', ['state' => 'missed'])));
        $this->assertSame('why', $this->refusedDay(fn () => $this->writeDay($batch, '2027-01-11', ['state' => 'missed', 'why' => 'fever'])));
        $this->assertSame('teacher', $this->refusedDay(fn () => $this->writeDay($batch, '2027-01-11', ['teacher' => (string) $this->guardian()->getKey()])));
        $this->assertSame('times', $this->refusedDay(fn () => $this->writeDay($batch, '2027-01-12', ['extra' => true, 'from' => ''])));
        $this->assertSame('times', $this->refusedDay(fn () => $this->writeDay($batch, '2027-01-12', ['extra' => true, 'until' => '16:00'])));
        Lessons::off($time, '2027-01-11', 'Hall is painted');
        $this->assertSame('off', $this->refusedDay(fn () => $this->writeDay($batch, '2027-01-11')));
        $this->assertTrue($this->writeDay($batch, '2027-01-11', ['extra' => true, 'until' => '18:00'])->extra);
        // Seven days back; then only who runs the batches.
        $this->clock('2027-01-20 11:00');
        $this->assertSame('old', $this->refusedDay(fn () => $this->writeDay($batch, '2027-01-09')));
        $old = $this->writeDay($batch, '2027-01-09', ['late' => true]);
        $this->assertSame('old', $this->refusedDay(fn () => Sessions::undo($old)));
        $this->assertSame('before', $this->refusedDay(fn () => $this->writeDay($batch, '2027-01-01', ['late' => true, 'extra' => true, 'until' => '18:00'])));
        Batches::finish($batch, '2027-01-18', true);
        $this->assertSame('after', $this->refusedDay(fn () => $this->writeDay($batch, '2027-01-20', ['extra' => true, 'until' => '18:00'])));
        $this->assertTrue($this->writeDay($batch, '2027-01-18')->isHeld());
    }

    public function test_the_day_the_month_and_what_was_taught(): void
    {
        [$a, $b] = [$this->batch('Batch A'), $this->batch('Batch B')];
        [$one, $two] = [$this->teacher('Teacher One'), $this->teacher('Teacher Two')];
        $time = $this->lesson($a, more: ['teacher' => (string) $one->party_id]);
        $this->lesson($b, from: '19:00', until: '20:00', more: ['teacher' => (string) $two->party_id]);
        // Moved from Saturday the 9th to Sunday the 10th.
        Lessons::off($time, '2027-01-09', 'Match', ['day' => '2027-01-10', 'from' => '10:00', 'until' => '11:00']);
        $this->writeDay($a, '2027-01-06', ['teacher' => (string) $two->party_id]);
        $this->writeDay($a, '2027-01-10', ['from' => '10:00']);
        $this->writeDay($a, '2027-01-11', ['state' => 'missed', 'why' => 'teacher']);
        $this->writeDay($a, '2027-01-12', ['from' => '08:00', 'until' => '09:45', 'extra' => true]);
        $this->writeDay($b, '2027-01-06', ['from' => '19:00']);
        $day = Sessions::on($this->coaching, 'coaching', '2027-01-06');
        $this->assertSame([['Batch A', 'held', 'Teacher Two'], ['Batch B', 'held', 'Teacher Two']], $day->map(fn ($l) => [$l->group->label(), $l->session?->state, $l->teacher?->name])->all());
        $this->assertSame([[true, false]], Sessions::on($this->coaching, 'coaching', '2027-01-09')->where('group.id', $a->group_id)->map(fn ($l) => [$l->off, $l->session !== null])->values()->all());
        $this->assertSame([false, '08:00'], [Sessions::on($this->coaching, 'coaching', '2027-01-12')[0]->planned, Sessions::on($this->coaching, 'coaching', '2027-01-12')[0]->from]);

        // January: 13 lessons on Saturday, Monday and Wednesday from the 2nd, one of them moved; four said so far, 2nd and 4th still open.
        $this->assertSame(['planned' => 13, 'held' => 3, 'missed' => 1, 'extra' => 1, 'open' => 2], Sessions::month($a, '2027-01'));
        $taught = Sessions::taught($this->coaching, 'coaching', '2027-01-01', '2027-01-31');
        $this->assertSame([['2027-01-06', 90], ['2027-01-06', 60], ['2027-01-10', 60], ['2027-01-12', 105]], $taught->map(fn ($r) => [$r->day, $r->minutes])->all());
        $this->assertSame([(string) $a->operation_id, 'held'], [$taught[0]->operation_id, $taught[0]->state]);
        $this->assertCount(2, Sessions::taught($this->coaching, 'coaching', '2027-01-01', '2027-01-31', (string) $two->party_id));
        $this->assertCount(0, Sessions::taught($this->school, 'coaching', '2027-01-01', '2027-01-31'));
    }

    public function test_the_sheet_and_who_does_not_come_for_days(): void
    {
        $batch = $this->batch();
        $this->lesson($batch);
        [$a, $b, $c] = [$this->admit($batch->group, 'Sample A', 2), $this->admit($batch->group, 'Sample B', 1), $this->admit($batch->group, 'Sample C', on: '2027-01-09')];
        $mark = fn (string $day, array $states) => $this->writeDay($batch, $day, ['late' => true, 'presences' => $states]);
        $mark('2027-01-02', [(string) $a->id => 'late', (string) $b->id => 'absent']);
        $mark('2027-01-04', [(string) $a->id => 'told', (string) $b->id => 'absent']);
        $this->assertCount(0, Attendance::missing($this->coaching, 'coaching'));
        $mark('2027-01-06', [(string) $b->id => 'told']);
        $mark('2027-01-09', [(string) $b->id => 'absent', (string) $c->id => 'absent']);
        $sheet = Attendance::sheet($batch, '2027-01', true);
        $this->assertSame([['Sample B', 0, 3, 1, 0], ['Sample A', 3, 0, 1, 75], ['Sample C', 0, 1, 0, 0]], array_map(fn ($r) => [$r->who, $r->came, $r->absent, $r->told, $r->percent], $sheet['rows']));
        $this->assertStringNotContainsString('Sample', json_encode(array_column(Attendance::sheet($batch, '2027-01', false)['rows'], 'who')));
        $missing = Attendance::missing($this->coaching, 'coaching');
        $this->assertSame([[(string) $b->id, 3, '2027-01-09']], $missing->map(fn ($m) => [(string) $m->student->id, $m->days, $m->last])->all());
        $this->assertSame(['all' => 4, 'came' => 3, 'late' => 1], array_diff_key(Attendance::of($a), ['days' => 1]));
        // He came: off the list.
        $mark('2027-01-11', []);
        $this->assertCount(0, Attendance::missing($this->coaching, 'coaching'));
    }

    public function test_consent_taken_back_and_a_name_taken_off_take_the_presences_along(): void
    {
        $batch = $this->batch();
        $this->lesson($batch);
        [$a, $b] = [$this->admit($batch->group, 'Sample A'), $this->admit($batch->group, 'Sample B')];
        $s = $this->writeDay($batch, '2027-01-11', ['presences' => []]);
        $this->assertSame(2, EduPresence::query()->count());
        Students::refuse($a, 'data', 'phone', '2027-01-12', $this->eduUserId());
        $this->assertSame([(string) $b->id], EduPresence::query()->pluck('student_id')->map(strval(...))->all());
        // Written again for that day he is not in it any more.
        $this->writeDay($batch, '2027-01-11', ['session' => (string) $s->id, 'presences' => []]);
        $this->assertSame(1, EduPresence::query()->count());
        Students::leave($b, '2027-01-12', 'other', $this->eduUserId());
        Students::wipe($b, 'asked');
        $this->assertSame([0, 1], [EduPresence::query()->count(), EduSession::query()->count()]);
        // The account of the owner goes.
        $this->coaching->forceFill(['status' => 'closed'])->save();
        Sessions::forget($this->eduUserId());
        $this->assertSame(1, DB::table('edu_sessions')->whereNull('party_id')->count());
    }

    public function test_a_lesson_in_the_pay_of_a_teacher_stays_as_it_is(): void
    {
        BusinessBooks::setUp($this->coaching);
        $batch = $this->batch();
        $sir = $this->teacher();
        $this->lesson($batch, more: ['teacher' => (string) $sir->party_id]);
        $s = $this->writeDay($batch, '2027-01-11', ['presences' => []]);
        Rates::save($this->coaching, null, ['teacher_id' => (string) $sir->id, 'kind' => 'lesson', 'amount_paisa' => 50000, 'starts_on' => '2027-01-01'], $this->eduUserId());
        $seen = Reckon::of($this->coaching, $sir, '2027-01')['seen'];
        Slips::write($this->coaching, '2027-01', [(string) $sir->id => ['seen' => $seen]], ['day' => '2027-01-12', 'key' => (string) Str::uuid()], $this->eduUserId());
        $this->assertSame('paid', $this->refusedDay(fn () => Sessions::undo($s, true)));
        $this->assertSame('paid', $this->refusedDay(fn () => $this->writeDay($batch, '2027-01-11', ['session' => (string) $s->id, 'state' => 'missed', 'why' => 'other'])));
        $this->get(route('panel.coaching_days.lesson', ['group' => $batch->group_id, 'day' => '2027-01-11', 'from' => '17:00']))->assertOk()->assertSee(__('edu_days.paid'))->assertDontSee('name="presences', false);
    }
}
