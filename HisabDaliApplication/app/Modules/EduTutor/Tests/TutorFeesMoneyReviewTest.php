<?php

namespace App\Modules\EduTutor\Tests;

use App\Modules\EduFees\Models\EduCharge;
use App\Modules\EduFees\Models\EduReceipt;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\MonthRun;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduTutor\Support\FeeDesk;
use App\Modules\EduTutor\Support\Tuitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M75.02 Review of the money: own sums, parts of a month, pauses and new fees one after the other. Added by hand (batch 44). */
class TutorFeesMoneyReviewTest extends TestCase
{
    use RefreshDatabase, TutorSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTutor();
    }

    private function me(): string
    {
        return (string) $this->owner->getKey();
    }

    private function take(EduStudent $s, string $month, int $paisa): EduReceipt
    {
        $row = collect(Charges::state($this->tutor, 'tutor', [(string) $s->getKey()])[(string) $s->getKey()]['rows'])->firstWhere('month', $month.'-01');

        return Receipts::take($this->tutor, 'tutor', $s->party, [$row['id'] => $paisa], ['account_id' => $this->cash(), 'day' => Charges::today(), 'key' => (string) Str::uuid()], $this->me());
    }

    public function test_a_pause_that_is_taken_back_leaves_the_part_of_the_first_month_as_it_was(): void
    {
        $place = $this->place(['first_sum' => 90000]);
        Tuitions::addStudent($place, ['fee' => null, 'first_month' => '2027-02-01'] + $this->person('নমুনা মিতু'), $this->me());
        $this->assertSame([['2027-01' => 900], []], [$this->asked($this->student()), $this->asked($this->student(2))]);
        Tuitions::pause($place, '2027-01-01', $this->me());
        $this->assertSame([], $this->asked($this->student()));
        Tuitions::pause($place, '2027-01-01', $this->me());
        Tuitions::pauseBack($place, '2027-01-01', $this->me());
        // A part of the month was agreed, and the other pays from February on.
        $this->assertSame([['2027-01' => 900], []], [$this->asked($this->student()), $this->asked($this->student(2))]);
    }

    public function test_an_own_sum_of_one_month_only_is_no_part_of_a_month(): void
    {
        $place = $this->place();
        $two = Tuitions::addStudent($place, ['fee' => 150000] + $this->person('নমুনা মিতু'), $this->me());
        $own = fn (?int $paisa) => [(string) $two->getKey() => $paisa];
        // From February 1,800; January stays 1,500, also after a pause that was a mistake.
        Tuitions::fee($place, 200000, '2027-02-01', $own(180000), $this->me());
        $this->assertSame(['2027-01' => 1500], $this->asked($two));
        Tuitions::pause($place, '2027-01-01', $this->me());
        Tuitions::pauseBack($place, '2027-01-01', $this->me());
        $this->assertSame(['2027-01' => 1500], $this->asked($two));
        // On second thoughts as the place, and from January on.
        Tuitions::fee($place, 200000, '2027-01-01', $own(null), $this->me());
        $this->assertSame(['2027-01' => 2000], $this->asked($two));
        Tuitions::fee($place, 200000, '2027-01-01', $own(170000), $this->me());
        $this->assertSame(['2027-01' => 1700], $this->asked($two));
        $this->clock('2027-02-01 03:00');
        MonthRun::run();
        $this->assertSame(['2027-01' => 1700, '2027-02' => 1700], $this->asked($two));
    }

    public function test_paid_after_or_ahead_at_the_borders_of_months(): void
    {
        $this->clock('2027-12-30 11:00');
        $day = ['on' => '2027-12-02', 'first_month' => '2027-12-01', 'due_day' => 28];
        $after = $this->place($day + ['pays' => 'after']);
        $ahead = $this->place($day + ['pays' => 'ahead', 'place' => 'দুই', 'name' => 'নমুনা দুই', 'weekdays' => ['tue']]);
        $due = fn ($place) => EduCharge::query()->withoutGlobalScope('business')->where('group_id', $place->group_id)->whereNull('voided_at')->orderBy('month')->get()->map(fn (EduCharge $c) => $c->due_on->toDateString())->all();
        foreach (['2028-01-01', '2028-02-01'] as $m) {
            $this->clock($m.' 03:00');
            MonthRun::run();
        }
        $this->assertSame([['2028-01-28', '2028-02-28', '2028-03-28'], ['2027-12-28', '2028-01-28', '2028-02-28']], [$due($after), $due($ahead)]);
        Tuitions::change($after, ['place' => $after->name(), 'due_day' => 1, 'pays' => 'ahead', 'remind' => false]);
        $this->assertSame(['2028-01-28', '2028-02-28', '2028-02-01'], $due($after));
        // Two children of one guardian at one place, a month in parts, a receipt taken back: what is owed is the asked less what stands in the books.
        $first = $this->student();
        $second = Tuitions::addStudent($after->fresh(), ['fee' => 150000, 'name' => 'নমুনা মিতু', 'party_id' => (string) $first->party_id, 'first_month' => '2028-02-01', 'on' => '2028-02-01'] + $this->person(), $this->me());
        $r = $this->take($first, '2027-12', 50000);
        $this->take($second, '2028-02', 150000);
        $row = fn () => FeeDesk::rows($this->tutor)->firstWhere(fn (object $x) => (string) $x->party->getKey() === (string) $first->party_id);
        $this->clock('2028-02-28 12:00');
        $this->assertSame(200000 - 50000 + 200000 + 200000, $row()->sum);
        Receipts::undo($r, 'wrong guardian', $this->me());
        $this->assertSame(600000, $row()->sum);
        $books = (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->tutor->getKey())->where('a.account_type', 'income')->selectRaw('sum(l.credit - l.debit) as n')->value('n');
        $this->assertSame(150000, $books);
    }

    public function test_months_ahead_a_pause_and_a_new_fee(): void
    {
        $place = $this->place(['pays' => 'ahead']);
        $s = $this->student();
        $sums = Receipts::spread($this->tutor, 'tutor', $s->party, 600000, 2);
        Receipts::take($this->tutor, 'tutor', $s->party, $sums, ['account_id' => $this->cash(), 'day' => Charges::today(), 'key' => (string) Str::uuid(), 'ahead' => 2], $this->me());
        $this->assertSame(['2027-01' => 2000, '2027-02' => 2000, '2027-03' => 2000], $this->asked($s));
        // Paid months keep their sum; the first one after them has the new fee.
        Tuitions::fee($place, 250000, '2027-02-01', [], $this->me());

        foreach (['2027-02-01', '2027-03-01', '2027-04-01'] as $m) {
            $this->clock($m.' 03:00');
            MonthRun::run();
        }

        $this->assertSame(['2027-01' => 2000, '2027-02' => 2000, '2027-03' => 2000, '2027-04' => 2500], $this->asked($s));
        $this->assertSame(250000, Charges::state($this->tutor, 'tutor')[(string) $s->getKey()]['owed']);
    }

    public function test_a_place_that_ends_and_goes_on_months_later_asks_no_month_between(): void
    {
        $place = $this->place(['fee' => 200000]);
        $two = Tuitions::addStudent($place, ['fee' => 150000] + $this->person('নমুনা মিতু'), $this->me());
        Tuitions::end($place->fresh(), '2027-01-12', $this->me());

        foreach (['2027-02-01', '2027-03-01'] as $m) {
            $this->clock($m.' 03:00');
            MonthRun::run();
        }

        $this->clock('2027-03-05 11:00');
        Tuitions::goOn($place->fresh(), $this->me());
        $this->assertSame([['2027-01' => 2000, '2027-03' => 2000], ['2027-01' => 1500, '2027-03' => 1500]], [$this->asked($this->student()), $this->asked($two)]);
    }
}
