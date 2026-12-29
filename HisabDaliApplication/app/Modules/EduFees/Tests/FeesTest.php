<?php

namespace App\Modules\EduFees\Tests;

use App\Models\Voucher;
use App\Modules\EduFees\Models\EduCharge;
use App\Modules\EduFees\Models\EduReceipt;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\FeeSettings;
use App\Modules\EduFees\Support\Heads;
use App\Modules\EduFees\Support\MonthRun;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduFees\Support\Terms;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73.02, M74.02 What is asked, by rates and what is agreed, once and never twice; what is owed; money taken and taken back; the books. Added by hand (batch 43). */
class FeesTest extends TestCase
{
    use FeeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();
    }

    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (EduException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('edu_fees.', $e->userMessage());
        }
    }

    public function test_a_month_is_asked_once_by_the_narrowest_and_newest_rate(): void
    {
        [$four, $five] = [$this->group('চতুর্থ'), $this->group('পঞ্চম')];
        [$a, $b] = [$this->admit($four, roll: 1), $this->admit($five, roll: 1)];
        $head = $this->fee('মাসিক বেতন', 'monthly', 50000, [(string) $five->getKey() => 60000]);
        $this->assertSame(2, $this->open());
        $this->assertSame(0, $this->open());
        $this->assertSame([50000, 60000], [$this->stateOf($a)['owed'], $this->stateOf($b)['owed']]);
        $this->assertSame(['2027-01-10', 60000, 1, '2027-01-01'], [$this->stateOf($b)['rows'][0]['due_on'], $this->stateOf($b)['late'], $this->stateOf($b)['months'], $this->stateOf($b)['since']]);
        // From February the class pays like all, class four nothing any more.
        Heads::save($this->school, 'school', $head, ['name' => 'মাসিক বেতন', 'kind' => 'monthly', 'for_all' => true], [(string) $five->getKey() => null, (string) $four->getKey() => 0], '2027-02-01', $this->eduUserId());
        $this->assertSame(1, $this->open('2027-02'));
        $this->assertSame([50000, 110000], [$this->stateOf($a)['owed'], $this->stateOf($b)['owed']]);
        $this->assertSame(0, $this->open('2027-01'), 'a month that is set keeps its sums');
        $this->refused('month_range', fn () => $this->open('2027-03'));
        $this->refused('no_rate', fn () => $this->open('2026-12'));
        // Taken back and set anew.
        $this->assertSame(1, Charges::monthBack($this->school, 'school', '2027-02', $this->eduUserId()));
        $this->assertSame(1, $this->open('2027-02'));
        $this->refused('same_head', fn () => $this->fee('মাসিক বেতন'));
        $this->refused('kind_used', fn () => Heads::save($this->school, 'school', $head, ['name' => 'বেতন', 'kind' => 'exam', 'for_all' => true], null, '2027-02-01', $this->eduUserId()));
        $this->refused('head_used', fn () => Heads::delete($head));
    }

    public function test_discount_and_extra_fee_follow_at_once_but_not_a_month_with_money(): void
    {
        $student = $this->admit($this->group(), roll: 3);
        $pay = $this->fee();
        $food = $this->fee('আবাসিক খাবার', 'monthly', 200000, forAll: false);
        $this->assertSame(1, $this->open());
        $term = Terms::add($student, ['head_id' => (string) $pay->getKey(), 'kind' => 'discount', 'percent' => 25, 'from' => '2027-01-01', 'why' => 'siblings'], $this->eduUserId());
        $this->assertSame([50000, 12500, 37500], [($s = $this->stateOf($student))['asked'], $s['discount'], $s['owed']]);
        $this->refused('term_there', fn () => Terms::add($student, ['head_id' => (string) $pay->getKey(), 'kind' => 'discount', 'paisa' => 100, 'from' => '2027-03-01', 'why' => 'merit'], $this->eduUserId()));
        $this->refused('one_of_two', fn () => Terms::add($student, ['head_id' => (string) $food->getKey(), 'kind' => 'discount', 'from' => '2027-03-01', 'why' => 'merit'], $this->eduUserId()));
        $this->refused('for_all', fn () => Terms::add($student, ['head_id' => (string) $pay->getKey(), 'kind' => 'takes', 'from' => '2027-01-01'], $this->eduUserId()));
        $takes = Terms::add($student, ['head_id' => (string) $food->getKey(), 'kind' => 'takes', 'from' => '2027-01-01'], $this->eduUserId());
        $this->assertSame(237500, $this->stateOf($student)['owed']);
        $row = collect($this->stateOf($student)['rows'])->firstWhere('discount', 12500);
        Receipts::take($this->school, 'school', $this->guardianOf($student), [$row['id'] => 10000], $this->paper(), $this->eduUserId());
        Terms::end($term, '2027-01-01');
        Terms::end($takes, '2027-01-01');
        $s = $this->stateOf($student);
        $this->assertSame([12500, 27500], [$s['discount'], $s['owed']], 'money is on it: the month stays; the food nobody paid goes');
        $this->assertSame(0, DB::table('vouchers')->where('voucher_type', '!=', 'school_fee')->where('business_id', $this->school->getKey())->count(), 'a discount is no line in the books');
    }

    public function test_admission_moving_leaving_and_coming_back(): void
    {
        [$four, $five] = [$this->group('চতুর্থ'), $this->group('পঞ্চম')];
        $this->fee('মাসিক বেতন', 'monthly', 50000, [(string) $five->getKey() => 60000]);
        $this->fee('ভর্তি ফি', 'admission', 100000);
        $this->open('2027-01');
        $this->open('2027-02');
        $student = $this->admit($four, roll: 1, on: '2027-01-12');
        $this->assertSame(200000, $this->stateOf($student)['owed'], 'admission, the whole of January and February');
        Charges::follow($student);
        $this->assertSame(200000, $this->stateOf($student)['owed']);
        // On trial for a day, then the higher class: January stays with the class he was in.
        Students::move($student, (string) $four->getKey(), (string) $five->getKey(), '2027-01-12', 5, null, $this->eduUserId());
        $this->assertSame(100000 + 60000 + 60000, $this->stateOf($student)['owed'], 'moved on the very first day: only the new class counts');
        Receipts::take($this->school, 'school', $this->guardianOf($student), Receipts::spread($this->school, 'school', $this->guardianOf($student), 165000), $this->paper(), $this->eduUserId());
        $this->assertSame(55000, $this->stateOf($student)['owed']);
        $student = Students::leave($student->refresh(), '2027-01-12', 'moved', $this->eduUserId());
        $s = $this->stateOf($student);
        $this->assertSame(55000, $s['owed'], 'February is partly paid and stays');
        $this->assertCount(1, Charges::astray($student, $s));
        Receipts::undo(EduReceipt::query()->sole(), 'টাকার অঙ্ক ভুল', $this->eduUserId());
        $s = $this->stateOf($student);
        $this->assertSame([160000, []], [$s['owed'], Charges::astray($student, $s)], 'without the money February goes');
        Students::back($student, $this->eduUserId());
        $this->assertSame(220000, $this->stateOf($student)['owed']);
        $this->assertSame(1, EduCharge::query()->standing()->where('student_id', $student->getKey())->where('kind', 'admission')->count());
    }

    public function test_a_coaching_student_is_asked_for_each_batch(): void
    {
        $this->openHouse('coaching');
        [$math, $phy, $old] = [$this->group('গণিত'), $this->group('পদার্থ'), $this->group('পুরোনো')];
        $this->fee('মাসিক ফি', 'monthly', 80000, [(string) $phy->getKey() => 100000]);
        $this->fee('ভর্তি', 'admission', 30000, [(string) $phy->getKey() => 50000]);
        $this->open();
        $student = $this->admit([$math, $phy], 'নমুনা সাদিয়া');
        $s = $this->stateOf($student);
        $this->assertSame(80000 + 100000 + 30000 + 50000, $s['owed']);
        $this->assertCount(2, collect($s['rows'])->pluck('group_id')->unique());
        Students::join($student->refresh(), (string) $old->getKey(), '2027-01-12', null, $this->eduUserId());
        $this->assertSame(260000 + 80000, $this->stateOf($student)['owed'], 'one more batch: its month, no second admission by the general sum');
        $exam = $this->fee('মডেল টেস্ট', 'exam', 20000);
        $this->assertSame(3, Charges::ask($this->coaching, 'coaching', $exam, [(string) $student->getKey()], null, '2027-01-20', '', $this->eduUserId(), $key = (string) Str::uuid()));
        $this->assertSame(0, Charges::ask($this->coaching, 'coaching', $exam, [(string) $student->getKey()], null, '2027-01-20', '', $this->eduUserId(), $key));
        $this->assertSame(1, Charges::ask($this->coaching, 'coaching', $exam, [(string) $student->getKey()], 15000, '2027-01-20', 'ফাইনাল', $this->eduUserId(), $one = (string) Str::uuid(), [(string) $math->getKey()]));
        $this->assertSame(340000 + 75000, $this->stateOf($student)['owed']);
        $this->assertSame(1, Charges::askBack($this->coaching, 'coaching', $one));
        $this->assertSame([], Charges::state($this->school, 'school'));
        $this->refused('monthly_head', fn () => Charges::ask($this->coaching, 'coaching', Heads::of($this->coaching, 'coaching')->firstWhere('kind', 'monthly'), [(string) $student->getKey()], 100, '2027-01-20', '', $this->eduUserId(), (string) Str::uuid()));
    }

    public function test_letting_off_another_sum_and_dues_from_before(): void
    {
        $student = $this->admit($this->group(), roll: 3);
        $this->fee();
        $this->open();
        $row = EduCharge::query()->sole();
        $this->refused('over_owed', fn () => Charges::letOff($row, 50001, 'small', $this->eduUserId()));
        Charges::letOff($row, 10000, 'small', $this->eduUserId());
        $this->assertSame([10000, 40000], [($s = $this->stateOf($student))['let_off'], $s['owed']]);
        $this->refused('below_paid', fn () => Charges::change($row, 9000, 'agreed', $this->eduUserId()));
        Charges::change($row, 30000, 'part_month', $this->eduUserId());
        $this->assertSame(20000, $this->stateOf($student)['owed']);
        Charges::letOffBack($row, $this->eduUserId());
        $this->assertSame(30000, $this->stateOf($student)['owed']);
        Terms::add($student, ['head_id' => (string) $row->head_id, 'kind' => 'discount', 'percent' => 50, 'from' => '2027-01-01', 'why' => 'staff'], $this->eduUserId());
        $this->assertSame(30000, $this->stateOf($student)['owed'], 'changed by hand: it stays');
        Charges::change($row, 0, 'wrong', $this->eduUserId());
        $this->assertSame([0, 0], [$this->stateOf($student)['owed'], $this->open()], 'not asked again');
        Charges::opening($student, 120000, $this->eduUserId());
        Charges::opening($student, 150000, $this->eduUserId());
        $s = $this->stateOf($student);
        $this->assertSame([150000, 0, null], [$s['owed'], $s['months'], collect($s['rows'])->firstWhere('owed', 150000)['head_id']]);
        Charges::opening($student, 0, $this->eduUserId());
        $this->assertSame(0, $this->stateOf($student)['owed']);
    }

    public function test_one_receipt_for_all_children_and_the_books(): void
    {
        $guardian = $this->guardian();
        [$five, $three] = [$this->group('পঞ্চম'), $this->group('তৃতীয়')];
        [$a, $b] = [$this->admit($five, 'নমুনা রাফি', 12, $guardian), $this->admit($three, 'নমুনা রিমি', 4, $guardian)];
        $other = $this->admit($five, 'নমুনা অন্য', 13);
        $this->fee();
        $this->fee('ভর্তি ফি', 'admission', 100000, month: '2027-02-01');
        $exam = $this->fee('পরীক্ষা', 'exam', 30000);
        $this->open();
        Charges::ask($this->school, 'school', $exam, [(string) $a->getKey()], null, '2027-01-15', '', $this->eduUserId(), (string) Str::uuid());
        $this->assertSame([(string) $a->getKey(), (string) $b->getKey()], array_keys(Charges::ofGuardian($guardian, 'school')));
        $sums = Receipts::spread($this->school, 'school', $guardian, 110000);
        $this->assertSame([50000, 50000, 10000], array_values($sums), 'the oldest first');
        $this->refused('more_total', fn () => Receipts::spread($this->school, 'school', $guardian, 130001));
        $form = $this->paper();
        $receipt = Receipts::take($this->school, 'school', $guardian, $sums, $form, $this->eduUserId());
        $this->assertTrue($receipt->is(Receipts::take($this->school, 'school', $guardian, $sums, $form, $this->eduUserId())));
        $this->assertStringStartsWith('EF', $receipt->refresh()->number());
        $this->assertSame([100000, 10000, 110000], [$this->ledger('4995'), $this->ledger('4996'), EduReceipt::query()->standing()->sum('amount_paisa') * 1]);
        $this->assertSame(['monthly' => 100000, 'admission' => 0, 'exam' => 10000, 'other' => 0], Receipts::byKind($this->school, 'school', '2027-01-01', '2027-01-31'));
        // Never more than is owed, never the fee of somebody else, never on a day to come.
        $of = fn ($s) => $this->stateOf($s)['rows'][0]['id'];
        $this->refused('more', fn () => Receipts::take($this->school, 'school', $guardian, [$of($a) => 1], $this->paper(), $this->eduUserId()));
        $this->refused('not_row', fn () => Receipts::take($this->school, 'school', $guardian, [$of($other) => 100], $this->paper(), $this->eduUserId()));
        $this->refused('day_later', fn () => Receipts::take($this->school, 'school', $guardian, [$of($a) => 1], $this->paper('2027-01-13'), $this->eduUserId()));
        $this->refused('nothing', fn () => Receipts::take($this->school, 'school', $guardian, [$of($a) => 0], $this->paper(), $this->eduUserId()));
        // Taken back from the common page of vouchers: owed again, the books empty.
        Vouchers::reverse(Voucher::query()->withoutGlobalScope('business')->findOrFail($receipt->voucher_id), 'ভুল লেখা হয়েছে', $this->eduUserId());
        $this->assertSame([80000, 50000, 0, 0], [$this->stateOf($a)['owed'], $this->stateOf($b)['owed'], $this->ledger('4995'), $this->ledger('4996')]);
        $this->refused('undone', fn () => Receipts::undo($receipt->refresh(), 'ভুল লেখা হয়েছে', $this->eduUserId()));
        // No name of a child in books or change log.
        $words = json_encode([DB::table('vouchers')->get(), DB::table('voucher_lines')->get(), DB::table('ledger_lines')->get(), DB::table('audit_logs')->get(), DB::table('notifications')->get()], JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('রাফি', $words);
        $this->assertStringNotContainsString('রিমি', $words);
    }

    public function test_months_paid_ahead_and_a_month_set_by_itself(): void
    {
        $student = $this->admit($this->group(), roll: 3);
        $this->fee();
        $this->open();
        $guardian = $this->guardianOf($student);
        $this->assertCount(3, Receipts::ahead($this->school, 'school', [(string) $student->getKey()], 3)[(string) $student->getKey()]);
        $receipt = Receipts::take($this->school, 'school', $guardian, Receipts::spread($this->school, 'school', $guardian, 170000, 3), $this->paper(), $this->eduUserId());
        $s = $this->stateOf($student);
        $this->assertSame([170000, 120000, 30000, 0], [$s['paid'], $s['ahead'], $s['owed'], $s['late']]);
        // February comes: he has paid it, a new one is asked, by itself and once.
        $second = $this->admit($this->group('ষষ্ঠ'), roll: 1);
        FeeSettings::save($this->school, 'school', ['auto' => false]);
        Carbon::setTestNow(Carbon::parse('2027-02-01 00:10', 'Asia/Dhaka')->utc());
        $this->assertSame(0, MonthRun::run());
        FeeSettings::save($this->school->refresh(), 'school', ['auto' => true]);
        $this->assertSame([1, 0], [MonthRun::run(), MonthRun::run()]);
        $this->assertSame([30000, 100000], [$this->stateOf($student)['owed'], $this->stateOf($second)['owed']], 'and January when he came');
        $this->assertNull(Charges::monthOf($this->school, 'school', '2027-02')->ran_by);
        // Taken back: February was asked of everybody and stays, March and April go.
        Receipts::undo($receipt, 'টাকার অঙ্ক ভুল', $this->eduUserId());
        $this->assertSame([100000, 2], [$this->stateOf($student)['owed'], $this->stateOf($student)['months']]);
        $this->travelTo(Carbon::parse('2027-03-09 00:10', 'Asia/Dhaka')->utc());
        $this->assertSame(0, MonthRun::run(), 'only on the first days of a month');
    }

    public function test_a_closed_business_keeps_its_books_and_nothing_of_who_was_asked(): void
    {
        $student = $this->admit($this->group(), roll: 3);
        $this->fee();
        $this->open();
        Receipts::take($this->school, 'school', $this->guardianOf($student), Receipts::spread($this->school, 'school', $this->guardianOf($student), 50000), $this->paper(), $this->eduUserId());
        Receipts::forget($this->eduUserId());
        $this->assertSame(1, EduCharge::query()->count(), 'an open business keeps all');
        DB::table('businesses')->where('id', $this->school->getKey())->update(['status' => 'closed']);
        Receipts::forget($this->eduUserId());
        $this->assertSame([0, 0, 50000], [DB::table('edu_charges')->count(), DB::table('edu_receipts')->count(), $this->ledger('4995')]);
    }

    public function test_the_state_of_800_students_takes_a_few_queries(): void
    {
        $student = $this->admit($group = $this->group(), roll: 1);
        $this->fee();
        $this->open();
        $row = (array) DB::table('edu_students')->first();
        $charge = (array) DB::table('edu_charges')->first();
        [$students, $charges] = [[], []];

        for ($i = 2; $i <= 800; $i++) {
            $students[] = ['id' => $id = (string) Str::uuid(), 'number' => $i, 'form_key' => null] + $row;
            $charges[] = ['id' => (string) Str::uuid(), 'student_id' => $id, 'enrolment_id' => null] + $charge;
        }

        DB::table('edu_students')->insert($students);
        DB::table('edu_charges')->insert($charges);
        DB::enableQueryLog();
        $states = Charges::state($this->school, 'school');
        $this->assertCount(800, $states);
        $this->assertSame(1, count(DB::getQueryLog()));
        DB::flushQueryLog();
        $this->assertSame(800, \App\Modules\EduFees\Support\FeeList::dues($this->school, 'school')->flatten(1)->count());
        $this->assertLessThanOrEqual(8, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $this->assertSame((string) $group->getKey(), $this->stateOf($student)['rows'][0]['group_id']);
    }
}
