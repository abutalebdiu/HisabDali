<?php

namespace App\Modules\EduPay\Tests;

use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduDays\Support\DayException;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduPay\Models\EduPayLine;
use App\Modules\EduPay\Models\EduPaySlip;
use App\Modules\EduPay\Support\Rates;
use App\Modules\EduPay\Support\Reckon;
use App\Modules\EduPay\Support\Slips;
use App\Modules\EduStudents\Support\Students;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M74.04 What a teacher earned, by the class and by the student. Added by hand (batch 44). */
class ReckonTest extends TestCase
{
    use PaySetup;
    use RefreshDatabase;

    public function test_each_class_held_once_at_the_rate_of_its_day(): void
    {
        [$a, $b, $t] = [$this->batch('Batch A'), $this->batch('Batch B'), $this->teacher()];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->lesson($b, ['sun'], more: ['teacher' => (string) $t->party_id]);
        // Nothing is guessed: no rate, attendance not written (2, 4, 6, 9 and 11 January; Sundays 3 and 10).
        $this->held($a, '2027-01-02');
        $this->assertSame([0, ['no_rate 1', 'not_written 4', 'no_rate 0', 'not_written 2']], [$this->look($t)['sum'], $this->openOf($this->look($t))]);

        $this->rate($t, 500);
        $this->rate($t, 600, from: '2027-01-09');
        $this->rate($t, 700, batch: $b);
        $this->held($a, '2027-01-04');
        $this->held($a, '2027-01-09');
        $this->held($b, '2027-01-03');
        Sessions::write($this->coaching, 'coaching', ['group' => (string) $a->group_id, 'day' => '2027-01-06', 'from' => '17:00', 'state' => 'missed', 'why' => 'teacher', 'late' => true], $this->eduUserId());
        $row = $this->look($t);
        $this->assertSame([500 * 2 + 600 + 700, ['not_written 1', 'not_written 1']], [intdiv($row['sum'], 100), $this->openOf($row)]);
        $this->assertSame([['Batch A', 2, 50000], ['Batch A', 1, 60000], ['Batch B', 1, 70000]], array_map(fn ($l) => [$l['name'], $l['n'], $l['rate_paisa']], $row['lines']));
        // Until a day only.
        $this->assertSame(1700, intdiv($this->look($t, until: '2027-01-08')['sum'], 100));

        $key = (string) Str::uuid();
        $slip = $this->write($t, key: $key);
        $this->assertSame([(string) $slip->id, 1], [(string) $this->write($t, key: $key)->id, EduPaySlip::query()->count()]);
        $this->assertSame([230000, 4], [$slip->total_paisa, $slip->lines()->count()]);
        $this->assertStringStartsWith('ED', (string) $slip->voucher->number);
        // One line of cost for each batch, with its operation.
        $this->assertSame([1600, 700, -2300], [$this->books('5140', null, (string) $a->operation_id), $this->books('5140', null, (string) $b->operation_id), $this->books('2020', (string) $t->party_id)]);
        $this->assertSame([0, 1], [$this->look($t)['sum'], $this->look($t)['slips']]);
        $this->assertSame('nothing', $this->no(fn () => $this->write($t)));

        // What came later goes on a second slip; what is on one is not changed any more.
        $late = $this->held($a, '2027-01-11');
        $this->assertFalse(Reckon::covers((string) $late->id));
        $this->assertSame(60000, $this->write($t)->total_paisa);
        $this->assertTrue(Reckon::covers((string) $late->id));
        $this->assertThrows(fn () => Sessions::undo($late, true), DayException::class);
        $this->assertThrows(fn () => $this->held($a, '2027-01-11', ['session' => (string) $late->id, 'teacher' => null]), DayException::class);

        // Taken back, all of it can be reckoned again.
        Slips::undo($slip, 'ভুল লেখা হয়েছে', $this->eduUserId());
        $this->assertSame([230000, 60000], [$this->look($t)['sum'], (int) -$this->books('2020') * 100]);
        $this->assertSame('undone', $this->no(fn () => Slips::undo($slip, 'আবার চাপা হয়েছে', $this->eduUserId())));
        $this->write($t);
        $this->assertSame(5, EduPayLine::query()->whereNull('undone_at')->count());
    }

    public function test_who_really_taught_gets_the_class(): void
    {
        [$a, $one, $two] = [$this->batch(), $this->teacher(), $this->teacher('Teacher Two')];
        $this->lesson($a, more: ['teacher' => (string) $one->party_id]);
        $this->rate($one, 500);
        $this->rate($two, 400);
        $this->held($a, '2027-01-02');
        $this->held($a, '2027-01-04', ['teacher' => (string) $two->party_id]);
        $this->held($a, '2027-01-06', ['teacher' => null]);
        $this->assertSame([50000, 40000], [$this->look($one)['sum'], $this->look($two)['sum']]);
        $this->assertSame(['Batch A' => 1], Reckon::nobody($this->coaching, '2027-01'));
        // Of another centre nothing is seen.
        $this->assertSame([], Reckon::month($this->school, '2027-01'));
    }

    public function test_by_the_student_whoever_was_in_the_batch_that_month(): void
    {
        [$a, $b, $t, $two] = [$this->batch(), $this->batch('Batch B'), $this->teacher(), $this->teacher('Teacher Two')];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->lesson($b, ['sun'], more: ['teacher' => (string) $t->party_id]);
        $this->lesson($a, ['tue'], '08:00', '09:00', ['teacher' => (string) $two->party_id]);
        $this->rate($t, 100, 'student');
        $this->rate($t, 0, 'student', $b);
        $this->rate($two, 50, 'student', $a);
        $one = $this->admit($a->group, 'নমুনা রাফি');
        $this->admit([$a->group, $b->group], 'নমুনা মিতু');
        // Gone during the month: counts as his fee does. Comes after the last day reckoned: not yet.
        Students::leave($one, '2027-01-08', 'other', $this->eduUserId());
        $row = $this->look($t);
        $this->assertSame([20000, [], ['Teacher Two']], [$row['sum'], $row['open'], $row['lines'][0]['shared']]);
        $this->assertSame([10000, ['Teacher One']], [$this->look($two)['sum'], $this->look($two)['lines'][0]['shared']]);
        // A class held in a batch by the student adds nothing.
        $this->held($a, '2027-01-02');
        $this->assertSame(20000, $this->look($t)['sum']);

        $this->write($t);
        $this->assertSame(0, $this->look($t)['sum']);
        $this->admit($a->group, 'নমুনা ঐশী', on: '2027-01-10');
        $second = $this->write($t);
        $this->assertSame([10000, 1], [$second->total_paisa, $second->lines()->sole()->n]);
        // No student is named by the pay.
        $this->assertStringNotContainsString('student_id', json_encode($second->lines()->get()));

        // A class taken in a batch of somebody else is told, not guessed.
        $three = $this->teacher('Teacher Three');
        $this->rate($three, 80, 'student');
        $this->held($a, '2027-01-04', ['teacher' => (string) $three->party_id]);
        $this->assertSame([0, ['stand_in 1']], [$this->look($three)['sum'], $this->openOf($this->look($three))]);
    }

    public function test_no_month_is_paid_both_ways(): void
    {
        [$a, $t] = [$this->batch(), $this->teacher()];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->admit($a->group);
        $general = $this->rate($t, 100, 'student');
        $this->assertSame('month_first', $this->no(fn () => $this->rate($t, 100, 'student', $a, '2027-01-05')));
        $this->assertSame('both_ways', $this->no(fn () => $this->rate($t, 500, 'lesson', $a, '2027-01-05')));
        $this->assertSame('rate_there', $this->no(fn () => $this->rate($t, 500)));
        $this->assertSame('batch', $this->no(fn () => Rates::save($this->coaching, null, ['teacher_id' => (string) $t->id, 'kind' => 'lesson', 'group_id' => (string) Str::uuid(), 'amount_paisa' => 100, 'starts_on' => '2027-01-01'], $this->eduUserId())));
        $this->write($t);
        // Another way from the same day after the month was written: nothing twice, and it is told.
        $this->rate($t, 500, 'lesson', $a);
        $this->held($a, '2027-01-02');
        $this->assertSame([0, ['other_way 1']], [$this->look($t)['sum'], $this->openOf($this->look($t))]);
        // Used rates stay.
        $this->assertSame('rate_used', $this->no(fn () => Rates::save($this->coaching, $general, ['teacher_id' => (string) $t->id, 'kind' => 'student', 'amount_paisa' => 20000, 'starts_on' => '2027-01-01'], $this->eduUserId())));
        $this->assertSame('rate_used', $this->no(fn () => Rates::delete($this->coaching, $general)));
        // February counts the new way.
        Carbon::setTestNow(Carbon::parse('2027-02-02 11:00', 'Asia/Dhaka')->utc());
        $this->held($a, '2027-02-01');
        $this->assertSame(50000, $this->look($t, '2027-02')['sum']);
    }

    public function test_added_and_taken_off_by_hand_and_the_batches_add_up(): void
    {
        [$a, $b, $t] = [$this->batch(), $this->batch('Batch B'), $this->teacher()];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->lesson($b, ['sun'], more: ['teacher' => (string) $t->party_id]);
        $this->rate($t, 100);
        foreach (['2027-01-02', '2027-01-04'] as $day) {
            $this->held($a, $day);
        }
        $this->held($b, '2027-01-03');
        $this->assertSame('why', $this->no(fn () => $this->write($t, ['more' => 5000])));
        $this->assertSame('less_too_much', $this->no(fn () => $this->write($t, ['less' => 30000, 'less_why' => 'agreed'])));
        $slip = $this->write($t, ['more' => 5000, 'more_why' => 'festival', 'less' => 15001, 'less_why' => 'agreed']);
        $sums = $slip->voucher->lines()->where('side', 'debit')->pluck('amount_paisa', 'operation_id');
        // 100.01 off the two batches by their share (2 : 1).
        $this->assertSame([19999, 13333, 6666], [$slip->total_paisa, $sums[(string) $a->operation_id], $sums[(string) $b->operation_id]]);
        Slips::undo($slip, 'আবার লিখতে হবে', $this->eduUserId());
        $slip = $this->write($t, ['more' => 5000, 'more_why' => 'festival']);
        $this->assertSame([35000, 5000], [$slip->total_paisa, (int) $slip->voucher->lines()->where('side', 'debit')->whereNull('operation_id')->value('amount_paisa')]);
        // A sum by hand alone, nothing else being there.
        $this->assertSame(2000, $this->write($t, ['more' => 2000, 'more_why' => 'travel'])->total_paisa);
    }

    public function test_what_changed_meanwhile_and_months_that_cannot_be_written(): void
    {
        [$a, $t] = [$this->batch(), $this->teacher()];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->rate($t, 500);
        $this->held($a, '2027-01-02');
        $seen = $this->look($t)['seen'];
        $this->held($a, '2027-01-04');
        $this->assertSame('changed', $this->no(fn () => $this->write($t, ['seen' => $seen])));
        $this->assertSame('month_ahead', $this->no(fn () => $this->write($t, month: '2027-02')));
        $this->assertSame('month_old', $this->no(fn () => $this->write($t, month: '2023-02')));
        $this->assertSame('teacher', $this->no(fn () => Slips::write($this->coaching, '2027-01', [(string) Str::uuid() => ['seen' => '0-0']], ['day' => '2027-01-12', 'key' => (string) Str::uuid()], $this->eduUserId())));
        // The day off and the lesson later today are not waited for.
        Lessons::closeDay($this->coaching, '2027-01-06', 'Eid', $this->eduUserId());
        $this->lesson($a, ['tue'], '15:00', '16:00', ['teacher' => (string) $t->party_id]);
        $this->assertSame(['not_written 3'], $this->openOf($this->look($t)), '5, 9 and 11 January');
    }
}
