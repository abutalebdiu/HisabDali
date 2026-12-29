<?php

namespace App\Modules\EduFees\Tests;

use App\Models\Voucher;
use App\Modules\EduFees\Models\EduCharge;
use App\Modules\EduFees\Models\EduReceipt;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\MonthRun;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduFees\Support\Terms;
use App\Modules\EduReports\Support\FeeReport;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73.02, M74.02 Faults the money review of batch 43 found, and a long row of steps after which the fees and the books must say the same. Added by hand (batch 43). */
class FeesMoneyReviewTest extends TestCase
{
    use FeeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();
    }

    private function today(string $day): void
    {
        Carbon::setTestNow(Carbon::parse($day.' 11:00', 'Asia/Dhaka')->utc());
    }

    public function test_putting_the_day_of_admission_right_does_not_ask_the_admission_fee_again(): void
    {
        $this->fee('ভর্তি ফি', 'admission', 100000);
        $student = $this->admit($this->group(), roll: 1, on: '2027-01-12');
        $this->assertSame(100000, $this->stateOf($student)['owed']);
        Students::change($student, ['on' => '2027-01-05']);
        $this->assertSame(100000, $this->stateOf($student)['owed']);
    }

    public function test_months_come_back_with_a_student_whose_leaving_was_a_mistake(): void
    {
        $student = $this->admit($this->group(), roll: 1);
        $this->fee();
        $this->open();
        $this->today('2027-02-02');
        $this->open('2027-02');
        $this->today('2027-03-02');
        $this->open('2027-03');
        $this->assertSame(150000, $this->stateOf($student)['owed']);
        $student = Students::leave($student, '2027-01-20', 'moved', $this->eduUserId());
        $this->assertSame(50000, $this->stateOf($student)['owed']);
        Students::back($student, $this->eduUserId());
        $this->assertSame(150000, $this->stateOf($student)['owed'], 'February too');
    }

    public function test_a_move_written_late_asks_the_new_class_for_the_months_between(): void
    {
        [$four, $five] = [$this->group('চতুর্থ'), $this->group('পঞ্চম')];
        $this->fee('মাসিক বেতন', 'monthly', 50000, [(string) $five->getKey() => 60000]);
        $student = $this->admit($four, roll: 1);
        $this->open();
        $this->today('2027-02-02');
        $this->open('2027-02');
        $this->today('2027-03-02');
        $this->open('2027-03');
        Students::move($student, (string) $four->getKey(), (string) $five->getKey(), '2027-02-01', 5, null, $this->eduUserId());
        $this->assertSame(50000 + 60000 + 60000, $this->stateOf($student)['owed']);
    }

    public function test_a_discount_of_an_admission_or_exam_fee_counts_for_what_is_asked_already(): void
    {
        $head = $this->fee('ভর্তি ফি', 'admission', 100000);
        $student = $this->admit($this->group(), roll: 1, on: '2027-01-12');
        $term = Terms::add($student, ['head_id' => (string) $head->getKey(), 'kind' => 'discount', 'percent' => 50, 'from' => '2027-01-01', 'why' => 'siblings'], $this->eduUserId());
        $this->assertSame(50000, $this->stateOf($student)['owed']);
        Terms::end($term, '2027-01-01');
        $this->assertSame(100000, $this->stateOf($student)['owed']);
    }

    public function test_a_month_the_office_took_back_is_not_set_by_itself_again(): void
    {
        $student = $this->admit($this->group(), roll: 1);
        $this->fee();
        $this->today('2027-02-01');
        $this->assertSame(1, MonthRun::run());
        $this->assertSame(1, Charges::monthBack($this->school, 'school', '2027-02', $this->eduUserId()));
        $this->today('2027-02-02');
        $this->assertSame(0, MonthRun::run());
        $this->assertSame(0, $this->stateOf($student)['owed']);
        $this->assertSame(1, $this->open('2027-02'), 'by hand it is');
    }

    public function test_what_is_paid_is_not_let_off_nor_changed_below_it(): void
    {
        $student = $this->admit($this->group(), roll: 1);
        $this->fee();
        $this->open();
        Charges::opening($student, 70000, $this->eduUserId());
        $guardian = $this->guardianOf($student);
        Receipts::take($this->school, 'school', $guardian, Receipts::spread($this->school, 'school', $guardian, 100000), $this->paper(), $this->eduUserId());
        $row = EduCharge::query()->whereNotNull('month')->sole();

        foreach (['over_owed' => fn () => Charges::letOff($row, 20001, 'small', $this->eduUserId()), 'below_paid' => fn () => Charges::change($row, 29999, 'agreed', $this->eduUserId()), 'below_paid ' => fn () => Charges::opening($student, 69999, $this->eduUserId())] as $reason => $do) {
            try {
                $do();
                $this->fail('Not refused: '.$reason);
            } catch (EduException $e) {
                $this->assertSame(trim($reason), $e->reason);
            }
        }

        Charges::letOff($row, null, 'small', $this->eduUserId());
        $this->assertSame([20000, 0], [$this->stateOf($student)['let_off'], $this->stateOf($student)['owed']], 'all that is left, not all of it');
    }

    public function test_what_was_owed_before_is_paid_first(): void
    {
        $student = $this->admit($this->group(), roll: 1);
        $this->fee();
        $this->open();
        Charges::opening($student, 70000, $this->eduUserId());
        $s = $this->stateOf($student);
        $this->assertNull($s['rows'][0]['head_id']);
        $this->assertSame([$s['rows'][0]['id'] => 60000], Receipts::spread($this->school, 'school', $this->guardianOf($student), 60000));
    }

    public function test_the_same_after_any_row_of_steps(): void
    {
        foreach (['school' => 7, 'coaching' => 11] as $house => $seed) {
            $this->today('2027-01-12');
            $this->openHouse($house);
            mt_srand($seed);
            [$b, $u] = [$this->eduBusiness(), $this->eduUserId()];
            $groups = [$this->group('এক'), $this->group('দুই'), $this->group('তিন')];
            $pay = $this->fee('মাসিক বেতন', 'monthly', 33333, [(string) $groups[1]->getKey() => 66667]);
            $food = $this->fee('খাবার', 'monthly', 150001, forAll: false);
            $this->fee('ভর্তি', 'admission', 70001);
            $exam = $this->fee('পরীক্ষা', 'exam', 12345);
            $guardian = $this->guardian();
            $kids = [];

            foreach (range(1, 5) as $i) {
                $kids[] = (string) $this->admit($groups[$i % 3], 'নমুনা '.$i, $i, $i < 4 ? $guardian : null)->getKey();
            }

            $done = [];

            foreach (range(1, 60) as $n) {
                if ($n % 15 === 0) {
                    $this->today('2027-0'.(1 + intdiv($n, 15)).'-03');
                }

                $kid = EduStudent::query()->withoutGlobalScope('business')->with('current')->findOrFail($kids[mt_rand(0, 4)]);
                $rows = $this->stateOf($kid)['rows'];
                $row = $rows === [] ? null : Charges::find($b, $house, $rows[mt_rand(0, count($rows) - 1)]['id']);
                $party = $this->guardianOf($kid);
                $what = ['open', 'back', 'take', 'take', 'take', 'ahead', 'undo', 'reverse', 'off', 'offback', 'change', 'term', 'endterm', 'takes', 'leave', 'return', 'move', 'ask', 'opening'][mt_rand(0, 18)];
                $day = Charges::today();

                try {
                    match ($what) {
                        'open' => $this->open(substr($day, 0, 7)),
                        'back' => Charges::monthBack($b, $house, substr($day, 0, 7), $u),
                        'take' => Receipts::take($b, $house, $party, Receipts::spread($b, $house, $party, mt_rand(1, 90000)), $this->paper($day), $u),
                        'ahead' => Receipts::take($b, $house, $party, Receipts::spread($b, $house, $party, mt_rand(1, 400000), 3), $this->paper($day), $u),
                        'undo' => Receipts::undo(Receipts::query($b, $house)->standing()->orderByDesc('created_at')->orderByDesc('id')->firstOrFail(), 'টাকার অঙ্ক ভুল', $u),
                        'reverse' => Vouchers::reverse(Voucher::query()->withoutGlobalScope('business')->findOrFail(Receipts::query($b, $house)->standing()->orderBy('id')->firstOrFail()->voucher_id), 'ভুল লেখা হয়েছে', $u),
                        'off' => $row && Charges::letOff($row, mt_rand(1, 20000), 'small', $u),
                        'offback' => $row && Charges::letOffBack($row, $u),
                        'change' => $row && Charges::change($row, mt_rand(0, 80000), 'agreed', $u),
                        'term' => Terms::add($kid, ['head_id' => (string) $pay->getKey(), 'kind' => 'discount', 'percent' => mt_rand(1, 100), 'from' => substr($day, 0, 7).'-01', 'why' => 'merit'], $u),
                        'endterm' => ($t = Terms::of($kid)->first()) && Terms::end($t, substr($day, 0, 7).'-01'),
                        'takes' => Terms::add($kid, ['head_id' => (string) $food->getKey(), 'kind' => 'takes', 'from' => '2027-01-01'], $u),
                        'leave' => Students::leave($kid, $day, 'moved', $u),
                        'return' => Students::back($kid, $u),
                        'move' => $kid->current->isNotEmpty() && Students::move($kid, (string) $kid->current->first()->group_id, (string) $groups[mt_rand(0, 2)]->getKey(), $day, null, null, $u),
                        'ask' => Charges::ask($b, $house, $exam, [(string) $kid->getKey()], mt_rand(0, 1) ? null : 9999, $day, '', $u, (string) Str::uuid()),
                        'opening' => Charges::opening($kid, mt_rand(0, 50000), $u),
                    };
                    $done[$what] = ($done[$what] ?? 0) + 1;
                } catch (EduException|\Illuminate\Database\Eloquent\ModelNotFoundException) {
                    // Refused: nothing may have changed, the sums below say so.
                }

                $this->same($house, $n.' '.$what);
            }

            // Down to the students: each class is the sum of its own.
            $classes = array_column(FeeReport::rows($b, $house, '2026-12-01', '2027-12-31', 'class'), null, 'key');

            foreach ($groups as $g) {
                $own = FeeReport::total(FeeReport::rows($b, $house, '2026-12-01', '2027-12-31', 'student', $g));
                $this->assertSame(array_diff_key($own, ['students' => 1]), array_intersect_key(array_replace($own, $classes[(string) $g->getKey()]), array_diff_key($own, ['students' => 1])));
            }

            $this->assertGreaterThan(12, count($done), implode(' ', array_keys($done)));
        }
    }

    private function same(string $house, string $after): void
    {
        $b = $this->eduBusiness();
        $books = array_map($this->ledger(...), ['monthly' => '4995', 'admission' => '4977', 'exam' => '4996', 'other' => '4997']);
        $state = Charges::state($b, $house);
        $this->assertSame(array_sum($books), array_sum(array_column($state, 'paid')), $after);
        $this->assertSame($books, Receipts::byKind($b, $house, '2027-01-01', '2027-12-31'), $after);
        $this->assertSame(array_sum($books), (int) EduReceipt::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->standing()->sum('amount_paisa'), $after);

        foreach ($state as $s) {
            $this->assertSame($s['asked'] - $s['discount'] - $s['let_off'] - $s['paid'], $s['owed'], $after);
            $this->assertSame([], array_values(array_filter($s['rows'], fn (array $r) => $r['owed'] < 0)), $after);
        }

        // The report says what the rows say, by whatever it is looked at.
        foreach (['class', 'kind', 'month'] as $by) {
            $t = FeeReport::total(FeeReport::rows($b, $house, '2026-12-01', '2027-12-31', $by));
            $want = array_map(fn (string $k) => array_sum(array_column($state, $k)), ['asked' => 'asked', 'discount' => 'discount', 'let_off' => 'let_off', 'got' => 'paid', 'taken' => 'paid'] + ($by === 'month' ? [] : ['owed' => 'owed', 'late' => 'late']));
            $this->assertSame($want, array_replace($want, array_intersect_key($t, $want)), $after.' '.$by);
        }

        $this->assertSame(0, EduCharge::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereNotNull('voided_at')->whereIn('id', Charges::paid($b, $house)->select('l.charge_id'))->count(), $after.': money on a row that is void');
    }
}
