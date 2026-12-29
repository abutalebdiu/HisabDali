<?php

namespace App\Modules\EduTutor\Tests;

use App\Models\AuditLog;
use App\Models\Operation;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Support\BatchException;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduFees\Models\EduCharge;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\Heads;
use App\Modules\EduFees\Support\MonthRun;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduTutor\Support\Tuitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M75.01, M75.02 A place written in one press, fees by place and month, own sums, pauses, the end. Added by hand (batch 44). */
class TuitionsTest extends TestCase
{
    use RefreshDatabase;
    use TutorSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTutor();
    }

    public function test_one_press_writes_place_student_days_and_fee(): void
    {
        $data = $this->person() + ['place' => 'সপ্তম শ্রেণি, গণিত', 'weekdays' => ['sat', 'mon'], 'from' => '17:00', 'until' => '18:30', 'fee' => 200000, 'due_day' => 5, 'pays' => 'after'];
        $place = Tuitions::create($this->tutor, $data, (string) $this->owner->getKey());
        $again = Tuitions::create($this->tutor, $data, (string) $this->owner->getKey());

        $this->assertTrue($place->is($again));
        $this->assertSame([Houses::TUTOR, EduBatch::RUNNING, 5, 'after', true], [Batches::house($place), $place->fresh()->state, $place->fresh()->due_day, $place->fresh()->pays, $place->fresh()->remind]);
        $this->assertSame(Operation::TUITION, $place->operation->operation_type);
        $this->assertSame(['sat', 'mon'], Lessons::weekdays(Lessons::of($place)->sole()));
        $this->assertSame(1, EduStudent::query()->withoutGlobalScope('business')->count());
        $this->assertSame(['2027-01' => 2000], $this->asked($this->student()));
        // Paid when the month is over.
        $this->assertSame('2027-02-05', EduCharge::query()->withoutGlobalScope('business')->sole()->due_on->toDateString());
        // No other house sees it, and no name stands in the change log.
        $this->assertSame(0, Batches::query($this->tutor)->count());
        $this->assertStringNotContainsString('রাফি', (string) json_encode(AuditLog::query()->withoutGlobalScopes()->get(), JSON_UNESCAPED_UNICODE));
    }

    public function test_nothing_is_written_when_one_part_is_refused(): void
    {
        foreach ([['consent' => []], ['from' => '19:00'], ['place' => 'নমুনা রাফি, গণিত'], ['relation' => 'self']] as $wrong) {
            try {
                $this->place($wrong);
                $this->fail('refused');
            } catch (EduException|BatchException) {
                $this->assertSame([0, 0, 0, 0], [DB::table('edu_batches')->count(), DB::table('edu_students')->count(), DB::table('edu_fee_heads')->count(), DB::table('schedules')->count()]);
            }
        }
    }

    public function test_the_same_name_for_two_places_is_refused_beside_its_own_field(): void
    {
        $this->place();

        try {
            $this->place(['name' => 'নমুনা মিতু', 'from' => '08:00', 'until' => '09:00']);
            $this->fail('refused');
        } catch (EduException $e) {
            $this->assertSame(['same_group', 'place', 'tutor_tuitions'], [$e->reason, $e->field, $e->words]);
        }
    }

    public function test_two_places_at_one_time_are_pointed_out(): void
    {
        $this->place();
        $two = ['name' => 'নমুনা মিতু', 'place' => 'নবম শ্রেণি, ইংরেজি', 'weekdays' => ['mon'], 'from' => '18:00', 'until' => '19:00'];

        try {
            $this->place($two);
            $this->fail('asked');
        } catch (BatchException $e) {
            $this->assertTrue($e->ask);
            $this->assertStringContainsString('সপ্তম শ্রেণি, গণিত', $e->userMessage());
        }

        $this->assertSame(EduBatch::RUNNING, $this->place($two + ['busy' => true])->fresh()->state);
        $this->assertCount(2, Lessons::on($this->tutor, '2027-01-18', Houses::TUTOR));
        $this->assertCount(0, Lessons::on($this->tutor, '2027-01-18', Houses::COACHING));
    }

    public function test_first_month_whole_part_or_later(): void
    {
        $this->place(['first_sum' => 120050, 'fee' => 200000]);
        $this->assertSame(1200, $this->asked($this->student())['2027-01']);
        $this->place(['place' => 'দুই', 'name' => 'নমুনা দুই', 'weekdays' => ['tue'], 'first_month' => '2027-02-01']);
        $this->assertSame([], $this->asked($this->student(2)));
        $this->place(['place' => 'তিন', 'name' => 'নমুনা তিন', 'weekdays' => ['thu'], 'first_month' => '2026-12-01', 'on' => '2026-12-01']);
        $this->assertSame(['2026-12' => 2000, '2027-01' => 2000], $this->asked($this->student(3)));
        // The next month comes by itself, whole for all.
        $this->clock('2027-02-01 03:00');
        $this->assertSame(1, MonthRun::run());
        $this->assertSame([2000, 2000, 2000], array_map(fn (int $n) => $this->asked($this->student($n))['2027-02'], [1, 2, 3]));
        $this->assertSame(0, MonthRun::run());
    }

    public function test_no_fee_before_the_first_day(): void
    {
        $far = $this->place(['on' => '2027-03-10', 'first_month' => '2027-02-01', 'first_sum' => 90000]);
        $this->clock('2027-03-01 03:00');
        MonthRun::run();
        $this->assertSame(EduBatch::PLANNED, $far->fresh()->state);
        $this->assertSame(['2027-03' => 900], $this->asked($this->student()));

        try {
            $this->place(['place' => 'দুই', 'name' => 'নমুনা দুই', 'weekdays' => ['tue'], 'on' => '2027-03-01', 'first_month' => '2027-02-01']);
            $this->fail('refused');
        } catch (EduException $e) {
            $this->assertSame(['first_month', 'first_month'], [$e->reason, $e->field]);
        }
    }

    public function test_the_same_form_of_another_student_is_one_student(): void
    {
        $place = $this->place();
        $data = ['fee' => 150000, 'first_sum' => 50000] + $this->person('নমুনা মিতু');
        $this->assertTrue(Tuitions::addStudent($place, $data, (string) $this->owner->getKey())->is(Tuitions::addStudent($place, $data, (string) $this->owner->getKey())));
        $this->assertSame([2, 2], [EduStudent::query()->withoutGlobalScope('business')->count(), DB::table('edu_fee_terms')->count()]);
        $this->assertSame(['2027-01' => 500], $this->asked($this->student(2)));
    }

    public function test_another_student_pays_less_more_or_the_same(): void
    {
        $place = $this->place();
        $user = (string) $this->owner->getKey();
        Tuitions::addStudent($place, ['fee' => 150000] + $this->person('নমুনা মিতু'), $user);
        Tuitions::addStudent($place, ['fee' => 250000] + $this->person('নমুনা সাদ'), $user);
        Tuitions::addStudent($place, ['fee' => null, 'first_month' => '2027-02-01'] + $this->person('নমুনা জয়া'), $user);
        $this->assertSame([['2027-01' => 2000], ['2027-01' => 1500], ['2027-01' => 2500], []], array_map(fn (int $n) => $this->asked($this->student($n)), [1, 2, 3, 4]));

        // At another place the own sum of the first one does not count.
        $second = $this->place(['place' => 'দুই', 'name' => 'নমুনা পাঁচ', 'weekdays' => ['tue'], 'fee' => 100000]);
        \App\Modules\EduStudents\Support\Students::join($this->student(2), (string) $second->group_id, '2027-01-12', null, $user);
        $this->assertSame([100000, 150000], EduCharge::query()->withoutGlobalScope('business')->where('student_id', $this->student(2)->getKey())->whereNull('voided_at')->orderBy('gross_paisa')->pluck('gross_paisa')->all());
        $this->clock('2027-02-01 03:00');
        MonthRun::run();
        $this->assertSame(2000, $this->asked($this->student(4))['2027-02']);
    }

    public function test_a_new_fee_counts_from_a_month_on_and_leaves_what_is_paid(): void
    {
        $place = $this->place(['first_month' => '2026-12-01', 'on' => '2026-12-01']);
        $user = (string) $this->owner->getKey();
        Tuitions::addStudent($place, ['fee' => 150000] + $this->person('নমুনা মিতু'), $user);
        $this->take($this->student(), '2026-12', 200000);
        Tuitions::fee($place, 220000, '2027-01-01', [(string) $this->student(2)->getKey() => null], $user);
        $this->assertSame(['2026-12' => 2000, '2027-01' => 2200], $this->asked($this->student()));
        $this->assertSame(['2027-01' => 2200], $this->asked($this->student(2)));

        // Next month another one; then changed again for this month: the later one gives way.
        Tuitions::fee($place, 300000, '2027-02-01', [], $user);
        $this->assertSame(2200, $this->asked($this->student())['2027-01']);
        Tuitions::fee($place, 250000, '2027-01-01', [(string) $this->student(2)->getKey() => 180000], $user);
        $this->clock('2027-02-01 03:00');
        MonthRun::run();
        $this->assertSame(['2026-12' => 2000, '2027-01' => 2500, '2027-02' => 2500], $this->asked($this->student()));
        $this->assertSame(['2027-01' => 1800, '2027-02' => 1800], $this->asked($this->student(2)));

        // A month that is paid stays, also in part.
        $this->take($this->student(), '2027-02', 50000);
        Tuitions::fee($place, 260000, '2027-02-01', [], $user);
        $this->assertSame(2500, $this->asked($this->student())['2027-02']);
    }

    public function test_a_month_without_lessons(): void
    {
        $place = $this->place();
        $user = (string) $this->owner->getKey();
        Tuitions::pause($place, '2027-01-01', $user);
        $this->assertSame([], $this->asked($this->student()));
        $this->assertSame(['2027-01-01'], Tuitions::paused($place, ['2026-12-01', '2027-01-01', '2027-02-01']));
        Tuitions::pauseBack($place, '2027-01-01', $user);
        $this->assertSame(['2027-01' => 2000], $this->asked($this->student()));
        $this->assertSame([], Tuitions::paused($place, ['2027-01-01']));

        // The month to come, said before it is set.
        Tuitions::pause($place, '2027-02-01', $user);
        $this->clock('2027-02-01 03:00');
        MonthRun::run();
        $this->assertArrayNotHasKey('2027-02', $this->asked($this->student()));

        // A part is paid: the rest is let off, and asked again when it is taken back.
        $this->take($this->student(), '2027-01', 50000);
        Tuitions::pause($place, '2027-01-01', $user);
        $this->assertSame(0, Charges::state($this->tutor, 'tutor')[(string) $this->student()->getKey()]['owed']);
        Tuitions::pauseBack($place, '2027-01-01', $user);
        $this->assertSame(150000, Charges::state($this->tutor, 'tutor')[(string) $this->student()->getKey()]['owed']);
        $this->take($this->student(), '2027-01', 150000);
        $this->expectExceptionObject(Tuitions::no('pause_paid'));
        Tuitions::pause($place, '2027-01-01', $user);
    }

    public function test_the_fee_date_moves_what_is_asked(): void
    {
        $place = $this->place();
        Tuitions::change($place, ['place' => 'সপ্তম, গণিত ও বিজ্ঞান', 'due_day' => 20, 'pays' => 'ahead', 'remind' => false]);
        $this->assertSame('2027-01-20', EduCharge::query()->withoutGlobalScope('business')->sole()->due_on->toDateString());
        $place->refresh();
        $this->assertSame([20, 'ahead', false, 'সপ্তম, গণিত ও বিজ্ঞান'], [$place->due_day, $place->pays, $place->remind, $place->group->fresh()->name]);

        $this->expectException(EduException::class);
        Tuitions::change($place, ['place' => 'রাফি নমুনা রাফি', 'due_day' => 20, 'pays' => 'ahead', 'remind' => false]);
    }

    public function test_a_place_ends_and_goes_on(): void
    {
        $place = $this->place();
        $user = (string) $this->owner->getKey();
        Tuitions::end($place, '2027-01-11', $user);
        $place->refresh();
        $this->assertSame([EduBatch::FINISHED, '2027-01-11'], [$place->state, $place->closed_on->toDateString()]);
        $this->assertSame('2027-01-11', $this->student()->left_on->toDateString());
        // January was taught: it stays asked. February is not.
        $this->clock('2027-02-01 03:00');
        MonthRun::run();
        $this->assertSame(['2027-01' => 2000], $this->asked($this->student()));

        $this->clock('2027-02-02 11:00');
        Tuitions::goOn($place, $user);
        $this->assertNull($this->student()->left_on);
        $this->assertTrue($this->student()->current->contains('group_id', $place->group_id));
        $this->assertSame(EduBatch::RUNNING, $place->fresh()->state);
        $this->assertNull(Lessons::of($place->fresh())->sole()->ends_on);
    }

    public function test_a_place_that_has_not_begun_can_end_too(): void
    {
        $place = $this->place(['on' => '2027-01-20']);
        $this->assertSame(EduBatch::PLANNED, $place->fresh()->state);
        Tuitions::end($place->fresh(), '2027-01-12', (string) $this->owner->getKey());
        $this->assertSame(EduBatch::FINISHED, $place->fresh()->state);
        $this->assertNotNull($this->student()->left_on);
    }

    public function test_the_books_know_the_place_and_no_name(): void
    {
        $place = $this->place();
        $receipt = $this->take($this->student(), '2027-01', 200000);
        $this->assertSame('tutor_fee', $receipt->voucher->voucher_type);
        $lines = $receipt->voucher->lines()->withoutGlobalScope('business')->get();
        $this->assertTrue($lines->contains('operation_id', $place->operation_id));
        $this->assertStringContainsString('মাসিক বেতন', (string) $lines->pluck('description')->implode(' '));
        $this->assertStringNotContainsString('রাফি', (string) json_encode([$receipt->voucher->toArray(), $lines->toArray()], JSON_UNESCAPED_UNICODE));
        $this->assertSame(1, Heads::query($this->tutor, 'tutor')->count());
    }

    private function take(EduStudent $student, string $month, int $paisa): \App\Modules\EduFees\Models\EduReceipt
    {
        $row = collect(Charges::state($this->tutor, 'tutor', [(string) $student->getKey()])[(string) $student->getKey()]['rows'])->firstWhere('month', $month.'-01');

        return Receipts::take($this->tutor, 'tutor', $student->party, [$row['id'] => $paisa], ['account_id' => $this->cash(), 'day' => Charges::today(), 'key' => (string) Str::uuid()], (string) $this->owner->getKey());
    }
}
