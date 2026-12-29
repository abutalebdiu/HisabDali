<?php

namespace App\Modules\EduBatches\Tests;

use App\Models\Schedule;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\Operations\Support\ScheduleRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M74.01 Times of lessons: worked out and never stored, another time from a day on, a day off, a day moved, the same room or teacher at once. Added by hand (batch 43). */
class LessonsTest extends TestCase
{
    use BatchSetup;
    use RefreshDatabase;

    public function test_the_days_are_worked_out_and_nothing_is_written_for_them(): void
    {
        $a = $this->batch();
        $b = $this->batch('Batch B');
        $s = $this->lesson($a);
        $this->lesson($b, ['sat', 'fri'], '09:00', '10:30', ['ends_on' => '2027-01-09']);

        $this->assertSame(['09:00 Batch B', '17:00 Batch A'], $this->dayList('2027-01-09'));
        $this->assertSame(['17:00 Batch A'], $this->dayList('2027-01-16'));
        $this->assertSame([], $this->dayList('2027-01-12'));
        $this->assertSame([], $this->dayList('2027-01-01'));
        $this->assertSame(0, DB::table('schedule_occurrences')->count());
        // The same days as the rule of M41 gives.
        $mine = array_keys(array_filter(Lessons::between($this->coaching, '2027-01-01', '2027-03-31', $a), fn ($l) => $l->isNotEmpty()));
        $this->assertSame(ScheduleRules::dates((array) $s->rule, '2027-01-02', null, '2027-01-01', '2027-03-31'), $mine);
        // The job of M41 leaves them alone, and so does the other house.
        \App\Modules\Operations\Support\ScheduleEngine::generate($s);
        $this->assertSame(0, DB::table('schedule_occurrences')->count());
        $this->assertTrue(Lessons::on($this->school, '2027-01-09')->isEmpty());
    }

    public function test_the_same_form_twice_writes_one_lesson(): void
    {
        $a = $this->batch();
        $this->assertSame($this->lesson($a)->id, $this->lesson($a)->id);
        $this->assertSame(1, Lessons::query($this->coaching)->count());
    }

    public function test_one_batch_twice_at_a_time_is_refused_even_after_a_yes(): void
    {
        $a = $this->batch();
        $this->lesson($a);
        $this->assertSame('batch_twice', $this->refusal(fn () => $this->lesson($a, ['wed'], '18:00', '19:00', same: true)));
        // One after the other, on another day or before the other begins is fine.
        $this->lesson($a, ['wed'], '18:30', '19:30');
        $this->lesson($a, ['thu'], '17:00', '18:30');
        $this->assertSame(['17:00 Batch A', '18:30 Batch A'], $this->dayList('2027-01-13'));
    }

    public function test_the_same_room_or_teacher_is_said_and_saved_after_a_yes(): void
    {
        [$a, $b, $t] = [$this->batch(), $this->batch('Batch B'), $this->teacher()];
        $this->lesson($a, more: ['room' => 'রুম ১', 'teacher' => $t->party_id]);

        // "Room 1", "রুম ১" and "1" are one room.
        $this->assertSame('clash', $this->refusal(fn () => $this->lesson($b, ['mon'], '18:00', '19:00', ['room' => '1'])));
        $this->assertSame('clash', $this->refusal(fn () => $this->lesson($b, ['mon'], '18:00', '19:00', ['room' => '2', 'teacher' => $t->party_id])));
        $this->assertNull($this->refusal(fn () => $this->lesson($b, ['mon'], '18:00', '19:00', ['room' => '2'])));
        $this->lesson($b, ['wed'], '18:00', '19:00', ['room' => '1', 'teacher' => $t->party_id], true);
        $this->assertSame(['17:00 Batch A', '18:00 Batch B'], $this->dayList('2027-01-13'));
        // Over before the other begins: nothing to say.
        $this->lesson($this->batch('Batch C'), ['sat'], '17:00', '18:00', ['room' => '3']);
        $this->assertNull($this->refusal(fn () => $this->lesson($this->batch('Batch D'), ['sat'], '17:00', '18:00', ['room' => '3', 'starts_on' => '2027-02-06', 'ends_on' => '2027-02-06'], true)));
    }

    public function test_another_time_from_a_day_on_ends_the_old_one(): void
    {
        $a = $this->batch();
        $s = $this->lesson($a);
        Lessons::off($s, '2027-01-18', 'Holiday');
        Lessons::off($s, '2027-01-13', 'Holiday');
        $new = Lessons::change($s, ['weekdays' => ['sun', 'mon'], 'from' => '16:00', 'until' => '17:00', 'room' => '2', 'teacher' => null, 'starts_on' => '2027-01-16', 'ends_on' => null], null);
        // The form again.
        $this->assertSame($new->id, Lessons::change($s, ['weekdays' => ['sun', 'mon'], 'from' => '16:00', 'until' => '17:00', 'room' => '2', 'teacher' => null, 'starts_on' => '2027-01-16', 'ends_on' => null], null)->id);

        $this->assertSame('2027-01-15', $s->fresh()->ends_on->toDateString());
        $this->assertSame(['-17:00 Batch A'], $this->dayList('2027-01-13'));
        $this->assertSame([], $this->dayList('2027-01-16'));
        $this->assertSame(['16:00 Batch A'], $this->dayList('2027-01-17'));
        // The holiday of the 18th stands for the new time too.
        $this->assertSame(['-16:00 Batch A'], $this->dayList('2027-01-18'));

        // Before its first day: the old one never was.
        $again = Lessons::change($new, ['weekdays' => ['sun'], 'from' => '15:00', 'until' => '16:00', 'starts_on' => '2027-01-16'], null);
        $this->assertSame(Schedule::CANCELLED, $new->fresh()->status);
        $this->assertSame(['15:00 Batch A'], $this->dayList('2027-01-17'));
        Lessons::stop($again, '2027-01-17');
        $this->assertSame([], $this->dayList('2027-01-24'));
        $this->assertSame('over', $this->refusal(fn () => Lessons::stop($again, '2027-01-24')));
    }

    public function test_one_day_off_one_day_moved_and_the_whole_centre_closed(): void
    {
        [$a, $b] = [$this->batch(), $this->batch('Batch B')];
        $s = $this->lesson($a, more: ['room' => '1']);
        $this->lesson($b, ['thu'], '17:00', '18:00', ['room' => '2']);

        $this->assertSame('not_a_day', $this->refusal(fn () => Lessons::off($s, '2027-01-14', 'Holiday')));
        $this->assertSame('why', $this->refusal(fn () => Lessons::off($s, '2027-01-13', ' ')));
        Lessons::off($s, '2027-01-13', 'Holiday');
        $this->assertSame(['-17:00 Batch A'], $this->dayList('2027-01-13'));
        Lessons::offBack($s->fresh(), '2027-01-13');
        $this->assertSame(['17:00 Batch A'], $this->dayList('2027-01-13'));
        $this->assertArrayNotHasKey('off', Lessons::more($s->fresh()));

        $to = fn (string $room, string $day = '2027-01-14') => ['day' => $day, 'from' => '17:30', 'until' => '18:30', 'room' => $room];
        $this->assertSame('clash', $this->refusal(fn () => Lessons::off($s, '2027-01-13', 'Holiday', $to('2'))));
        $this->assertSame('batch_twice', $this->refusal(fn () => Lessons::off($s, '2027-01-13', 'Holiday', $to('2', '2027-01-16'), true)));
        Lessons::off($s, '2027-01-13', 'Holiday', $to('1'));
        $this->assertSame(['17:00 Batch B', '17:30 Batch A'], $this->dayList('2027-01-14'));
        $moved = Lessons::on($this->coaching, '2027-01-14')->last();
        $this->assertSame(['2027-01-13', '1', false], [$moved->moved_from, $moved->room, $moved->off]);
        $this->assertSame('2027-01-14', Lessons::on($this->coaching, '2027-01-13')->first()->moved_to['day']);
        // A new weekly time in the room of the moved lesson is pointed out.
        $this->assertSame('clash', $this->refusal(fn () => $this->lesson($this->batch('Batch C'), ['thu'], '18:00', '19:00', ['room' => '1'])));

        Lessons::closeDay($this->coaching, '2027-01-14', 'Victory of the team', null);
        Lessons::closeDay($this->coaching, '2027-01-14', 'Public holiday', null);
        $this->assertSame(['-17:00 Batch B', '-17:30 Batch A'], $this->dayList('2027-01-14'));
        $this->assertSame('Public holiday', Lessons::on($this->coaching, '2027-01-14')->first()->why);
        Lessons::openDay($this->coaching, '2027-01-14');
        $this->assertSame(['17:00 Batch B', '17:30 Batch A'], $this->dayList('2027-01-14'));
    }

    public function test_wrong_times_are_refused(): void
    {
        $a = $this->batch(more: ['starts_on' => '2027-01-10']);
        $this->assertSame('before_batch', $this->refusal(fn () => $this->lesson($a)));
        $late = ['starts_on' => '2027-01-10'];
        $this->assertSame('times', $this->refusal(fn () => $this->lesson($a, ['sat'], '18:00', '17:00', $late)));
        $this->assertSame('weekdays', $this->refusal(fn () => $this->lesson($a, [], more: $late)));
        $this->assertSame('no_day', $this->refusal(fn () => $this->lesson($a, ['sat'], more: ['ends_on' => '2027-01-12'] + $late)));
        $this->assertSame('teacher', $this->refusal(fn () => $this->lesson($a, more: ['teacher' => $this->guardian()->id] + $late)));
    }

    public function test_the_words_of_a_time(): void
    {
        $s = $this->lesson($this->batch(), more: ['room' => '1']);
        $this->assertSame('শনি, সোম, বুধ · বিকাল ৫:০০ থেকে সন্ধ্যা ৬:৩০ · রুম ১', Lessons::text($s));
        app()->setLocale('en');
        $this->assertSame('Sat, Mon, Wed · 5:00 PM to 6:30 PM · Room 1', Lessons::text($s));
    }
}
